<?php

namespace App\Services;

use App\Exceptions\AuctionRuleException;
use App\Models\Auction;
use App\Models\AuctionParticipant;
use App\Models\Bid;
use App\Models\User;
use App\Support\Money;
use App\Support\Reference;
use Brick\Math\BigDecimal;
use Brick\Math\Exception\RoundingNecessaryException;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;

class BidService
{
    public function __construct(
        private readonly WalletService $wallets,
        private readonly NotificationService $notifications,
        private readonly AuditLogger $audit,
        private readonly ParticipationService $participation,
        private readonly CouponService $coupons,
    ) {}

    public function place(
        User $user,
        Auction $auction,
        string $amount,
        bool $acceptedRules,
        string $idempotencyKey,
        ?string $couponCode = null,
        ?array $couponSnapshot = null,
        ?string $couponRedemptionKey = null,
        ?\App\Models\PaymentTransaction $paymentTransaction = null,
    ): Bid
    {
        if (! $acceptedRules) {
            throw new AuctionRuleException(app()->getLocale() === 'am'
                ? 'ጨረታ ከማቅረብዎ በፊት የጨረታውን ደንቦች ያረጋግጡ።'
                : 'Confirm the auction rules before submitting a bid.');
        }

        $errors = $user->eligibilityErrors();
        if ($errors !== []) {
            throw new AuctionRuleException(implode(' ', $errors));
        }

        // Join (and entry fee) only if this user is not already an active participant.
        $participant = AuctionParticipant::query()
            ->where('auction_id', $auction->id)
            ->where('user_id', $user->id)
            ->where('status', 'active')
            ->first();

        if (! $participant) {
            $participant = $this->participation->join($user, $auction, 'join:'.$auction->id.':'.$user->id);
        }

        if (! $participant || $participant->status !== 'active') {
            throw new AuctionRuleException(app()->getLocale() === 'am' ? 'ጨረታ ከማቅረብዎ በፊት በጨረታው ይሳተፉ።' : 'Join the auction before submitting a bid.');
        }

        if ($idempotencyKey !== '') {
            $replay = Bid::query()->where('idempotency_key', $idempotencyKey)->first();
            if ($replay) {
                if ((int) $replay->auction_id === (int) $auction->id && (int) $replay->user_id === (int) $user->id
                    && Money::of((string) $replay->amount, 2)->isEqualTo(Money::parse($amount, (int) $auction->bid_precision))) {
                    return $replay;
                }

                throw new AuctionRuleException(app()->getLocale() === 'am'
                    ? 'እባክዎ ጨረታውን እንደገና ያስገቡ። የቀድሞው የጥያቄ ቁልፍ አስቀድሞ ተጠቅሟል።'
                    : 'Submit the bid again. The previous request key was already used.');
            }
        }

        $precision = (int) $auction->bid_precision;
        try {
            $parsed = Money::parse($amount, $precision);
        } catch (\InvalidArgumentException) {
            throw new AuctionRuleException(app()->getLocale() === 'am' ? 'ትክክለኛ የጨረታ መጠን ያስገቡ።' : 'Enter a valid bid amount.');
        } catch (RoundingNecessaryException) {
            throw new AuctionRuleException(app()->getLocale() === 'am'
                ? 'ይህ ጨረታ ከተፈቀደው በላይ የአስርዮሽ ቦታዎችን ይጠቀማል።'
                : 'This bid uses more decimal places than the auction allows.');
        }

        $normalized = $parsed->toScale(2, RoundingMode::Unnecessary);
        $min = BigDecimal::of((string) $auction->min_bid)->toScale(2, RoundingMode::Unnecessary);
        $max = BigDecimal::of((string) $auction->max_bid)->toScale(2, RoundingMode::Unnecessary);

        if ($normalized->isLessThan($min) || $normalized->isGreaterThan($max)) {
            throw new AuctionRuleException(app()->getLocale() === 'am'
                ? 'የጨረታ መጠኑ በ'.money($min).' እና '.money($max).' መካከል መሆን አለበት።'
                : 'Bid must be between '.money($min).' and '.money($max).'.');
        }

        $existingAccepted = Bid::query()
            ->where('auction_id', $auction->id)
            ->where('user_id', $user->id)
            ->where('status', 'accepted')
            ->count();

        if ($auction->bids_per_user !== 'multiple' && $existingAccepted > 0) {
            throw new AuctionRuleException(app()->getLocale() === 'am'
                ? 'በዚህ ጨረታ ላይ የታሸገ ጨረታ አስቀድመው አስገብተዋል። ውጤቱ እስኪታተም ይጠብቁ።'
                : 'You already placed a sealed bid on this auction. Wait for the published result.');
        }

        if (! $auction->allow_repeated_amounts) {
            $duplicate = Bid::query()
                ->where('auction_id', $auction->id)
                ->where('user_id', $user->id)
                ->where('status', 'accepted')
                ->where('amount', (string) $normalized)
                ->exists();

            if ($duplicate) {
                throw new AuctionRuleException(app()->getLocale() === 'am'
                    ? 'ይህን መጠን አስቀድመው አስገብተዋል። ይህ ጨረታ አንድ ተሳታፊ ተመሳሳይ መጠን ደግሞ እንዲያስገባ አይፈቅድም።'
                    : 'You have already submitted this amount, and this auction does not allow repeated amounts from the same participant.');
            }
        }

        return DB::transaction(function () use ($user, $auction, $amount, $idempotencyKey, $couponCode, $couponSnapshot, $couponRedemptionKey, $paymentTransaction) {
            $locked = Auction::query()->whereKey($auction->id)->lockForUpdate()->firstOrFail();

            if (! $locked->isOpenForBids()) {
                $this->audit->log('bid.rejected', $locked, [], [
                    'user_id' => $user->id,
                    'amount' => (string) $amount,
                    'reason' => 'Auction is not open.',
                ], $user);

                throw new AuctionRuleException('Bids are closed for this auction.');
            }

            $precision = (int) $locked->bid_precision;
            try {
                $parsed = Money::parse($amount, $precision);
            } catch (\InvalidArgumentException) {
                throw new AuctionRuleException(app()->getLocale() === 'am' ? 'ትክክለኛ የጨረታ መጠን ያስገቡ።' : 'Enter a valid bid amount.');
            } catch (RoundingNecessaryException) {
                throw new AuctionRuleException(app()->getLocale() === 'am'
                    ? 'ይህ ጨረታ ከተፈቀደው በላይ የአስርዮሽ ቦታዎችን ይጠቀማል።'
                    : 'This bid uses more decimal places than the auction allows.');
            }

            $normalized = $parsed->toScale(2, RoundingMode::Unnecessary);
            $min = BigDecimal::of((string) $locked->min_bid)->toScale(2, RoundingMode::Unnecessary);
            $max = BigDecimal::of((string) $locked->max_bid)->toScale(2, RoundingMode::Unnecessary);
            if ($normalized->isLessThan($min) || $normalized->isGreaterThan($max)) {
                throw new AuctionRuleException(app()->getLocale() === 'am'
                    ? 'የጨረታ መጠኑ በ'.money($min).' እና '.money($max).' መካከል መሆን አለበት።'
                    : 'Bid must be between '.money($min).' and '.money($max).'.');
            }

            if (! $locked->allow_repeated_amounts) {
                $duplicate = Bid::query()
                    ->where('auction_id', $locked->id)
                    ->where('user_id', $user->id)
                    ->where('status', 'accepted')
                    ->where('amount', (string) $normalized)
                    ->exists();

                if ($duplicate) {
                    throw new AuctionRuleException(app()->getLocale() === 'am'
                        ? 'ይህን መጠን አስቀድመው አስገብተዋል። ይህ ጨረታ አንድ ተሳታፊ ተመሳሳይ መጠን ደግሞ እንዲያስገባ አይፈቅድም።'
                        : 'You have already submitted this amount, and this auction does not allow repeated amounts from the same participant.');
                }
            }

            if ($locked->bids_per_user !== 'multiple') {
                $already = Bid::query()
                    ->where('auction_id', $locked->id)
                    ->where('user_id', $user->id)
                    ->where('status', 'accepted')
                    ->lockForUpdate()
                    ->exists();

                if ($already) {
                    throw new AuctionRuleException(app()->getLocale() === 'am'
                        ? 'በዚህ ጨረታ ላይ የታሸገ ጨረታ አስቀድመው አስገብተዋል። ውጤቱ እስኪታተም ይጠብቁ።'
                        : 'You already placed a sealed bid on this auction. Wait for the published result.');
                }
            }

            $couponQuote = null;
            if ($couponSnapshot !== null && $couponRedemptionKey !== null) {
                $couponQuote = $this->coupons->reservedQuote(
                    $couponSnapshot,
                    $user,
                    $locked,
                    $couponRedemptionKey,
                    $paymentTransaction,
                );
            } elseif (filled($couponCode)) {
                $couponQuote = $this->coupons->quote($couponCode, $user, $locked);
            }

            $paymentPayload = $paymentTransaction?->payload ?? [];
            $directEntryPayment = ($paymentPayload['purpose'] ?? '') === 'auction_entry_fee';
            if ($directEntryPayment) {
                $receipt = \App\Models\PaymentTransaction::query()->whereKey($paymentTransaction->id)->lockForUpdate()->firstOrFail();
                $expectedFee = Money::of((string) ($couponQuote['charged_fee'] ?? $paymentPayload['entry_fee'] ?? '-1'), 2);
                if ($receipt->status !== 'succeeded' || ! $receipt->verified_at
                    || (int) $receipt->user_id !== (int) $user->id
                    || (int) ($receipt->payload['auction_id'] ?? 0) !== (int) $locked->id
                    || ($receipt->payload['purpose'] ?? '') !== 'auction_entry_fee'
                    || ($receipt->payload['bid_idempotency_key'] ?? '') !== $idempotencyKey
                    || ! Money::of((string) ($receipt->payload['bid_amount'] ?? '-1'), 2)->isEqualTo($normalized)
                    || ! Money::of((string) $receipt->amount, 2)->isEqualTo($expectedFee)
                    || ! empty($receipt->payload['bid_id'])) {
                    throw new AuctionRuleException('This verified payment does not authorize this bid.');
                }
            }

            $bid = Bid::query()->create([
                'reference' => Reference::make('BID'),
                'auction_id' => $locked->id,
                'user_id' => $user->id,
                'amount' => (string) $normalized,
                'amount_minor' => Money::minor($parsed, 2),
                'precision' => $precision,
                'status' => 'accepted',
                'idempotency_key' => $idempotencyKey,
                'submitted_at' => now(),
                'ip_address' => request()->ip(),
            ]);

            $entryFee = Money::of((string) (
                $couponQuote['charged_fee']
                    ?? $paymentPayload['entry_fee']
                    ?? $locked->participation_fee
                    ?? '0'
            ), 2);
            if ($entryFee->isGreaterThan(BigDecimal::zero())) {
                $entryTxn = $directEntryPayment ? null : $this->wallets->debit(
                    $this->wallets->provision($user),
                    (string) $entryFee,
                    'participation_fee',
                    'participation-fee:bid:'.$idempotencyKey,
                    [
                        'auction_id' => $locked->id,
                        'bid_id' => $bid->id,
                        'description' => 'Entry fee for sealed bid on '.$locked->title,
                        'initiated_by' => $user->id,
                        'coupon_code' => $couponQuote['code'] ?? null,
                        'fee_before_coupon' => $couponQuote['participation_fee'] ?? null,
                        'coupon_discount' => $couponQuote['discount_amount'] ?? null,
                    ],
                );

                $participant = AuctionParticipant::query()
                    ->where('auction_id', $locked->id)
                    ->where('user_id', $user->id)
                    ->lockForUpdate()
                    ->first();

                if ($participant) {
                    $participant->fee_amount = (string) Money::of((string) $participant->fee_amount, 2)
                        ->plus($entryFee)
                        ->toScale(2, RoundingMode::HalfUp);
                    $participant->wallet_transaction_id = $participant->wallet_transaction_id ?: $entryTxn?->id;
                    $participant->save();
                }
            }

            if ($couponQuote !== null) {
                if ($couponSnapshot !== null && $couponRedemptionKey !== null) {
                    $this->coupons->acceptReservedPayment(
                        $couponQuote,
                        $user,
                        $locked,
                        $bid,
                        $couponRedemptionKey,
                        $paymentTransaction,
                    );
                } else {
                    $this->coupons->redeemWalletBid(
                        $couponQuote,
                        $user,
                        $locked,
                        $bid,
                        'wallet-bid:'.$idempotencyKey,
                    );
                }
            }

            app(BonusService::class)->awardForBid($bid);

            $this->notifications->send(
                $user,
                'bid_accepted',
                'Bid accepted',
                'Entry fee '.money($entryFee).($couponQuote ? ' (coupon '.$couponQuote['code'].' saved '.money($couponQuote['discount_amount']).')' : '').' was charged for your sealed bid on '.$locked->title.'. The bid amount is only due if you win, when the item is handed over.',
                route('auctions.show', $locked),
            );

            return $bid;
        });
    }

