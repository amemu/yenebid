<?php

namespace App\Services;

use App\Models\Auction;
use App\Models\AuctionParticipant;
use App\Models\Refund;
use App\Models\User;
use App\Support\Money;
use App\Support\Reference;

class RefundService
{
    public function __construct(
        private readonly WalletService $wallets,
        private readonly NotificationService $notifications,
        private readonly AuditLogger $audit,
    ) {}

    public function refundParticipants(Auction $auction, string $reason, ?User $actor = null): int
    {
        $count = 0;

        $participants = AuctionParticipant::query()
            ->where('auction_id', $auction->id)
            ->where('status', 'active')
            ->with('user')
            ->get();

        foreach ($participants as $participant) {
            $this->refundParticipant($participant, $auction, $reason, $actor);
            $count++;
        }

        return $count;
    }

    public function refundParticipant(AuctionParticipant $participant, Auction $auction, string $reason, ?User $actor = null): ?Refund
    {
        $key = 'refund:'.$reason.':'.$participant->id;
        $existing = Refund::query()->where('idempotency_key', $key)->first();

        if ($existing) {
            return $existing;
        }

        $fee = Money::of((string) $participant->fee_amount, 2);
        $transactionId = null;

        if ($fee->isPositive()) {
            $transaction = $this->wallets->credit(
                $this->wallets->provision($participant->user),
                (string) $fee,
                'refund',
                $key,
                [
                    'auction_id' => $auction->id,
                    'description' => 'Participation fee refund for '.$auction->title,
                    'initiated_by' => $actor?->id ?? $participant->user_id,
                ],
            );
            $transactionId = $transaction->id;
        }

        $refund = Refund::query()->create([
            'reference' => Reference::make('RFD'),
            'user_id' => $participant->user_id,
            'auction_id' => $auction->id,
            'participant_id' => $participant->id,
            'wallet_transaction_id' => $transactionId,
            'amount' => (string) $fee,
            'currency' => config('santim.currency', 'ETB'),
            'reason' => $reason,
            'status' => 'posted',
            'idempotency_key' => $key,
            'initiated_by' => $actor?->id,
        ]);

        $participant->status = 'refunded';
        $participant->save();

        $this->audit->log('refund.posted', $refund, [], ['reason' => $reason], $actor);
        $this->notifications->send(
            $participant->user,
            'refund',
            'Participation fee refunded',
            $fee->isPositive()
                ? money($fee).' was returned to your wallet for '.$auction->title.'.'
                : 'Your participation in '.$auction->title.' was closed under the published refund policy.',
            route('wallet.index'),
        );

        return $refund;
    }
}
