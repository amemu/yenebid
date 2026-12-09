<?php

namespace App\Services\Payments;

use App\Exceptions\AuctionRuleException;
use App\Models\Auction;
use App\Models\PaymentMethod;
use App\Models\PaymentTransaction;
use App\Models\PaymentWebhookEvent;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\BidService;
use App\Services\BonusService;
use App\Services\NotificationService;
use App\Services\WalletService;
use App\Support\Money;
use App\Support\Reference;
use App\Support\ArifPaySettings;
use App\Support\StarPaySettings;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class PaymentManager
{
    public function __construct(
        private readonly WalletService $wallets,
        private readonly NotificationService $notifications,
        private readonly AuditLogger $audit,
        private readonly ChapaDriver $chapa,
        private readonly SandboxDriver $sandbox,
        private readonly ManualDriver $manual,
        private readonly StarPayDriver $starpay,
        private readonly ArifPayDriver $arifpay,
    ) {}

    public function driver(string $code): PaymentDriver
    {
        return match ($code) {
            'chapa' => $this->chapa,
            'sandbox' => $this->sandbox,
            'manual' => $this->manual,
            'starpay' => $this->starpay,
            'arifpay' => $this->arifpay,
            default => throw new AuctionRuleException('This payment method is not available.'),
        };
    }

    public function quote(PaymentMethod $method, string $amount): array
    {
        $deposit = Money::parse($amount, 2);
        $percent = BigDecimal::of((string) $method->fee_percent)->multipliedBy($deposit)->dividedBy(100, 2, RoundingMode::HalfUp);
        $fee = $percent->plus(Money::of((string) $method->fee_flat, 2));

        return [
            'amount' => (string) $deposit,
            'fee' => (string) $fee,
            'charged_amount' => (string) $deposit->plus($fee),
            'currency' => config('santim.currency', 'ETB'),
        ];
    }

    public function initiate(User $user, PaymentMethod $method, string $amount, string $idempotencyKey, array $extra = []): PaymentTransaction
    {
        try {
            return Cache::lock('payment-initiate:'.hash('sha256', $idempotencyKey), 45)
                ->block(3, fn () => $this->initiateLocked($user, $method, $amount, $idempotencyKey, $extra));
        } catch (LockTimeoutException) {
            throw new AuctionRuleException('This payment request is already being started. Wait briefly and check its status.');
        }
    }

    private function initiateLocked(User $user, PaymentMethod $method, string $amount, string $idempotencyKey, array $extra): PaymentTransaction
    {
        if (! $method->enabled) {
            throw new AuctionRuleException('This payment method is disabled.');
        }

        if ($method->driver === 'sandbox' && ! app()->environment(['local', 'testing'])) {
            throw new AuctionRuleException('Sandbox checkout is available only in local and testing environments.');
        }

        if ($method->driver === 'chapa' && ! config('santim.chapa.secret')) {
            throw new AuctionRuleException('Chapa cannot be used until the server secret key is configured.');
        }

        if ($method->driver === 'starpay' && ! StarPaySettings::isConfigured()) {
            throw new AuctionRuleException('StarPay cannot be used until the secret key is configured in admin.');
        }

        if ($method->driver === 'arifpay' && ! ArifPaySettings::isConfigured()) {
            throw new AuctionRuleException('ArifPay cannot be used until its API key is configured in admin.');
        }

        $existing = PaymentTransaction::query()->where('idempotency_key', $idempotencyKey)->first();
        if ($existing) {
            if ($existing->user_id !== $user->id || $existing->payment_method_id !== $method->id
                || ! Money::of((string) $existing->amount, 2)->isEqualTo(Money::parse($amount, 2))) {
                throw new AuctionRuleException('That payment request cannot be reused for this account or amount.');
            }
            foreach (['purpose', 'auction_id', 'bid_amount', 'coupon_code', 'swift_code', 'payment_type', 'phone', 'payment_initiation_type'] as $field) {
                if ($field === 'payment_initiation_type' && ! array_key_exists($field, $extra)) {
                    continue;
                }
                if ((string) ($existing->payload[$field] ?? '') !== (string) ($extra[$field] ?? '')) {
                    throw new AuctionRuleException('Payment details changed. Start a new payment request.');
                }
            }

            return $existing;
        }

        $quote = $this->quote($method, $amount);

        $payment = PaymentTransaction::query()->create([
            'reference' => Reference::make('DEP'),
            'user_id' => $user->id,
            'payment_method_id' => $method->id,
            'amount' => $quote['amount'],
            'fee' => $quote['fee'],
            'charged_amount' => $quote['charged_amount'],
            'currency' => $quote['currency'],
            'status' => $method->driver === 'manual' ? 'pending_review' : 'pending',
            'provider_reference' => $extra['provider_reference'] ?? null,
            'idempotency_key' => $idempotencyKey,
            'checkout_token' => Str::random(40),
            'payload' => $extra,
        ]);

        if (filled($extra['coupon_quote']['redemption_key'] ?? null)) {
            app(\App\Services\CouponService::class)->attachPayment($extra['coupon_quote']['redemption_key'], $payment);
        }

        try {
            $started = $this->driver($method->driver)->initialize($payment);
        } catch (\Throwable $exception) {
            $payment->forceFill([
                'status' => 'failed',
                'failure_reason' => $exception instanceof AuctionRuleException
                    ? $exception->getMessage() : 'The provider request could not be confirmed. Check payment history before retrying.',
            ])->save();
            app(\App\Services\CouponService::class)->failPayment($payment);
            if ($exception instanceof AuctionRuleException) {
                throw $exception;
            }
            throw new AuctionRuleException('The provider request could not be confirmed. Check payment history before retrying.');
        }
        $payment->provider_reference = $started['provider_reference'] ?? $payment->provider_reference;
        $payment->payload = array_merge($payment->payload ?? [], array_filter([
            'redirect_url' => $started['redirect_url'] ?? null,
            'starpay' => $method->driver === 'starpay' ? ($started['raw'] ?? null) : null,
            'arifpay' => $method->driver === 'arifpay' ? ($started['raw'] ?? null) : null,
            'message_id' => $started['message_id'] ?? null,
        ], fn ($value) => $value !== null));
        $payment->save();

        $isDirectBid = ($extra['purpose'] ?? '') === 'auction_entry_fee';
        $this->notifications->send(
            $user,
            'deposit_pending',
            $isDirectBid ? 'Auction payment started' : 'Wallet deposit started',
            $isDirectBid
                ? 'Participation-fee payment '.$payment->reference.' is pending. Your sealed bid is recorded only after verification. No wallet funds are added.'
                : 'Deposit '.$payment->reference.' for '.money($payment->amount).' is pending. Your wallet will be credited only after the payment is verified.',
            route('wallet.deposits.show', $payment),
        );

        return $payment;
    }

    public function applyVerification(PaymentTransaction $payment, array $verification, ?User $actor = null): PaymentTransaction
    {
        return DB::transaction(function () use ($payment, $verification, $actor) {
            // Serialize receipts for the same provider before locking payments.
            // Different pending rows cannot consume the same provider reference concurrently.
            $provider = PaymentMethod::query()->whereKey($payment->payment_method_id)->value('driver');
            PaymentMethod::query()->where('driver', $provider)->orderBy('id')->lockForUpdate()->get(['id']);
            $locked = PaymentTransaction::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();

            if ($locked->status === 'succeeded') {
                return $locked;
            }

            if (in_array($locked->status, ['failed', 'discrepancy', 'deleted'], true)) {
                return $locked;
            }

            $status = $verification['status'] ?? 'failed';

            if ($status !== 'success') {
                if (in_array($status, ['failed', 'cancelled'], true)) {
                    $locked->status = 'failed';
                    $locked->failure_reason = $verification['raw']['message'] ?? 'The provider did not confirm this payment.';
                    $locked->payload = array_merge($locked->payload ?? [], ['verification' => $verification['raw'] ?? []]);
                    $locked->save();
                    app(\App\Services\CouponService::class)->failPayment($locked);
                    $this->notifications->send($locked->user, 'deposit_failed', 'Wallet deposit failed', 'Deposit '.$locked->reference.' was not completed. Your wallet was not credited.');
                }

                return $locked->fresh();
            }

            $charged = Money::of((string) ($verification['charged_amount'] ?? '0'), 2);
            $expected = Money::of((string) $locked->charged_amount, 2);
            $currency = strtoupper((string) ($verification['currency'] ?? $locked->currency));

            if (! $charged->isEqualTo($expected) || $currency !== strtoupper($locked->currency)) {
                $locked->status = 'discrepancy';
                $locked->failure_reason = 'Verified amount or currency did not match the initiated deposit.';
                $locked->payload = array_merge($locked->payload ?? [], ['verification' => $verification['raw'] ?? []]);
                $locked->save();
                app(\App\Services\CouponService::class)->failPayment($locked);
                $this->audit->log('payment.discrepancy', $locked, [], $verification, $actor);

                return $locked;
            }

            $providerReference = $verification['provider_reference'] ?? null;
            $directBid = ($locked->payload['purpose'] ?? '') === 'auction_entry_fee';
            $originReference = $provider === 'arifpay' ? ($verification['session_reference'] ?? null) : $providerReference;
            if ($directBid && (! $providerReference || (string) $originReference !== (string) $locked->provider_reference)) {
                $locked->forceFill(['status' => 'discrepancy', 'failure_reason' => 'The verified payment reference did not match this auction payment.'])->save();
                app(\App\Services\CouponService::class)->failPayment($locked);

                return $locked;
            }
            if ($providerReference) {
                $duplicate = PaymentTransaction::query()
                    ->where('provider_reference', $providerReference)
                    ->where('id', '!=', $locked->id)
                    ->where('status', 'succeeded')
                    ->exists();

                if ($duplicate) {
                    $locked->status = 'discrepancy';
                    $locked->failure_reason = 'This provider reference was already used.';
                    $locked->save();
                    app(\App\Services\CouponService::class)->failPayment($locked);

                    return $locked;
                }

                $locked->provider_reference = $providerReference;
            }

            $transaction = null;
            if (! $directBid) {
                $wallet = $this->wallets->provision($locked->user);
                $transaction = $this->wallets->credit($wallet, (string) $locked->amount, 'deposit', 'deposit:'.$locked->reference, [
                    'description' => 'Wallet deposit '.$locked->reference,
                    'payment_transaction_id' => $locked->id,
                    'external_reference' => $locked->provider_reference,
                    'initiated_by' => $actor?->id ?? $locked->user_id,
                ]);
            }

            $locked->status = 'succeeded';
            $locked->verified_at = now();
            $locked->verified_by = $actor?->id;
            $locked->payload = array_merge($locked->payload ?? [], ['verification' => $verification['raw'] ?? []],
                $transaction ? ['wallet_transaction_id' => $transaction->id] : []);
            $locked->save();

            if (! $directBid) {
                app(BonusService::class)->awardDeposit($locked->fresh());
            }

            $purpose = (string) (($locked->payload['purpose'] ?? ''));
            if (in_array($purpose, ['sealed_bid', 'auction_entry_fee'], true)) {
                $this->completeSealedBidPayment($locked);
            } else {
                $this->notifications->send(
                    $locked->user,
                    'deposit_succeeded',
                    'Wallet deposit confirmed',
                    'Deposit '.$locked->reference.' credited '.money($locked->amount).' to your wallet.',
                    route('wallet.index'),
                );
            }

            return $locked->fresh();
        });
    }

    private function completeSealedBidPayment(PaymentTransaction $payment): void
    {
        $payload = $payment->payload ?? [];
        $auctionId = (int) ($payload['auction_id'] ?? 0);
        $bidAmount = (string) ($payload['bid_amount'] ?? '');
        $idempotency = (string) ($payload['bid_idempotency_key'] ?? ('bidpay:'.$payment->reference));
        $couponQuote = is_array($payload['coupon_quote'] ?? null) ? $payload['coupon_quote'] : null;
        $couponRedemptionKey = is_string($couponQuote['redemption_key'] ?? null) ? $couponQuote['redemption_key'] : null;
        $directBid = ($payload['purpose'] ?? '') === 'auction_entry_fee';

        $auction = Auction::query()->find($auctionId);
        try {
            if (! $auction || $bidAmount === '') {
                throw new AuctionRuleException('Missing auction or bid amount after payment.');
            }
            $bid = DB::transaction(function () use ($payment, $auction, $bidAmount, $idempotency, $couponQuote, $couponRedemptionKey) {
                $bid = app(BidService::class)->place(
                    $payment->user, $auction, $bidAmount, true, $idempotency,
                    null, $couponQuote, $couponRedemptionKey, $payment,
                );
                $payment->payload = array_merge($payment->payload ?? [], [
                    'bid_reference' => $bid->reference, 'bid_id' => $bid->id,
                    'bid_error' => null, 'refund_required' => false,
                ]);
                $payment->save();

                return $bid;
            });
            $title = 'Sealed bid placed';
            $message = $directBid
                ? 'Participation fee '.money($payment->amount).' was paid directly and sealed bid '.$bid->reference.' was placed on '.$auction->title.'. No wallet funds were added or deducted.'
                : 'Payment '.$payment->reference.' funded '.money($payment->amount).' and sealed bid '.$bid->reference.' was placed on '.$auction->title.'.';
        } catch (\Throwable $exception) {
            report($exception);
            $payment->refresh();
            app(\App\Services\CouponService::class)->failPayment($payment);
            $reason = $exception instanceof AuctionRuleException || $exception instanceof \Illuminate\Validation\ValidationException
                ? $exception->getMessage() : 'The bid could not be recorded. Contact support with the payment reference.';
            $payment->payload = array_merge($payment->payload ?? [], [
                'bid_error' => $reason,
                'refund_required' => $directBid,
            ]);
            $payment->save();
            $this->audit->log('payment.bid_not_placed', $payment, [], ['refund_required' => $directBid, 'reason' => $reason]);

            $title = $directBid ? 'Payment confirmed — refund review required' : 'Payment credited — bid not placed';
            $message = $directBid
                ? 'Payment '.$payment->reference.' succeeded but the bid was not placed. No wallet credit was created. Contact support for refund review. '.$reason
                : 'Payment '.$payment->reference.' credited your wallet, but the sealed bid could not be placed: '.$reason;
        }

        // An alert-delivery failure must not turn a recorded bid into a refund case.
        try {
            $this->notifications->send($payment->user, 'deposit_succeeded', $title, $message,
                $auction ? route('auctions.show', $auction) : route('wallet.deposits.show', $payment));
        } catch (\Throwable $notificationException) {
            report($notificationException);
        }
    }

    public function recordWebhook(string $provider, string $eventKey, array $payload, string $status, ?string $notes = null): PaymentWebhookEvent
    {
        return PaymentWebhookEvent::query()->firstOrCreate(
            ['event_key' => $provider.':'.$eventKey],
            [
                'provider' => $provider,
                'status' => $status,
                'payload' => $payload,
                'notes' => $notes,
                'processed_at' => now(),
            ],
        );
    }
}