    public function invalidate(Bid $bid, User $actor, string $reason): Bid
    {
        if (trim($reason) === '') {
            throw new AuctionRuleException('An invalidation reason is required.');
        }

        return DB::transaction(function () use ($bid, $actor, $reason): Bid {
            $auction = Auction::query()->whereKey($bid->auction_id)->lockForUpdate()->firstOrFail();
            $lockedBid = Bid::query()->whereKey($bid->id)->lockForUpdate()->firstOrFail();
            if ($auction->result()->exists() || ! in_array($auction->status, ['live', 'paused', 'scheduled'], true)) {
                throw new AuctionRuleException('Bids cannot be changed after the auction result has been calculated.');
            }

            if ($lockedBid->status !== 'accepted') {
                return $lockedBid;
            }

            $lockedBid->status = 'invalidated';
            $lockedBid->invalidated_by = $actor->id;
            $lockedBid->invalidated_at = now();
            $lockedBid->invalidation_reason = $reason;
            $lockedBid->save();

            app(BonusService::class)->reverseLoyaltyForBid($lockedBid, $actor, 'A qualifying bid was invalidated: '.$reason);

            $this->audit->log('bid.invalidated', $lockedBid, ['status' => 'accepted'], ['status' => 'invalidated', 'reason' => $reason], $actor);
            $this->notifications->send($lockedBid->user, 'bid_invalidated', 'A bid was invalidated', 'Bid '.$lockedBid->reference.' was invalidated: '.$reason);

            return $lockedBid;
        }, 3);
    }
}
