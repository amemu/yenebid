<?php

namespace App\Http\Controllers;

use App\Exceptions\AuctionRuleException;
use App\Models\PaymentMethod;
use App\Models\PaymentTransaction;
use App\Models\PaymentWebhookEvent;
use App\Models\BonusTransaction;
use App\Models\SystemSetting;
use App\Services\Payments\PaymentManager;
use App\Services\Payments\ArifPayDriver;
use App\Services\Payments\StarPayDriver;
use App\Services\WalletDepositMethodCatalog;
use App\Services\WalletService;
use App\Support\ArifPaySettings;
use App\Support\EthiopianPhone;
use App\Support\StarPaySettings;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Validation\ValidationException;
use Throwable;

class WalletController extends Controller
{
    public function __construct(
        private readonly PaymentManager $payments,
        private readonly WalletService $wallets,
        private readonly WalletDepositMethodCatalog $depositMethodCatalog,
    ) {}

    public function apiWallet(Request $request)
    {
        $wallet = $this->wallets->provision($request->user());

        return [
            'currency' => $wallet->currency,
            'available_balance' => (string) $wallet->available_balance,
            'bonus_balance' => (string) $wallet->bonus_balance,
            'combined_balance' => (string) \Brick\Math\BigDecimal::of((string) $wallet->available_balance)->plus((string) $wallet->bonus_balance)->toScale(2),
            'reserved_balance' => (string) $wallet->reserved_balance,
            'pending_deposits' => (string) PaymentTransaction::query()->walletDeposits()->where('user_id', $request->user()->id)->whereIn('status', ['pending', 'pending_review'])->sum('amount'),
        ];
    }

