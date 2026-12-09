<?php

namespace App\Services;

use App\Models\Auction;
use App\Models\AuctionCoupon;
use App\Models\Bid;
use App\Models\CouponRedemption;
use App\Models\PaymentTransaction;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CouponService
{
    /**
     * @return array{coupon_id: int, code: string, discount_percent: string, participation_fee: string, discount_amount: string, charged_fee: string}
     */
    public function quote(string $code, User $user, Auction $auction): array
    {
        $normalized = strtoupper(trim($code));
        $coupon = AuctionCoupon::query()
            ->whereRaw('UPPER(code) = ?', [$normalized])
            ->lockForUpdate()
            ->first();

        if (! $coupon || ! $coupon->isAvailableFor($auction)) {
            throw ValidationException::withMessages(['coupon_code' => 'This coupon is invalid, expired, or not available for this auction.']);
        }

        $this->assertUseAvailable($coupon, $user);

        $fee = BigDecimal::of((string) $auction->participation_fee)->toScale(2, RoundingMode::HalfUp);
        $discount = $fee
            ->multipliedBy((string) $coupon->discount_percent)
            ->dividedBy('100', 2, RoundingMode::HalfUp);
        $discount = BigDecimal::min($discount, $fee)->toScale(2, RoundingMode::HalfUp);

        return [
            'coupon_id' => $coupon->id,
            'code' => $coupon->code,
            'discount_percent' => (string) $coupon->discount_percent,
            'participation_fee' => (string) $fee,
            'discount_amount' => (string) $discount,
            'charged_fee' => (string) $fee->minus($discount)->toScale(2, RoundingMode::HalfUp),
        ];
    }

    /**
     * Reserves one per-user use before a provider payment starts.
     *
     * @return array{coupon_id: int, code: string, discount_percent: string, participation_fee: string, discount_amount: string, charged_fee: string, redemption_key: string}
     */
    public function reservePayment(string $code, User $user, Auction $auction, string $redemptionKey): array
    {
        return DB::transaction(function () use ($code, $user, $auction, $redemptionKey): array {
            $existing = CouponRedemption::query()->where('redemption_key', $redemptionKey)->lockForUpdate()->first();
            if ($existing) {
                if ((int) $existing->user_id !== (int) $user->id
                    || (int) $existing->auction_id !== (int) $auction->id
                    || strtoupper((string) $existing->code_snapshot) !== strtoupper(trim($code))) {
                    throw ValidationException::withMessages(['coupon_code' => 'This coupon request belongs to a different payment. Start a new request.']);
                }
                if ($existing->status !== 'pending') {
                    throw ValidationException::withMessages(['coupon_code' => 'This coupon reservation has already been completed. Start a new payment attempt.']);
                }
                return $this->snapshotFromRedemption($existing);
            }
            $quote = $this->quote($code, $user, $auction);
            CouponRedemption::query()->create([
                ...$this->redemptionFields($quote),
                'user_id' => $user->id,
                'auction_id' => $auction->id,
                'redemption_key' => $redemptionKey,
                'status' => 'pending',
            ]);

            return [...$quote, 'redemption_key' => $redemptionKey];
        }, 3);
    }

    /**
     * @param  array{coupon_id?: int}  $snapshot
     * @return array{coupon_id: int, code: string, discount_percent: string, participation_fee: string, discount_amount: string, charged_fee: string}
     */
    public function reservedQuote(array $snapshot, User $user, Auction $auction, string $redemptionKey, ?PaymentTransaction $payment = null): array
    {
        $redemption = CouponRedemption::query()->where('redemption_key', $redemptionKey)->lockForUpdate()->first();
        if (! $redemption
            || $redemption->status !== 'pending'
            || (int) $redemption->user_id !== (int) $user->id
            || (int) $redemption->auction_id !== (int) $auction->id
            || (int) $redemption->auction_coupon_id !== (int) ($snapshot['coupon_id'] ?? 0)
            || ($payment && (int) $redemption->payment_transaction_id !== (int) $payment->id)) {
            throw ValidationException::withMessages(['coupon_code' => 'The reserved coupon is no longer available. Start the payment again.']);
        }

        return $this->snapshotFromRedemption($redemption);
    }

    public function attachPayment(string $redemptionKey, PaymentTransaction $payment): void
    {
        CouponRedemption::query()
            ->where('redemption_key', $redemptionKey)
            ->where('status', 'pending')
            ->update(['payment_transaction_id' => $payment->id, 'updated_at' => now('UTC')]);
    }

    public function failPayment(PaymentTransaction $payment): void
    {
        CouponRedemption::query()
            ->where('payment_transaction_id', $payment->id)
            ->where('status', 'pending')
            ->update(['status' => 'failed', 'updated_at' => now('UTC')]);
    }

    public function failIntent(string $redemptionKey): void
    {
        CouponRedemption::query()
            ->where('redemption_key', $redemptionKey)
            ->where('status', 'pending')
            ->whereNull('payment_transaction_id')
            ->update(['status' => 'failed', 'updated_at' => now('UTC')]);
    }

    /**
     * @param  array{coupon_id?: int, code?: string, discount_percent?: string, participation_fee?: string, discount_amount?: string, charged_fee?: string, redemption_key?: string}  $snapshot
     * @return array{coupon_id: int, code: string, discount_percent: string, participation_fee: string, discount_amount: string, charged_fee: string}
     */
    public function acceptReservedPayment(array $snapshot, User $user, Auction $auction, Bid $bid, string $redemptionKey, ?PaymentTransaction $payment = null): array
    {
        $redemption = CouponRedemption::query()->where('redemption_key', $redemptionKey)->lockForUpdate()->first();
        if (! $redemption
            || $redemption->status !== 'pending'
            || (int) $redemption->user_id !== (int) $user->id
            || (int) $redemption->auction_id !== (int) $auction->id
            || (int) $redemption->auction_coupon_id !== (int) ($snapshot['coupon_id'] ?? 0)) {
            throw ValidationException::withMessages(['coupon_code' => 'The reserved coupon is no longer available. Start the payment again.']);
        }
        if ($payment && (int) $redemption->payment_transaction_id !== (int) $payment->id) {
            throw ValidationException::withMessages(['coupon_code' => 'The coupon reservation does not match this payment.']);
        }

        $redemption->forceFill([
            'bid_id' => $bid->id,
            'status' => 'redeemed',
            'redeemed_at' => now('UTC'),
        ])->save();

        return $this->snapshotFromRedemption($redemption);
    }

    /**
     * @param  array{coupon_id: int, code: string, discount_percent: string, participation_fee: string, discount_amount: string, charged_fee: string}  $quote
     */
    public function redeemWalletBid(array $quote, User $user, Auction $auction, Bid $bid, string $redemptionKey): void
    {
        CouponRedemption::query()->create([
            ...$this->redemptionFields($quote),
            'user_id' => $user->id,
            'auction_id' => $auction->id,
            'bid_id' => $bid->id,
            'redemption_key' => $redemptionKey,
            'status' => 'redeemed',
            'redeemed_at' => now('UTC'),
        ]);
    }

    /**
     * @return array{coupon_id: int, code: string, discount_percent: string, participation_fee: string, discount_amount: string, charged_fee: string, redemption_key: string}
     */
    private function snapshotFromRedemption(CouponRedemption $redemption): array
    {
        return [
            'coupon_id' => (int) $redemption->auction_coupon_id,
            'code' => $redemption->code_snapshot,
            'discount_percent' => (string) $redemption->discount_percent,
            'participation_fee' => (string) $redemption->participation_fee,
            'discount_amount' => (string) $redemption->discount_amount,
            'charged_fee' => (string) $redemption->charged_fee,
            'redemption_key' => $redemption->redemption_key,
        ];
    }

    /**
     * @param  array{coupon_id: int, code: string, discount_percent: string, participation_fee: string, discount_amount: string, charged_fee: string}  $quote
     * @return array{auction_coupon_id: int, code_snapshot: string, discount_percent: string, participation_fee: string, discount_amount: string, charged_fee: string}
     */
    private function redemptionFields(array $quote): array
    {
        return [
            'auction_coupon_id' => $quote['coupon_id'],
            'code_snapshot' => $quote['code'],
            'discount_percent' => $quote['discount_percent'],
            'participation_fee' => $quote['participation_fee'],
            'discount_amount' => $quote['discount_amount'],
            'charged_fee' => $quote['charged_fee'],
        ];
    }

    private function assertUseAvailable(AuctionCoupon $coupon, User $user): void
    {
        if ($coupon->max_uses_per_user === null) {
            return;
        }
        $inFlightCutoff = now('UTC')->subMinutes(30);
        $count = CouponRedemption::query()
            ->where('auction_coupon_id', $coupon->id)
            ->where('user_id', $user->id)
            ->where(function ($query) use ($inFlightCutoff): void {
                $query->where('status', 'redeemed')
                    ->orWhere(fn ($pending) => $pending->where('status', 'pending')->where('created_at', '>=', $inFlightCutoff));
            })
            ->count();
        if ($count >= $coupon->max_uses_per_user) {
            throw ValidationException::withMessages(['coupon_code' => 'You have reached the use limit for this coupon.']);
        }
    }
}
