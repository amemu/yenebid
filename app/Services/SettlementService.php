<?php

namespace App\Services;

use App\Exceptions\AuctionRuleException;
use App\Models\Auction;
use App\Models\AuctionResult;
use App\Models\AuctionSettlement;
use App\Models\Delivery;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Support\Money;
use App\Support\Reference;
use Illuminate\Support\Facades\DB;

class SettlementService
{
    public function __construct(
        private readonly NotificationService $notifications,
        private readonly AuditLogger $audit,
    ) {}

    public function open(AuctionResult $result): ?AuctionSettlement
    {
        if (! $result->winner_user_id || ! $result->published_at) {
            return null;
        }

        $settlement = AuctionSettlement::query()->firstOrCreate(
            ['auction_id' => $result->auction_id],
            [
                'reference' => Reference::make('SET'),
                'user_id' => $result->winner_user_id,
                'auction_result_id' => $result->id,
                'amount' => $result->winning_amount,
                'currency' => config('santim.currency', 'ETB'),
                'status' => 'pending',
                'due_at' => $result->payment_due_at,
            ],
        );

        if ($settlement->status === 'pending') {
            $prepaid = WalletTransaction::query()
                ->where('bid_id', $result->winning_bid_id)
                ->where('user_id', $result->winner_user_id)
                ->where('type', 'bid_fee')
                ->where('direction', 'debit')
                ->where('status', 'posted')
                ->orderBy('id')
                ->first();

            if ($prepaid && Money::of((string) $prepaid->amount, 2)->isEqualTo(Money::of((string) $settlement->amount, 2))) {
                $settlement->status = 'paid';
                $settlement->paid_at = now();
                $settlement->wallet_transaction_id = $prepaid->id;
                $settlement->save();
            }
        }

        Delivery::query()->firstOrCreate(
            ['settlement_id' => $settlement->id],
            [
                'auction_id' => $result->auction_id,
                'user_id' => $result->winner_user_id,
                'status' => 'pending',
                'method' => 'collection',
                'instructions' => $result->auction?->collection_terms,
                'status_changed_at' => now(),
            ],
        );

        return $settlement->fresh();
    }

    public function recordCollectionPayment(
        Delivery $delivery,
        User $actor,
        string $method,
        ?string $reference,
        string $finalDeliveryStatus,
        ?string $deliveryMethod = null,
        ?string $adminNotes = null,
    ): AuctionSettlement {
        if (! in_array($finalDeliveryStatus, ['delivered', 'collected'], true)) {
            throw new AuctionRuleException('A collection payment can only be recorded when the item is handed over.');
        }
        if (! in_array($method, ['cash', 'telebirr', 'cbe_birr', 'bank_transfer', 'other'], true)) {
            throw new AuctionRuleException('Select a valid handover payment method.');
        }
        if ($method !== 'cash' && blank($reference)) {
            throw new AuctionRuleException('A payment reference is required for this payment method.');
        }

        return DB::transaction(function () use ($delivery, $actor, $method, $reference, $finalDeliveryStatus, $deliveryMethod, $adminNotes): AuctionSettlement {
            $lockedDelivery = Delivery::query()->whereKey($delivery->id)->lockForUpdate()->firstOrFail();
            $lockedSettlement = AuctionSettlement::query()
                ->whereKey($lockedDelivery->settlement_id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedSettlement->status !== 'pending') {
                throw new AuctionRuleException('This winning payment is not pending and cannot be recorded again.');
            }

            $lockedSettlement->status = 'paid';
            $lockedSettlement->paid_at = now();
            $lockedSettlement->collection_payment_method = $method;
            $lockedSettlement->collection_payment_reference = $reference;
            $lockedSettlement->collection_paid_by = $actor->id;
            $lockedSettlement->save();

            $lockedDelivery->status = $finalDeliveryStatus;
            $lockedDelivery->method = $deliveryMethod ?: $lockedDelivery->method;
            $lockedDelivery->status_changed_at = now();
            $lockedDelivery->admin_notes = $adminNotes;
            $lockedDelivery->save();

            $this->audit->log('settlement.collected_at_handover', $lockedSettlement, [], [
                'amount' => (string) $lockedSettlement->amount,
                'payment_method' => $method,
                'payment_reference' => $reference,
                'delivery_status' => $finalDeliveryStatus,
            ], $actor);

            return $lockedSettlement;
        });
    }

    public function remindAndExpire(): array
    {
        $reminded = 0;
        $defaulted = 0;

        $pending = AuctionSettlement::query()->where('status', 'pending')->with(['user', 'auction'])->get();

        foreach ($pending as $settlement) {
            $auction = $settlement->auction;
            $due = $settlement->due_at;
            if (! $due) {
                continue;
            }

            $hard = $due->copy()->addHours((int) $auction->grace_hours);

            if (now()->greaterThan($hard)) {
                $settlement->status = 'defaulted';
                $settlement->default_reason = 'The item was not collected and the winning amount was not paid before the deadline and grace period.';
                $settlement->save();
                $defaulted++;
                $this->notifications->send(
                    $settlement->user,
                    'winner_default',
                    'Collection deadline passed',
                    'The collection deadline for '.$auction->title.' passed. The platform does not transfer the win to another bidder automatically.',
                );
                $this->audit->log('settlement.defaulted', $settlement);

                if ($auction->reauction_on_default) {
                    $this->relist($auction);
                }

                continue;
            }

            if (now()->greaterThan($due->copy()->subDay())) {
                $already = $settlement->user->platformNotifications()
                    ->where('type', 'winner_payment_reminder')
                    ->where('data->auction_id', $auction->id)
                    ->exists();

                if (! $already) {
                    $this->notifications->send(
                        $settlement->user,
                        'winner_payment_reminder',
                        'Collection and payment reminder',
                        'If you win, pay '.money($settlement->amount).' to an administrator when you collect '.$auction->title.'. Complete collection by '.$hard->timezone(config('app.timezone'))->format('d M Y H:i').'.',
                        route('auctions.show', $auction),
                        ['auction_id' => $auction->id],
                    );
                    $reminded++;
                }
            }
        }

        return ['reminded' => $reminded, 'defaulted' => $defaulted];
    }

    private function relist(Auction $auction): Auction
    {
        $copy = $auction->replicate([
            'slug', 'reference', 'status', 'published_at', 'cancelled_at', 'cancellation_reason',
        ]);
        $copy->reference = Reference::make('AUC');
        $copy->slug = $auction->slug.'-relist-'.now()->format('YmdHis');
        $copy->title = $auction->title.' (relisted)';
        $copy->status = 'draft';
        $duration = $auction->opens_at->diffInMinutes($auction->closes_at);
        $copy->opens_at = now()->addDay();
        $copy->closes_at = now()->addDay()->addMinutes(max($duration, 60));
        $copy->is_featured = false;
        $copy->save();

        foreach ($auction->images as $image) {
            $copy->images()->create($image->only(['path', 'disk', 'is_primary', 'sort_order']));
        }

        return $copy;
    }
}