    public function index(Request $request)
    {
        $wallet = $this->wallets->provision($request->user());
        $sort = $request->string('sort')->toString() ?: 'when';
        $dir = $request->string('dir')->toString() === 'asc' ? 'asc' : 'desc';
        $columns = [
            'reference' => 'reference',
            'type' => 'type',
            'amount' => 'amount',
            'balance' => 'combined_balance_after',
            'when' => 'created_at',
        ];
        $column = $columns[$sort] ?? 'created_at';
        $sort = array_key_exists($sort, $columns) ? $sort : 'when';

        $transactions = $wallet->transactions()
            ->selectRaw("wallet_transactions.*, wallet_transactions.balance_after + SUM(CASE WHEN wallet_transactions.direction = 'credit' THEN COALESCE(wallet_transactions.bonus_amount, 0) ELSE -COALESCE(wallet_transactions.bonus_amount, 0) END) OVER (PARTITION BY wallet_transactions.wallet_id ORDER BY wallet_transactions.id ROWS BETWEEN UNBOUNDED PRECEDING AND CURRENT ROW) AS combined_balance_after")
            ->orderBy($column, $dir)
            ->orderByDesc('id')
            ->paginate(10)
            ->withQueryString();

        $referenceFilters = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'reference_sort' => ['nullable', 'in:created_at,amount,status,reference'],
            'reference_dir' => ['nullable', 'in:asc,desc'],
        ]);
        $referenceSort = $referenceFilters['reference_sort'] ?? 'created_at';
        $referenceDir = $referenceFilters['reference_dir'] ?? 'desc';
        $referenceQuery = PaymentTransaction::query()
            ->with('method')
            ->where('user_id', $request->user()->id)
            ->whereNotIn('status', ['pending', 'pending_review'])
            ->when(filled($referenceFilters['q'] ?? null), function ($query) use ($referenceFilters): void {
                $term = '%'.trim((string) $referenceFilters['q']).'%';
                $query->where(function ($inner) use ($term): void {
                    $inner->where('reference', 'like', $term)
                        ->orWhere('provider_reference', 'like', $term)
                        ->orWhere('status', 'like', $term)
                        ->orWhereHas('method', fn ($method) => $method->where('name', 'like', $term));
                });
            });
        $references = $referenceQuery
            ->orderBy($referenceSort, $referenceDir)
            ->orderByDesc('id')
            ->paginate(10, ['*'], 'reference_page')
            ->withQueryString();
        $pending = PaymentTransaction::query()
            ->with('method')
            ->where('user_id', $request->user()->id)
            ->whereIn('status', ['pending', 'pending_review'])
            ->when(filled($referenceFilters['q'] ?? null), function ($query) use ($referenceFilters): void {
                $term = '%'.trim((string) $referenceFilters['q']).'%';
                $query->where(function ($inner) use ($term): void {
                    $inner->where('reference', 'like', $term)
                        ->orWhere('provider_reference', 'like', $term)
                        ->orWhere('status', 'like', $term)
                        ->orWhereHas('method', fn ($method) => $method->where('name', 'like', $term));
                });
            })
            ->latest('created_at')
            ->paginate(10, ['*'], 'pending_page')
            ->withQueryString();

        if ($request->boolean('ajax')) {
            return response()
                ->view('account.partials.wallet-rows', ['transactions' => $transactions])
                ->header('X-Has-More', $transactions->hasMorePages() ? '1' : '0');
        }

        $activeTab = $request->string('tab')->toString();
        if (! in_array($activeTab, ['reference', 'pending', 'activity'], true)) {
            $activeTab = 'reference';
        }

        return view('account.wallet', [
            'wallet' => $wallet,
            'transactions' => $transactions,
            'bonusTransactions' => $this->bonusHistory($request->user()->id),
            'sort' => $sort,
            'dir' => $dir,
            'references' => $references,
            'pending' => $pending,
            'referenceSort' => $referenceSort,
            'referenceDir' => $referenceDir,
            'search' => $referenceFilters['q'] ?? '',
            'activeTab' => $activeTab,
            'paymentMethods' => $this->enabledMethods(),
        ]);
    }

    public function depositForm(Request $request)
    {
        return view('account.deposit', [
            'methods' => $this->enabledMethods(),
            'bank' => SystemSetting::get('manual_bank_instructions', 'Transfer the exact charged amount and submit the bank reference. An administrator verifies it before the wallet is credited.'),
            'returnTo' => $request->query('return'),
        ]);
    }

    /**
     * @return Collection<int, PaymentMethod>
     */
    private function enabledMethods()
    {
        return $this->depositMethodCatalog->enabled();
    }

    public function starpayInstitutions(Request $request)
    {
        try {
            abort_unless(
                PaymentMethod::query()->where('driver', 'starpay')->where('enabled', true)->exists()
                    && StarPaySettings::isConfigured(),
                404,
            );

            /** @var StarPayDriver $driver */
            $driver = $this->payments->driver('starpay');

            return response()->json([
                'items' => $driver->institutions(),
                'phone' => $request->user()->phone,
            ], 200, [], JSON_INVALID_UTF8_SUBSTITUTE);
        } catch (AuctionRuleException $exception) {
            return response()->json(['message' => $exception->getMessage()], 503, [], JSON_INVALID_UTF8_SUBSTITUTE);
        } catch (Throwable $exception) {
            report($exception);

            return response()->json([
                'message' => 'StarPay wallets are temporarily unavailable. Try again shortly or contact support.',
            ], 503);
        }
    }

    public function arifpayWallets()
    {
        abort_unless(
            PaymentMethod::query()->where('driver', 'arifpay')->where('enabled', true)->exists()
                && ArifPaySettings::isConfigured(),
            404,
        );

        /** @var ArifPayDriver $driver */
        $driver = $this->payments->driver('arifpay');

        return response()->json(['items' => $driver->wallets()]);
    }

    public function deposit(Request $request)
    {
        $data = $request->validate([
            'amount' => ['required', 'decimal:0,2', 'numeric', 'min:1', 'max:1000000'],
            'method' => ['required', 'exists:payment_methods,code'],
            'bank_reference' => ['nullable', 'string', 'max:120'],
            'swift_code' => ['nullable', 'string', 'max:40'],
            'payment_type' => ['nullable', 'string', 'max:40'],
            'institution_name' => ['nullable', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:32'],
            'payment_initiation_type' => ['nullable', 'string', 'max:40'],
            'idempotency_key' => ['required', 'uuid'],
            'return_to' => ['nullable', 'string', 'max:255'],
        ]);

        $method = PaymentMethod::query()->where('code', $data['method'])->firstOrFail();
        if ($method->driver === 'arifpay') {
            $phone = (string) ($data['phone'] ?? $request->user()->phone ?? '');
            try {
                $phone = EthiopianPhone::normalize($phone);
            } catch (ValidationException) {
                throw ValidationException::withMessages([
                    'phone' => 'Enter 9 digits starting with 7 or 9 after the +251 prefix.',
                ]);
            }

            if (($data['payment_type'] ?? '') === 'MPESA' && ! preg_match('/^\+2517\d{8}$/', $phone)) {
                throw ValidationException::withMessages([
                    'phone' => 'M-Pesa numbers must start with 7 and contain 8 more digits.',
                ]);
            }

            $data['phone'] = $phone;
        }
        if ($method->driver === 'manual' && blank($data['bank_reference'])) {
            throw ValidationException::withMessages(['bank_reference' => 'Enter the bank transfer reference.']);
        }

        if ($method->driver === 'starpay' && blank($data['swift_code'] ?? null)) {
            throw ValidationException::withMessages(['swift_code' => 'Choose a StarPay wallet such as Telebirr or CBE Birr.']);
        }

        if ($method->driver === 'arifpay' && blank($data['payment_type'] ?? null)) {
            throw ValidationException::withMessages(['payment_type' => 'Choose an ArifPay wallet before continuing.']);
        }

        $payment = $this->payments->initiate(
            $request->user(),
            $method,
            (string) $data['amount'],
            $data['idempotency_key'],
            array_filter([
                'provider_reference' => $data['bank_reference'] ?? null,
                'return_to' => $this->safeReturn($data['return_to'] ?? null),
                'swift_code' => $data['swift_code'] ?? null,
                'payment_type' => $data['payment_type'] ?? null,
                'institution_name' => $data['institution_name'] ?? null,
                'phone' => $data['phone'] ?? $request->user()->phone,
                'payment_initiation_type' => $data['payment_initiation_type'] ?? null,
            ]),
        );

        if ($request->expectsJson() || $request->boolean('ajax')) {
            return response()->json([
                'payment' => [
                    'id' => $payment->id,
                    'reference' => $payment->reference,
                    'status' => $payment->status,
                    'amount' => (string) $payment->amount,
                    'charged_amount' => (string) $payment->charged_amount,
                    'provider_reference' => $payment->provider_reference,
                    'redirect_url' => $payment->payload['redirect_url'] ?? null,
                    'show_url' => route('wallet.deposits.show', $payment),
                    'status_url' => route('wallet.deposits.status', $payment),
                    'otp_url' => route('wallet.deposits.otp', $payment),
                    'initiation_type' => $payment->payload['payment_initiation_type'] ?? null,
                    'failure_reason' => $payment->failure_reason,
                    'message' => $payment->payload['arifpay']['user_message'] ?? null,
                    'institution_name' => $payment->payload['institution_name'] ?? null,
                    'provider' => $payment->method?->driver,
                ],
            ]);
        }

        $redirect = $payment->payload['redirect_url'] ?? route('wallet.deposits.show', $payment);

        return redirect()->to($redirect);
    }

    public function arifpayBoaHandoff(Request $request, PaymentTransaction $payment)
    {
        abort_unless(
            $payment->user_id === $request->user()->id
                && $payment->method?->driver === 'arifpay'
                && strtoupper((string) ($payment->payload['arifpay_payment_type'] ?? '')) === 'BOA',
            403,
        );

        $html = Cache::pull('arifpay.boa.handoff.'.$payment->id);
        abort_unless(is_string($html) && $html !== '', 404);

        return response($html, 200, [
            'Content-Type' => 'text/html; charset=UTF-8',
            'Cache-Control' => 'no-store, private',
            'Content-Security-Policy' => "default-src 'none'; script-src 'unsafe-inline'; style-src 'unsafe-inline'; img-src data: https:; form-action https:; base-uri 'none'; frame-ancestors 'none'",
            'Referrer-Policy' => 'no-referrer',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function depositStatus(Request $request, PaymentTransaction $payment)
    {
        abort_unless($payment->user_id === $request->user()->id, 403);
        $payment->load('method');

        if (in_array($payment->method?->driver, ['starpay', 'arifpay'], true) && $payment->status === 'pending') {
            $provider = (string) $payment->method->driver;
            $cacheTtl = $provider === 'arifpay' ? 2 : 10;
            $verification = Cache::remember($provider.'.verify.'.$payment->id, now()->addSeconds($cacheTtl),
                fn () => $this->payments->driver($provider)->verify($payment));
            if (($verification['status'] ?? 'pending') !== 'pending') {
                $payment = $this->payments->applyVerification($payment, $verification);
                Cache::forget($provider.'.verify.'.$payment->id);
            }
        }

        $wallet = $this->wallets->provision($request->user());
        $bonusAwards = collect();
        if ($payment->status === 'succeeded') {
            $bonusAwards = BonusTransaction::query()
                ->with('program')
                ->where('user_id', $payment->user_id)
                ->where(function ($query) use ($payment): void {
                    $query->where(fn ($deposit) => $deposit->where('source_type', 'deposit')->where('source_id', $payment->reference));
                    if (! empty($payment->payload['bid_id'])) {
                        $query->orWhere(fn ($bid) => $bid->where('source_type', 'bid')->where('source_id', (string) $payment->payload['bid_id']));
                    }
                })
                ->latest('credited_at')
                ->get();
        }
        $bonusAward = $bonusAwards->isNotEmpty() ? [
            'amount' => (string) $bonusAwards->reduce(
                fn ($total, $bonus) => $total->plus((string) $bonus->amount),
                \Brick\Math\BigDecimal::zero(),
            )->toScale(2),
            'title' => $bonusAwards->pluck('program')->filter()->map(fn ($program) => $program->localized('title'))->unique()->implode(' · ') ?: 'Bonus received',
        ] : null;

        return response()->json([
            'payment' => [
                'id' => $payment->id,
                'reference' => $payment->reference,
                'status' => $payment->status,
                'amount' => (string) $payment->amount,
                'provider_reference' => $payment->provider_reference,
                'failure_reason' => $payment->failure_reason,
                'message' => $payment->payload['arifpay']['user_message'] ?? null,
                'purpose' => $payment->payload['purpose'] ?? null,
                'bid_reference' => $payment->payload['bid_reference'] ?? null,
                'bid_error' => $payment->payload['bid_error'] ?? null,
                'refund_required' => (bool) ($payment->payload['refund_required'] ?? false),
                'bid_amount' => $payment->payload['bid_amount'] ?? null,
                'bonus_award' => $bonusAward,
            ],
            'wallet' => [
                'available_balance' => (string) $wallet->available_balance,
                'bonus_balance' => (string) $wallet->bonus_balance,
                'combined_balance' => (string) \Brick\Math\BigDecimal::of((string) $wallet->available_balance)->plus((string) $wallet->bonus_balance)->toScale(2),
                'currency' => $wallet->currency,
                'bonus_history_html' => $payment->status === 'succeeded'
                    ? view('account.partials.bonus-history', ['bonusTransactions' => $this->bonusHistory($request->user()->id)])->render()
                    : null,
            ],
        ]);
    }

    private function bonusHistory(int $userId): Collection
    {
        return BonusTransaction::query()
            ->where('user_id', $userId)
            ->with('program')
            ->latest('credited_at')
            ->orderByDesc('id')
            ->limit(20)
            ->get();
    }

    public function show(Request $request, PaymentTransaction $payment)
    {
        abort_unless($payment->user_id === $request->user()->id || $request->user()->canAdmin('payments.read'), 403);

        return view('account.deposit-show', ['payment' => $payment->load('method')]);
    }

    public function confirmStarPayOtp(Request $request, PaymentTransaction $payment)
    {
        abort_unless($payment->user_id === $request->user()->id && $payment->method?->driver === 'starpay', 403);
        if ($payment->status !== 'pending') {
            return $this->depositStatus($request, $payment);
        }
        $data = $request->validate(['otp_code' => ['required', 'digits_between:4,8']]);
        $verification = $this->payments->driver('starpay')->confirmOtp($payment, $data['otp_code']);
        $payment = $this->payments->applyVerification($payment, $verification);
        Cache::forget('starpay.verify.'.$payment->id);

        return $this->depositStatus($request, $payment);
    }

    public function instructions(Request $request, PaymentTransaction $payment)
    {
        abort_unless($payment->user_id === $request->user()->id, 403);

        return view('account.deposit-instructions', [
            'payment' => $payment->load('method'),
            'bank' => SystemSetting::get('manual_bank_instructions'),
        ]);
    }

    public function returned(Request $request, PaymentTransaction $payment)
    {
        abort_unless($payment->user_id === $request->user()->id, 403);
        $payment->load('method');

        if (in_array($payment->method->driver, ['chapa', 'arifpay'], true) && $payment->status === 'pending') {
            $verification = $this->payments->driver($payment->method->driver)->verify($payment);
            $payment = $this->payments->applyVerification($payment, $verification);
        }

        $target = $payment->payload['return_to'] ?? route('wallet.deposits.show', $payment);

        if (($payment->payload['purpose'] ?? '') === 'auction_entry_fee') {
            $message = $payment->status === 'succeeded'
                ? (filled($payment->payload['bid_reference'] ?? null) ? 'Participation fee verified; sealed bid '.$payment->payload['bid_reference'].' recorded. No wallet funds were added or deducted.'
                    : 'Payment confirmed, but the bid was not placed. Contact support for refund review before paying again.')
                : 'The auction payment is not confirmed yet. No wallet funds were added or deducted.';

            return redirect()->to($target)->with($payment->status === 'succeeded' && empty($payment->payload['bid_error']) ? 'success' : 'error', $message);
        }

        return redirect()->to($payment->status === 'succeeded' && ! empty($payment->payload['return_to']) ? $payment->payload['return_to'] : $target)
            ->with($payment->status === 'succeeded' ? 'success' : 'error', $payment->status === 'succeeded'
                ? 'Deposit verified and credited to your wallet.'
                : 'The deposit is not confirmed yet. Your wallet was not credited.');
    }

    public function sandboxCheckout(Request $request, PaymentTransaction $payment)
    {
        abort_unless(app()->environment(['local', 'testing']), 404);
        abort_unless($payment->user_id === $request->user()->id, 403);
        abort_unless($payment->method->driver === 'sandbox', 404);

        return view('account.sandbox-checkout', ['payment' => $payment]);
    }

    public function sandboxConfirm(Request $request, PaymentTransaction $payment)
    {
        abort_unless(app()->environment(['local', 'testing']), 404);
        abort_unless($payment->user_id === $request->user()->id, 403);

        $data = $request->validate([
            'decision' => ['required', 'in:pay,cancel'],
            'checkout_token' => ['required', 'string'],
        ]);

        if ($data['decision'] === 'cancel') {
            $payment->status = 'failed';
            $payment->failure_reason = 'Cancelled on the sandbox checkout page.';
            $payment->save();

            return redirect()->route('wallet.deposits.show', $payment)->with('error', 'Deposit cancelled. Your wallet was not credited.');
        }

        $verification = $this->payments->driver('sandbox')->verify($payment, [
            'sandbox_confirmed' => true,
            'checkout_token' => $data['checkout_token'],
        ]);
        $payment = $this->payments->applyVerification($payment, $verification);

        return redirect()->route('wallet.deposits.return', $payment);
    }

    public function chapaWebhook(Request $request)
    {
        $secret = (string) config('santim.chapa.webhook_secret');
        $signature = (string) ($request->header('x-chapa-signature') ?: $request->header('Chapa-Signature'));
        $expected = $secret !== '' ? hash_hmac('sha256', $request->getContent(), $secret) : '';

        if ($secret === '' || $signature === '' || ! hash_equals($expected, $signature)) {
            $this->payments->recordWebhook('chapa', 'rejected-'.Str::uuid(), $request->all(), 'rejected', 'Signature verification failed.');

            return response()->json(['message' => 'Invalid signature.'], 401);
        }

        $reference = (string) ($request->input('tx_ref') ?: $request->input('trx_ref') ?: '');
        $eventKey = $reference.':'.sha1($request->getContent());
        $existing = PaymentWebhookEvent::query()->where('event_key', 'chapa:'.$eventKey)->first();
        if ($existing && $existing->status === 'processed') {
            return response()->json(['message' => 'Already processed.']);
        }

        $payment = PaymentTransaction::query()->where('reference', $reference)->first();
        if (! $payment) {
            $this->payments->recordWebhook('chapa', $eventKey, $request->all(), 'unmatched', 'No local deposit matched this reference.');

            return response()->json(['message' => 'Unknown reference.'], 404);
        }

        $verification = $this->payments->driver('chapa')->verify($payment);
        $this->payments->applyVerification($payment, $verification);
        $this->payments->recordWebhook('chapa', $eventKey, $request->all(), 'processed');

        return response()->json(['message' => 'Verified.']);
    }

    public function starpayWebhook(Request $request)
    {
        $timestamp = (string) ($request->header('X-Timestamp') ?: $request->header('x-timestamp') ?: '');
        $signature = (string) ($request->header('X-Signature') ?: $request->header('x-signature') ?: '');
        $raw = $request->getContent();

        /** @var StarPayDriver $driver */
        $driver = $this->payments->driver('starpay');

        if (! $driver->verifyWebhookSignature($raw, $timestamp, $signature)) {
            return response()->json(['message' => 'Invalid signature.'], 401);
        }

        $billRef = (string) ($request->input('billRefNo')
            ?: $request->input('billRef')
            ?: $request->input('bill_ref')
            ?: $request->input('bill_ref_no')
            ?: '');
        if ($billRef === '') {
            return response()->json(['message' => 'Missing bill reference.'], 422);
        }
        $eventKey = ($billRef !== '' ? $billRef : 'unknown').':'.sha1($raw);
        $existing = PaymentWebhookEvent::query()->where('event_key', 'starpay:'.$eventKey)->first();
        if ($existing && $existing->status === 'processed') {
            return response()->json(['message' => 'Already processed.']);
        }

        $payment = PaymentTransaction::query()
            ->where('provider_reference', $billRef)
            ->whereHas('method', fn ($query) => $query->where('driver', 'starpay'))
            ->latest('id')
            ->first();

        if (! $payment) {
            $this->recordStarPayCallback($request, $eventKey, $billRef, 'unmatched');

            return response()->json(['message' => 'Unknown reference.'], 404);
        }

        if (in_array($payment->status, ['succeeded', 'failed', 'discrepancy'], true)) {
            $this->recordStarPayCallback($request, $eventKey, $billRef, 'processed');
            return response()->json(['message' => 'Already finalized.']);
        }
        // Keep a protected diagnostic copy even if the verification API times out.
        $this->recordStarPayCallback($request, $eventKey, $billRef, 'received');
        // Never credit the locally expected amount based only on a callback status.
        $verification = $driver->verify($payment);

        $this->payments->applyVerification($payment, $verification);
        Cache::forget('starpay.verify.'.$payment->id);
        $this->recordStarPayCallback($request, $eventKey, $billRef,
            ($verification['status'] ?? 'pending') === 'pending' ? 'pending' : 'processed');

        return response()->json(['message' => 'Verified.']);
    }

    private function recordStarPayCallback(Request $request, string $eventKey, string $billRef, string $status): void
    {
        $payload = $request->all();
        array_walk_recursive($payload, static function (&$value, $key): void {
            if (preg_match('/secret|api.?key|authorization|password|token|signature|otp|pin/i', (string) $key)) {
                $value = '[redacted]';
            }
        });

        PaymentWebhookEvent::query()->updateOrCreate(
            ['event_key' => 'starpay:'.$eventKey],
            [
                'provider' => 'starpay',
                'status' => $status,
                'payload' => [
                    'billRefNo' => $billRef,
                    'body_sha256' => hash('sha256', $request->getContent()),
                    // No request headers or unencrypted personal/secret fields in logs.
                    'callback_encrypted' => Crypt::encryptString(json_encode($payload, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE)),
                ],
                'processed_at' => now(),
            ],
        );
    }

    public function arifpayWebhook(Request $request)
    {
        $sessionId = (string) ($request->input('sessionId') ?: $request->input('uuid') ?: '');
        if ($sessionId === '' || strlen($sessionId) > 160) {
            $this->payments->recordWebhook('arifpay', 'rejected-'.Str::uuid(), $request->all(), 'rejected', 'Missing or invalid ArifPay session ID.');

            return response()->json(['message' => 'Invalid session.'], 400);
        }

        $eventKey = $sessionId.':'.sha1($request->getContent());
        $existing = PaymentWebhookEvent::query()->where('event_key', 'arifpay:'.$eventKey)->first();
        if ($existing && $existing->status === 'processed') {
            return response()->json(['message' => 'Already processed.']);
        }

        $payment = PaymentTransaction::query()
            ->whereHas('method', fn ($query) => $query->where('driver', 'arifpay'))
            ->where(function ($query) use ($sessionId): void {
                $query->where('provider_reference', $sessionId)
                    ->orWhere('payload->arifpay_session_id', $sessionId);
            })
            ->first();
        if (! $payment) {
            $this->payments->recordWebhook('arifpay', $eventKey, ['sessionId' => $sessionId], 'unmatched', 'No local deposit matched this session.');

            return response()->json(['message' => 'Unknown session.'], 404);
        }

        if (in_array($payment->status, ['succeeded', 'failed', 'discrepancy', 'deleted'], true)) {
            return response()->json(['message' => 'Already finalized.']);
        }

        // The webhook is only a signal to verify. Never trust its amount or status.
        $verification = $this->payments->driver('arifpay')->verify($payment);
        $this->payments->applyVerification($payment, $verification);
        $this->payments->recordWebhook(
            'arifpay',
            $eventKey,
            ['sessionId' => $sessionId, 'status' => $verification['status'] ?? 'pending'],
            ($verification['status'] ?? 'pending') === 'pending' ? 'pending' : 'processed',
        );

        return response()->json(['message' => 'Verified.']);
    }

    private function safeReturn(?string $path): ?string
    {
        if (! $path || ! str_starts_with($path, '/') || str_starts_with($path, '//')) {
            return null;
        }

        return $path;
    }
}
