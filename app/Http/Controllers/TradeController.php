<?php

namespace App\Http\Controllers;

use App\Exceptions\AuctionRuleException;
use App\Models\Auction;
use App\Models\BonusTransaction;
use App\Models\PaymentTransaction;
use App\Models\Bid;
use App\Services\BidService;
use App\Services\ParticipationService;
use App\Services\Payments\PaymentManager;
use App\Services\SettlementService;
use App\Services\WalletDepositMethodCatalog;
use App\Support\Money;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Cache;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Validation\ValidationException;

class TradeController extends Controller
{
    public function __construct(
        private readonly ParticipationService $participation,
        private readonly BidService $bids,
        private readonly PaymentManager $payments,
    ) {}

    public function participate(Request $request, Auction $auction)
    {
        $data = $request->validate([
            'idempotency_key' => ['required', 'uuid'],
        ]);

        $participant = $this->participation->join($request->user(), $auction, $data['idempotency_key']);

        if ($request->expectsJson()) {
            return response()->json(['message' => 'Participation is active.', 'participant_id' => $participant->id]);
        }

        return redirect()->route('auctions.show', $auction)->with('success', 'Participation is active. You can submit bids.');
    }

    public function bid(Request $request, Auction $auction)
    {
        $key = 'bids:'.($request->user()->id);
        if (RateLimiter::tooManyAttempts($key, 30)) {
            return back()->with('error', app()->getLocale() === 'am'
                ? 'ብዙ ጊዜ ጨረታ ለማቅረብ ሞክረዋል። ትንሽ ጠብቀው እንደገና ይሞክሩ።'
                : 'Too many bid attempts. Wait a moment and try again.');
        }
        RateLimiter::hit($key, 60);

        $data = $request->validate([
            'amount' => ['required', 'string', 'max:20'],
            'idempotency_key' => ['required', 'uuid'],
            'coupon_code' => ['nullable', 'string', 'max:40'],
        ]);

        $bid = $this->bids->place(
            $request->user(),
            $auction,
            $data['amount'],
            true,
            $data['idempotency_key'],
            $data['coupon_code'] ?? null,
        );
        $bonusTransactions = BonusTransaction::query()
            ->with('program')
            ->where('user_id', $request->user()->id)
            ->where('source_type', 'bid')
            ->where('source_id', (string) $bid->id)
            ->latest('credited_at')
            ->get();
        $bonusAward = $bonusTransactions->isNotEmpty() ? [
            'amount' => (string) $bonusTransactions->reduce(
                fn ($total, $bonus) => $total->plus((string) $bonus->amount),
                BigDecimal::zero(),
            )->toScale(2),
            'title' => $bonusTransactions->pluck('program')->filter()->map(fn ($program) => $program->localized('title'))->unique()->implode(' · ') ?: 'Bonus received',
        ] : null;

        if ($request->expectsJson()) {
            return response()->json([
                'message' => 'Bid ID '.$bid->reference.' accepted for item '.$auction->reference.'. Only the entry fee was charged; the bid amount is due only if you win, at item handover.',
                'bid_id' => $bid->reference,
                'item_id' => $auction->reference,
                'reference' => $bid->reference,
                'amount' => (string) $bid->amount,
                'bonus_award' => $bonusAward,
            ]);
        }

        return redirect()->route('auctions.show', $auction)->with('success', 'Bid ID '.$bid->reference.' for '.money($bid->amount).' was accepted on item '.$auction->reference.'.');
    }

    public function couponQuote(Request $request, Auction $auction, \App\Services\CouponService $coupons)
    {
        $data = $request->validate([
            'coupon_code' => ['required', 'string', 'max:40'],
        ]);

        $quote = $coupons->quote($data['coupon_code'], $request->user(), $auction);

        return response()->json([
            'message' => 'Coupon applied to the participation fee.',
            'quote' => $quote,
        ]);
    }

    public function directPayBid(Request $request, Auction $auction, \App\Services\CouponService $coupons)
    {
        try {
            return Cache::lock('auction-direct:'.$auction->id.':'.$request->user()->id, 45)
                ->block(3, fn () => $this->startDirectPayBid($request, $auction, $coupons));
        } catch (LockTimeoutException) {
            throw new AuctionRuleException('A direct payment is already being started. Check its status before retrying.');
        }
    }

