<?php

namespace App\Services;

use App\Exceptions\AuctionRuleException;
use App\Models\Auction;
use App\Models\AuctionParticipant;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class ParticipationService
{
    public function __construct(
        private readonly NotificationService $notifications,
        private readonly AuditLogger $audit,
    ) {}

    public function join(User $user, Auction $auction, ?string $idempotencyKey = null): AuctionParticipant
    {
        $errors = $user->eligibilityErrors();
        if ($errors !== []) {
            throw new AuctionRuleException(implode(' ', $errors));
        }

        if (! $auction->isOpenForBids()) {
            throw new AuctionRuleException('This auction is not open for participation.');
        }

        $idempotencyKey = $idempotencyKey ?: 'join:'.$auction->id.':'.$user->id;

        return DB::transaction(function () use ($user, $auction, $idempotencyKey) {
            $existing = AuctionParticipant::query()
                ->where('auction_id', $auction->id)
                ->where('user_id', $user->id)
                ->lockForUpdate()
                ->first();

            if ($existing) {
                return $existing;
            }

            $replay = AuctionParticipant::query()->where('idempotency_key', $idempotencyKey)->first();
            if ($replay) {
                if ((int) $replay->auction_id === (int) $auction->id && (int) $replay->user_id === (int) $user->id) {
                    return $replay;
                }

                throw new AuctionRuleException('Submit participation again. The previous request key was already used.');
            }

            // Entry fee is charged per sealed bid in BidService, not on join.
            $participant = AuctionParticipant::query()->create([
                'auction_id' => $auction->id,
                'user_id' => $user->id,
                'status' => 'active',
                'fee_amount' => '0.00',
                'idempotency_key' => $idempotencyKey,
                'wallet_transaction_id' => null,
                'joined_at' => now(),
            ]);

            $this->audit->log('auction.joined', $participant, [], ['fee' => '0.00'], $user);
            $this->notifications->send(
                $user,
                'participation',
                'You joined '.$auction->title,
                'You can now submit sealed bids between '.money($auction->min_bid).' and '.money($auction->max_bid).'. Each bid charges the entry fee of '.money($auction->participation_fee).'.',
                route('auctions.show', $auction),
            );

            return $participant;
        });
    }
}
