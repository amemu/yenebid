<?php

namespace App\Services;

use App\Exceptions\AuctionRuleException;
use App\Models\Auction;
use App\Models\AuctionResult;
use App\Models\AuctionResultDetail;
use App\Models\Bid;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class WinnerCalculator
{
    public const VERSION = 'lub-v1';

    public function __construct(
        private readonly NotificationService $notifications,
        private readonly AuditLogger $audit,
        private readonly SettlementService $settlements,
    ) {}

    public function calculate(Auction $auction, bool $allowEarlyClose = false): AuctionResult
    {
        return DB::transaction(function () use ($auction, $allowEarlyClose) {
            $locked = Auction::query()->whereKey($auction->id)->lockForUpdate()->firstOrFail();
            $existing = AuctionResult::query()->where('auction_id', $locked->id)->first();

            if ($existing) {
                return $existing->load('details');
            }

            if (! $allowEarlyClose && now()->lessThan($locked->closes_at)) {
                throw new AuctionRuleException('This auction has not reached its official closing time.');
            }

            if ($allowEarlyClose && now()->lessThan($locked->closes_at)) {
                $locked->closes_at = now();
                $locked->save();
            }

            if (in_array($locked->status, ['cancelled', 'draft', 'archived'], true)) {
                throw new AuctionRuleException('This auction cannot be closed from its current status.');
            }

            $bids = Bid::query()
                ->where('auction_id', $locked->id)
                ->where('status', 'accepted')
                ->whereNull('invalidated_at')
                // Account anonymization detaches the participant role but preserves financial bid history.
                ->whereHas('user.roles', fn ($roles) => $roles->where('slug', 'participant'))
                ->orderBy('id')
                ->get();

            $groups = $bids->groupBy(fn (Bid $bid) => $bid->canonicalAmountMinor());
            $uniqueBids = [];
            $rows = [];

            foreach ($groups as $minor => $group) {
                $frequency = $group->count();
                $isUnique = $frequency === 1;
                $sample = $group->first();

                if ($isUnique) {
                    $uniqueBids[] = $sample;
                }

                $rows[] = [
                    'amount' => (string) $sample->amount,
                    'amount_minor' => (int) $minor,
                    'frequency' => $frequency,
                    'is_unique' => $isUnique,
                    'bid_id' => $isUnique ? $sample->id : null,
                    'user_id' => $isUnique ? $sample->user_id : null,
                ];
            }

            usort(
                $uniqueBids,
                fn (Bid $left, Bid $right) => (int) $left->canonicalAmountMinor() <=> (int) $right->canonicalAmountMinor(),
            );
            $winningBid = $uniqueBids[0] ?? null;

            $hash = hash('sha256', $bids->map(fn (Bid $bid) => $bid->id.':'.$bid->canonicalAmountMinor().':'.$bid->user_id)->implode('|'));
            $autoPublish = $locked->result_publication === 'auto';

            $result = AuctionResult::query()->create([
                'auction_id' => $locked->id,
                'status' => $winningBid ? ($autoPublish ? 'published' : 'awaiting_approval') : ($autoPublish ? 'no_winner' : 'awaiting_approval'),
                'winner_user_id' => $winningBid?->user_id,
                'winning_bid_id' => $winningBid?->id,
                'winning_amount' => $winningBid ? (string) $winningBid->amount : null,
                'algorithm_version' => self::VERSION,
                'dataset_hash' => $hash,
                'eligible_bid_count' => $bids->count(),
                'calculated_at' => now(),
                'published_at' => $autoPublish ? now() : null,
                'payment_due_at' => $autoPublish && $winningBid ? now()->addHours((int) $locked->winner_payment_hours) : null,
                'notes' => $winningBid
                    ? 'Lowest unique bid selected.'
                    : 'No bid amount had a frequency of exactly one.',
            ]);

            foreach ($rows as $row) {
                $row['auction_result_id'] = $result->id;
                $row['is_winning'] = $winningBid
                    && (int) $row['amount_minor'] === (int) $winningBid->canonicalAmountMinor();
                AuctionResultDetail::query()->create($row);
            }

            $locked->status = $winningBid
                ? ($autoPublish ? 'completed' : 'awaiting_approval')
                : ($autoPublish ? 'completed_no_winner' : 'awaiting_approval');
            $locked->save();

            if ($autoPublish && $winningBid) {
                $this->settlements->open($result->fresh());
            }

            $this->audit->log('auction.calculated', $result, [], [
                'winner_user_id' => $result->winner_user_id,
                'winning_amount' => $result->winning_amount,
                'eligible_bid_count' => $result->eligible_bid_count,
                'dataset_hash' => $hash,
            ]);

            $this->notify($locked, $result->fresh(), $autoPublish);

            return $result->load('details');
        });
    }

    public function publish(AuctionResult $result, User $actor): AuctionResult
    {
        return DB::transaction(function () use ($result, $actor) {
            $locked = AuctionResult::query()->whereKey($result->id)->lockForUpdate()->firstOrFail();

            if ($locked->published_at) {
                return $locked;
            }

            $auction = Auction::query()->whereKey($locked->auction_id)->lockForUpdate()->firstOrFail();
            $locked->approved_by = $actor->id;
            $locked->approved_at = now();
            $locked->published_at = now();

            if ($locked->winner_user_id) {
                $locked->status = 'published';
                $locked->payment_due_at = now()->addHours((int) $auction->winner_payment_hours);
                $auction->status = 'completed';
            } else {
                $locked->status = 'no_winner';
                $auction->status = 'completed_no_winner';
            }

            $locked->save();
            $auction->save();

            if ($locked->winner_user_id) {
                $this->settlements->open($locked);
            }

            $this->audit->log('auction.result_published', $locked, [], ['status' => $locked->status], $actor);
            $this->notify($auction, $locked, true);

            return $locked;
        });
    }

    private function notify(Auction $auction, AuctionResult $result, bool $published): void
    {
        $admins = User::query()->whereHas('roles', fn ($query) => $query->where('slug', 'admin'))->get();
        foreach ($admins as $admin) {
            $this->notifications->send(
                $admin,
                'auction_calculated',
                'Auction calculated: '.$auction->title,
                $result->winner_user_id
                    ? 'Lowest unique bid is '.money($result->winning_amount).'. Review the result before relying on it publicly.'
                    : 'No unique bid was found. The configured no-winner policy has been applied.',
                route('admin.results.show', $result),
            );
        }

        if (! $published) {
            return;
        }

        if ($result->winner_user_id) {
            $winner = User::query()->find($result->winner_user_id);
            if ($winner) {
                $pickup = trim(collect([$auction->pickup_location, $auction->pickup_instructions])->filter()->implode(' — '));
                $body = 'Congratulations! Your unique bid of '.money($result->winning_amount).' won '.$auction->title.'.';
                if ($pickup !== '') {
                    $body .= ' Pickup: '.$pickup;
                } else {
                    $body .= ' Pickup details will follow from the administrator.';
                }

                $this->notifications->send(
                    $winner,
                    'auction_won',
                    'Congratulations — you won '.$auction->title,
                    $body,
                    route('auctions.show', $auction),
                );
            }
        }

        $participants = $auction->participants()->with('user')->get();
        foreach ($participants as $participant) {
            if ($participant->user_id === $result->winner_user_id) {
                continue;
            }

            $this->notifications->send(
                $participant->user,
                'auction_result',
                'Result published: '.$auction->title,
                $result->winner_user_id
                    ? 'The auction has a published winner. Your sealed bid was included in the calculation.'
                    : 'This auction closed without a unique bid. Entry fees are not refunded; sealed bid amounts were not charged.',
                route('auctions.show', $auction),
            );
        }
    }
}