    private function startDirectPayBid(Request $request, Auction $auction, \App\Services\CouponService $coupons)
    {
        $key = 'bids:'.($request->user()->id);
        if (RateLimiter::tooManyAttempts($key, 30)) {
            throw ValidationException::withMessages(['amount' => 'Too many bid attempts. Wait a moment and try again.']);
        }
        RateLimiter::hit($key, 60);

        $data = $request->validate([
            'amount' => ['required', 'string', 'max:20'],
            'idempotency_key' => ['required', 'uuid'],
            'swift_code' => ['nullable', 'string', 'max:80'],
            'method' => ['nullable', 'string', 'max:80'],
            'payment_type' => ['nullable', 'string', 'max:40'],
            'expected_entry_fee' => ['nullable', 'numeric', 'decimal:0,2', 'min:0'],
            'expected_charged_amount' => ['nullable', 'numeric', 'decimal:0,2', 'min:0'],
            'payment_initiation_type' => ['required', 'string', 'in:USSD_PUSH'],
            'institution_name' => ['nullable', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:32'],
            'coupon_code' => ['nullable', 'string', 'max:40'],
        ]);

        $existing = PaymentTransaction::query()->where('idempotency_key', $data['idempotency_key'])->first();
        if ($existing) {
            $payload = $existing->payload ?? [];
            if ((int) $existing->user_id !== (int) $request->user()->id
                || ($payload['purpose'] ?? '') !== 'auction_entry_fee'
                || (int) ($payload['auction_id'] ?? 0) !== (int) $auction->id) {
                throw ValidationException::withMessages(['idempotency_key' => 'This request key belongs to a different payment.']);
            }
            try {
                $sameBid = Money::parse($data['amount'], 2)->isEqualTo(Money::of($payload['bid_amount'], 2));
            } catch (\InvalidArgumentException|\Brick\Math\Exception\RoundingNecessaryException) {
                $sameBid = false;
            }
            $same = $sameBid && (! filled($data['method'] ?? null) || $existing->method?->code === $data['method'])
                && strtoupper(trim((string) ($data['coupon_code'] ?? ''))) === strtoupper((string) ($payload['coupon_code'] ?? ''));
            foreach (['swift_code', 'payment_type', 'payment_initiation_type', 'phone'] as $field) {
                $value = $field === 'phone' ? ($data[$field] ?? $request->user()->phone) : ($data[$field] ?? '');
                $same = $same && (string) $value === (string) ($payload[$field] ?? '');
            }
            if (! $same) {
                throw ValidationException::withMessages(['idempotency_key' => 'This payment request has different details. Check the original payment before starting another.']);
            }

            return $this->directPayResponse($existing);
        }

        if (! $auction->isOpenForBids()) {
            throw new AuctionRuleException(app()->getLocale() === 'am' ? 'ይህ ጨረታ ለመጫረት ክፍት አይደለም።' : 'This auction is not open for bids.');
        }

        $errors = $request->user()->eligibilityErrors();
        if ($errors !== []) {
            throw new AuctionRuleException(implode(' ', $errors));
        }

        $methods = app(WalletDepositMethodCatalog::class)->enabled()
            ->whereIn('driver', ['starpay', 'arifpay']);
        $method = filled($data['method'] ?? null)
            ? $methods->firstWhere('code', $data['method'])
            : ($methods->firstWhere('driver', 'starpay') ?? $methods->first());
        if (! $method) {
            throw new AuctionRuleException('Direct payment is not enabled.');
        }
        if ($method->driver === 'starpay' && blank($data['swift_code'] ?? null)) {
            throw ValidationException::withMessages(['swift_code' => 'Choose a StarPay wallet.']);
        }
        if ($method->driver === 'arifpay' && blank($data['payment_type'] ?? null)) {
            throw ValidationException::withMessages(['payment_type' => 'Choose an ArifPay wallet.']);
        }

        $precision = (int) $auction->bid_precision;
        try {
            $bidAmount = Money::parse($data['amount'], $precision)->toScale(2, RoundingMode::Unnecessary);
        } catch (\InvalidArgumentException|\Brick\Math\Exception\RoundingNecessaryException) {
            throw ValidationException::withMessages(['amount' => 'Enter a valid sealed bid within the auction decimal precision.']);
        }
        $min = BigDecimal::of((string) $auction->min_bid)->toScale(2, RoundingMode::Unnecessary);
        $max = BigDecimal::of((string) $auction->max_bid)->toScale(2, RoundingMode::Unnecessary);
        if ($bidAmount->isLessThan($min) || $bidAmount->isGreaterThan($max)) {
            throw new AuctionRuleException('Bid must be between '.money($min).' and '.money($max).'.');
        }
        $accepted = Bid::query()->where('auction_id', $auction->id)->where('user_id', $request->user()->id)->where('status', 'accepted');
        if (($auction->bids_per_user !== 'multiple' && (clone $accepted)->exists())
            || (! $auction->allow_repeated_amounts && (clone $accepted)->where('amount', (string) $bidAmount)->exists())) {
            throw new AuctionRuleException('This bid has already been submitted. No new payment was started.');
        }
        $pending = PaymentTransaction::query()->where('user_id', $request->user()->id)
            ->whereIn('status', ['pending', 'pending_review'])
            ->whereIn('payload->purpose', ['sealed_bid', 'auction_entry_fee'])
            ->where('payload->auction_id', $auction->id)
            ->where('idempotency_key', '!=', $data['idempotency_key'])->exists();
        if ($pending) {
            throw new AuctionRuleException('An auction payment is already pending. Check its status before starting another.');
        }

        $couponQuote = null;
        $redemptionKey = 'payment-coupon:'.$data['idempotency_key'];
        if (filled($data['coupon_code'] ?? null)) {
            $couponQuote = $coupons->reservePayment($data['coupon_code'], $request->user(), $auction, $redemptionKey);
        }

        $entryFee = Money::of((string) ($couponQuote['charged_fee'] ?? $auction->participation_fee), 2);
        $extraBidFee = Money::of('0.00', 2);
        $total = $entryFee;
        if ((isset($data['expected_entry_fee']) && ! $total->isEqualTo(Money::of((string) $data['expected_entry_fee'], 2)))
            || (isset($data['expected_charged_amount'])
                && ! Money::of($this->payments->quote($method, (string) $total)['charged_amount'], 2)
                    ->isEqualTo(Money::of((string) $data['expected_charged_amount'], 2)))) {
            $coupons->failIntent($redemptionKey);
            throw ValidationException::withMessages(['amount' => 'The participation fee or payment fee changed. Refresh the auction and review the new amount before paying.']);
        }
        if (! $total->isGreaterThan(BigDecimal::zero())) {
            $coupons->failIntent($redemptionKey);
            throw new AuctionRuleException('No participation fee is due. Use Deduct Wallet & Place Bid; no payment is needed.');
        }

        try {
            $payment = $this->payments->initiate(
                $request->user(),
                $method,
                (string) $total,
                $data['idempotency_key'],
                array_filter([
                'purpose' => 'auction_entry_fee',
                'auction_id' => $auction->id,
                'auction_slug' => $auction->slug,
                'auction_reference' => $auction->reference,
                'auction_title' => $auction->title,
                'bid_amount' => (string) $bidAmount,
                'entry_fee' => (string) $entryFee,
                'entry_fee_before_discount' => (string) $auction->participation_fee,
                'coupon_quote' => $couponQuote,
                'coupon_code' => $couponQuote['code'] ?? null,
                'bid_fee' => (string) $extraBidFee,
                'bid_idempotency_key' => 'bid:'.$data['idempotency_key'],
                'swift_code' => $method->driver === 'starpay' ? ($data['swift_code'] ?? null) : null,
                'payment_type' => $method->driver === 'arifpay' ? ($data['payment_type'] ?? null) : null,
                'institution_name' => $data['institution_name'] ?? null,
                'phone' => $data['phone'] ?? $request->user()->phone,
                'payment_initiation_type' => $data['payment_initiation_type'] ?? null,
                'return_to' => route('auctions.show', $auction),
                'item_label' => 'Auction entry fee '.$auction->reference,
                ]),
            );
        } catch (\Throwable $exception) {
            $coupons->failIntent($redemptionKey);
            throw $exception;
        }
        if ($couponQuote !== null) {
            $coupons->attachPayment($redemptionKey, $payment);
        }

        return $this->directPayResponse($payment);
    }

    private function directPayResponse(PaymentTransaction $payment)
    {
        $payload = $payment->payload ?? [];

        return response()->json([
            'payment' => [
                'id' => $payment->id,
                'reference' => $payment->reference,
                'status' => $payment->status,
                'amount' => (string) $payment->amount,
                'charged_amount' => (string) $payment->charged_amount,
                'provider_reference' => $payment->provider_reference,
                'status_url' => route('wallet.deposits.status', $payment),
                'otp_url' => route('wallet.deposits.otp', $payment),
                'initiation_type' => $payment->payload['payment_initiation_type'] ?? null,
                'failure_reason' => $payment->failure_reason,
                'show_url' => route('wallet.deposits.show', $payment),
                'institution_name' => $payment->payload['institution_name'] ?? null,
                'provider' => $payment->method?->driver,
                'purpose' => $payload['purpose'] ?? null,
                'refund_required' => (bool) ($payload['refund_required'] ?? false),
                'redirect_url' => $payment->payload['redirect_url'] ?? null,
                'bid_reference' => $payment->payload['bid_reference'] ?? null,
                'bid_error' => $payment->payload['bid_error'] ?? null,
                'bid_amount' => (string) ($payload['bid_amount'] ?? ''),
                'entry_fee' => (string) ($payload['entry_fee'] ?? '0.00'),
                'coupon_discount' => (string) ($payload['coupon_quote']['discount_amount'] ?? '0.00'),
                'bid_fee' => (string) ($payload['bid_fee'] ?? '0.00'),
                'total' => (string) $payment->amount,
            ],
        ]);
    }

}
