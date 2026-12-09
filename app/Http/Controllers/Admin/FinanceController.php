<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\AuctionRuleException;
use App\Http\Controllers\Controller;
use App\Models\AuctionSettlement;
use App\Models\Delivery;
use App\Models\LedgerEntry;
use App\Models\PaymentTransaction;
use App\Models\Refund;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use App\Services\AuditLogger;
use App\Services\BonusService;
use App\Services\NotificationService;
use App\Services\Payments\PaymentManager;
use App\Services\SettlementService;
use App\Services\WalletService;
use App\Support\AdminListFilters;
use Brick\Math\BigDecimal;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class FinanceController extends Controller
{
    public function __construct(
        private readonly WalletService $wallets,
        private readonly PaymentManager $payments,
        private readonly AuditLogger $audit,
        private readonly NotificationService $notifications,
        private readonly SettlementService $settlements,
    ) {}

    public function wallets(Request $request)
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'amount_min' => ['nullable', 'numeric', 'min:0'],
            'amount_max' => ['nullable', 'numeric', 'min:0'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);

        $wallets = Wallet::query()
            ->with('user')
            ->when(filled($filters['q'] ?? null), function ($query) use ($filters): void {
                $term = '%'.trim((string) $filters['q']).'%';
                $query->whereHas('user', function ($user) use ($term): void {
                    $user->where('first_name', 'like', $term)
                        ->orWhere('last_name', 'like', $term)
                        ->orWhere('name', 'like', $term)
                        ->orWhere('phone', 'like', $term);
                });
            })
            ->when(isset($filters['amount_min']) && $filters['amount_min'] !== '', fn ($query) => $query->where('available_balance', '>=', $filters['amount_min']))
            ->when(isset($filters['amount_max']) && $filters['amount_max'] !== '', fn ($query) => $query->where('available_balance', '<=', $filters['amount_max']))
            ->when(filled($filters['from'] ?? null), fn ($query) => $query->whereDate('updated_at', '>=', $filters['from']))
            ->when(filled($filters['to'] ?? null), fn ($query) => $query->whereDate('updated_at', '<=', $filters['to']))
            ->latest('updated_at')
            ->paginate(20)
            ->withQueryString();

        return view('admin.finance.wallets', [
            'wallets' => $wallets,
            'customerFunds' => Wallet::query()->sum('available_balance'),
            'filters' => [
                'q' => $filters['q'] ?? '',
                'amount_min' => $filters['amount_min'] ?? '',
                'amount_max' => $filters['amount_max'] ?? '',
                'from' => $filters['from'] ?? '',
                'to' => $filters['to'] ?? '',
            ],
        ]);
    }

    public function showWallet(Request $request, Wallet $wallet)
    {
        $wallet->load('user');

        $filters = $request->validate([
            'amount_min' => ['nullable', 'numeric', 'min:0'],
            'amount_max' => ['nullable', 'numeric', 'min:0'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'type' => ['nullable', 'string', 'max:40'],
            'direction' => ['nullable', 'in:credit,debit'],
            'q' => ['nullable', 'string', 'max:120'],
        ]);

        $transactions = $wallet->transactions()
            ->selectRaw("wallet_transactions.*, wallet_transactions.balance_after + SUM(CASE WHEN wallet_transactions.direction = 'credit' THEN COALESCE(wallet_transactions.bonus_amount, 0) ELSE -COALESCE(wallet_transactions.bonus_amount, 0) END) OVER (PARTITION BY wallet_transactions.wallet_id ORDER BY wallet_transactions.id ROWS BETWEEN UNBOUNDED PRECEDING AND CURRENT ROW) AS combined_balance_after")
            ->when(filled($filters['q'] ?? null), function ($query) use ($filters): void {
                $term = '%'.trim((string) $filters['q']).'%';
                $query->where(fn ($inner) => $inner
                    ->where('reference', 'like', $term)
                    ->orWhere('description', 'like', $term)
                    ->orWhere('type', 'like', $term)
                    ->orWhere('external_reference', 'like', $term));
            })
            ->when(isset($filters['amount_min']) && $filters['amount_min'] !== '', fn ($query) => $query->where('amount', '>=', $filters['amount_min']))
            ->when(isset($filters['amount_max']) && $filters['amount_max'] !== '', fn ($query) => $query->where('amount', '<=', $filters['amount_max']))
            ->when(filled($filters['from'] ?? null), fn ($query) => $query->whereDate('created_at', '>=', $filters['from']))
            ->when(filled($filters['to'] ?? null), fn ($query) => $query->whereDate('created_at', '<=', $filters['to']))
            ->when(filled($filters['type'] ?? null), fn ($query) => $query->where('type', $filters['type']))
            ->when(filled($filters['direction'] ?? null), fn ($query) => $query->where('direction', $filters['direction']))
            ->latest()
            ->paginate(20)
            ->withQueryString();

        return view('admin.finance.wallet', [
            'wallet' => $wallet,
            'transactions' => $transactions,
            'reconciliation' => $this->wallets->reconcile($wallet),
            'filters' => [
                'amount_min' => $filters['amount_min'] ?? '',
                'amount_max' => $filters['amount_max'] ?? '',
                'from' => $filters['from'] ?? '',
                'to' => $filters['to'] ?? '',
                'type' => $filters['type'] ?? '',
                'direction' => $filters['direction'] ?? '',
                'q' => $filters['q'] ?? '',
            ],
        ]);
    }

    public function adjust(Request $request, Wallet $wallet)
    {
        $data = $request->validate([
            'direction' => ['required', 'in:credit,debit'],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'reason' => ['required', 'string', 'min:8', 'max:500'],
            'idempotency_key' => ['required', 'uuid'],
        ]);

        $type = $data['direction'] === 'credit' ? 'adjustment_credit' : 'adjustment_debit';
        $method = $data['direction'] === 'credit' ? 'credit' : 'debit';
        $transaction = $this->wallets->{$method}($wallet, (string) $data['amount'], $type, 'adjust:'.$data['idempotency_key'], [
            'description' => $data['reason'],
            'initiated_by' => $request->user()->id,
        ]);

        $this->audit->log('wallet.adjusted', $transaction, [], ['reason' => $data['reason'], 'direction' => $data['direction']], $request->user());
        $this->notifications->send($wallet->user, 'wallet_adjustment', 'Wallet adjustment', $data['reason'].' Amount: '.money($data['amount']).'.', route('wallet.index'));

        return back()->with('success', 'Adjustment posted to the ledger.');
    }

    public function topUpUser(Request $request, User $user)
    {
        if ($request->user()->is($user)) {
            throw ValidationException::withMessages([
                'amount' => 'You cannot manually top up your own wallet.',
            ]);
        }

        $data = $request->validate([
            'amount' => ['required', 'numeric', 'decimal:0,2', 'gt:0', 'max:1000000'],
            'reason' => ['required', 'string', 'min:8', 'max:500'],
            'idempotency_key' => ['required', 'uuid'],
        ]);

        $wallet = $this->wallets->provision($user);
        $key = 'admin-top-up:'.$data['idempotency_key'];

        [$transaction, $created] = DB::transaction(function () use ($request, $user, $wallet, $data, $key): array {
            $lockedWallet = Wallet::query()->whereKey($wallet->id)->lockForUpdate()->firstOrFail();
            $existing = WalletTransaction::query()->where('idempotency_key', $key)->first();

            if ($existing) {
                if ($existing->wallet_id !== $lockedWallet->id || $existing->type !== 'adjustment_credit') {
                    throw ValidationException::withMessages([
                        'idempotency_key' => 'This request reference has already been used for another transaction.',
                    ]);
                }

                return [$existing, false];
            }

            $transaction = $this->wallets->credit(
                $lockedWallet,
                (string) $data['amount'],
                'adjustment_credit',
                $key,
                [
                    'description' => 'Admin wallet top-up: '.$data['reason'],
                    'initiated_by' => $request->user()->id,
                ],
            );

            $this->audit->log('wallet.manual_top_up', $transaction, [], [
                'user_id' => $user->id,
                'amount' => (string) $transaction->amount,
                'reason' => $data['reason'],
                'reference' => $transaction->reference,
            ], $request->user());

            return [$transaction, true];
        });

        if ($created) {
            $this->notifications->send(
                $user,
                'wallet_adjustment',
                'Wallet top-up',
                'An administrator added '.money($transaction->amount).' to your wallet. Reason: '.$data['reason'],
                route('wallet.index'),
            );
        }

        return back()->with('success', $created
            ? 'Manual top-up added to the wallet ledger.'
            : 'This top-up request was already processed; no extra funds were added.');
    }

    public function payments(Request $request)
    {
        $filters = AdminListFilters::validated($request, [
            'status' => ['nullable', 'string', 'max:40'],
        ]);
        $term = AdminListFilters::term($filters);

        $payments = PaymentTransaction::query()->walletDeposits()->with(['user', 'method'])
            ->when($term, function ($query) use ($term): void {
                $query->where(function ($inner) use ($term): void {
                    $inner->where('reference', 'like', $term)
                        ->orWhere('provider_reference', 'like', $term)
                        ->orWhereHas('user', function ($user) use ($term): void {
                            $user->where('name', 'like', $term)
                                ->orWhere('first_name', 'like', $term)
                                ->orWhere('last_name', 'like', $term)
                                ->orWhere('phone', 'like', $term);
                        });
                });
            })
            ->when(filled($filters['status'] ?? null), fn ($query) => $query->where('status', $filters['status']))
            ->when(filled($filters['from'] ?? null), fn ($query) => $query->whereDate('created_at', '>=', $filters['from']))
            ->when(filled($filters['to'] ?? null), fn ($query) => $query->whereDate('created_at', '<=', $filters['to']))
            ->latest()
            ->paginate(20)
            ->withQueryString();
        $manualTopUps = WalletTransaction::query()->with(['user', 'initiator'])
            ->where('type', 'adjustment_credit')
            ->where('direction', 'credit')
            ->where('idempotency_key', 'like', 'admin-top-up:%')
            ->when($term, function ($query) use ($term): void {
                $query->where(function ($inner) use ($term): void {
                    $inner->where('reference', 'like', $term)
                        ->orWhere('description', 'like', $term)
                        ->orWhereHas('user', function ($user) use ($term): void {
                            $user->where('name', 'like', $term)
                                ->orWhere('first_name', 'like', $term)
                                ->orWhere('last_name', 'like', $term)
                                ->orWhere('phone', 'like', $term);
                        });
                });
            })
            ->when(filled($filters['from'] ?? null), fn ($query) => $query->whereDate('created_at', '>=', $filters['from']))
            ->when(filled($filters['to'] ?? null), fn ($query) => $query->whereDate('created_at', '<=', $filters['to']))
            ->latest()
            ->paginate(20, ['*'], 'topups_page')
            ->withQueryString();
        $topUpReferences = $manualTopUps->getCollection()->pluck('reference');
        $reversedTopUpReferences = WalletTransaction::query()
            ->where('type', 'adjustment_debit')
            ->where('direction', 'debit')
            ->where('idempotency_key', 'like', 'admin-top-up-reversal:%')
            ->whereIn('external_reference', $topUpReferences)
            ->pluck('external_reference')
            ->all();

        return view('admin.finance.payments', [
            'payments' => $payments,
            'manualTopUps' => $manualTopUps,
            'reversedTopUpReferences' => $reversedTopUpReferences,
            'filters' => AdminListFilters::bag($filters, ['q', 'from', 'to', 'status']),
            'statuses' => ['pending', 'pending_review', 'succeeded', 'failed', 'discrepancy', 'deleted'],
        ]);
    }

    public function bulkPayments(Request $request)
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer', 'exists:payment_transactions,id'],
            'bulk_action' => ['required', 'in:approve,reject,delete'],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        if ($data['bulk_action'] === 'reject' && blank($data['reason'])) {
            return back()->with('error', 'A rejection reason is required.');
        }

        $payments = PaymentTransaction::query()->walletDeposits()->with('method')->whereIn('id', $data['ids'])->get();
        $count = 0;
        $skipped = [];

        foreach ($payments as $payment) {
            if ($data['bulk_action'] === 'delete') {
                try {
                    $result = $this->deletePaymentRecord($payment, $request->user());
                    if (! $result['deleted']) {
                        $skipped[] = $payment->reference.' (already deleted; no second wallet adjustment was made)';

                        continue;
                    }
                    $count++;
                } catch (AuctionRuleException $exception) {
                    $skipped[] = $payment->reference.' ('.$exception->getMessage().')';
                } catch (\Throwable $exception) {
                    report($exception);
                    $skipped[] = $payment->reference.' (could not be deleted safely; inspect its details and application logs)';
                }

                continue;
            }

            if ($payment->method?->driver !== 'manual' || $payment->status !== 'pending_review') {
                $reason = $payment->status === 'succeeded'
                    ? 'already credited; choose Delete to reverse it'
                    : 'only pending manual deposits can be verified or rejected';
                $skipped[] = $payment->reference.' ('.$reason.')';

                continue;
            }

            try {
                if ($data['bulk_action'] === 'approve') {
                    $verification = $this->payments->driver('manual')->verify($payment, [
                        'admin_approved' => true,
                        'provider_reference' => $payment->provider_reference,
                    ]);
                    $result = $this->payments->applyVerification($payment, $verification, $request->user());
                    if ($result->status !== 'succeeded') {
                        $skipped[] = $payment->reference.' (verification did not complete: '.($result->failure_reason ?: $result->status).')';

                        continue;
                    }
                    $this->audit->log('payment.approved', $result, [], [], $request->user());
                } else {
                    $payment->forceFill([
                        'status' => 'failed',
                        'failure_reason' => $data['reason'],
                        'verified_by' => $request->user()->id,
                    ])->save();
                    $this->audit->log('payment.rejected', $payment, [], ['reason' => $data['reason']], $request->user());
                }
                $count++;
            } catch (\Throwable $exception) {
                report($exception);
                $skipped[] = $payment->reference.' ('.$exception->getMessage().')';
            }
        }

        $message = $data['bulk_action'] === 'delete'
            ? "Deleted {$count} deposit(s)."
            : "Processed {$count} deposit(s).";
        if ($skipped !== []) {
            $message .= ' Not processed: '.implode('; ', array_slice($skipped, 0, 5));
            if (count($skipped) > 5) {
                $message .= '; and '.(count($skipped) - 5).' more.';
            }
        }

        return $count > 0
            ? back()->with('success', $message)
            : back()->with('error', $message);
    }

    public function showPayment(PaymentTransaction $payment)
    {
        abort_if(($payment->payload['purpose'] ?? '') === 'auction_entry_fee', 404);
        $payment->load(['user', 'method']);
        $walletTransactions = WalletTransaction::query()
            ->where('payment_transaction_id', $payment->id)
            ->with('entries.account')
            ->latest('id')
            ->get();

        return view('admin.finance.payment-show', [
            'payment' => $payment,
            'walletTransactions' => $walletTransactions,
        ]);
    }

    public function deletePayment(Request $request, PaymentTransaction $payment)
    {
        try {
            $result = $this->deletePaymentRecord($payment, $request->user());
        } catch (AuctionRuleException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        if (! $result['deleted']) {
            return back()->with('error', 'This deposit was already deleted; no second wallet adjustment was made.');
        }

        return redirect()->route('admin.payments.show', $payment)->with(
            'success',
            $result['reversed']
                ? 'Deposit marked deleted and its wallet credit was reversed once. The ledger and payment history were retained.'
                : 'Deposit marked deleted. It was not credited, so no wallet deduction was made.',
        );
    }

    public function deleteManualTopUp(Request $request, WalletTransaction $transaction)
    {
        abort_unless(
            $transaction->type === 'adjustment_credit'
                && $transaction->direction === 'credit'
                && $transaction->status === 'posted'
                && str_starts_with($transaction->idempotency_key, 'admin-top-up:'),
            404,
        );

        try {
            $reversed = DB::transaction(function () use ($request, $transaction): bool {
                $locked = WalletTransaction::query()->whereKey($transaction->id)->lockForUpdate()->firstOrFail();
                abort_unless(
                    $locked->type === 'adjustment_credit'
                        && $locked->direction === 'credit'
                        && $locked->status === 'posted'
                        && str_starts_with($locked->idempotency_key, 'admin-top-up:'),
                    404,
                );

                $idempotencyKey = 'admin-top-up-reversal:'.$locked->id;
                if (WalletTransaction::query()->where('idempotency_key', $idempotencyKey)->exists()) {
                    return false;
                }

                $wallet = Wallet::query()->whereKey($locked->wallet_id)->lockForUpdate()->firstOrFail();
                if (BigDecimal::of((string) $wallet->available_balance)->isLessThan(BigDecimal::of((string) $locked->amount))) {
                    throw new AuctionRuleException(
                        'This top-up cannot be reversed because the wallet no longer has enough available cash. The balance was left unchanged; review the ledger before retrying.',
                    );
                }

                $reversal = $this->wallets->debit(
                    $wallet,
                    (string) $locked->amount,
                    'adjustment_debit',
                    $idempotencyKey,
                    [
                        'description' => 'Reversal of manual wallet top-up '.$locked->reference,
                        'external_reference' => $locked->reference,
                        'initiated_by' => $request->user()->id,
                    ],
                );
                $this->audit->log('wallet.manual_top_up_reversed', $locked, [], [
                    'reversal_transaction_id' => $reversal->id,
                    'amount' => (string) $locked->amount,
                    'reason' => 'Administrator reversed the manual wallet top-up.',
                ], $request->user());

                return true;
            }, 3);
        } catch (AuctionRuleException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return back()->with(
            $reversed ? 'success' : 'error',
            $reversed
                ? 'Manual top-up reversed. The amount was removed from available wallet funds; ledger history was retained.'
                : 'This manual top-up was already reversed; no second wallet adjustment was made.',
        );
    }

    /**
     * @return array{deleted: bool, reversed: bool}
     */
    private function deletePaymentRecord(PaymentTransaction $payment, User $actor): array
    {
        return DB::transaction(function () use ($payment, $actor): array {
            $locked = PaymentTransaction::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();
            if ($locked->status === 'deleted') {
                return ['deleted' => false, 'reversed' => false];
            }
            if (($locked->payload['purpose'] ?? '') === 'auction_entry_fee') {
                throw new AuctionRuleException('Direct auction payments are managed in the separate Direct payment report.');
            }

            $wasCredited = $locked->status === 'succeeded';
            $reversalId = null;
            if ($wasCredited) {
                app(BonusService::class)->reverseDeposit($locked, $actor);
                $wallet = Wallet::query()->where('user_id', $locked->user_id)->lockForUpdate()->firstOrFail();
                if (BigDecimal::of((string) $wallet->available_balance)->isLessThan(BigDecimal::of((string) $locked->amount))) {
                    throw new AuctionRuleException(
                        'This deposit was credited, but the wallet no longer contains enough available funds to reverse it. The deposit was not deleted; review the wallet ledger and handle recovery separately.',
                    );
                }

                $reversal = $this->wallets->debit(
                    $wallet,
                    (string) $locked->amount,
                    'deposit_reversal',
                    'deposit-reversal:'.$locked->reference,
                    [
                        'description' => 'Reversal of deleted deposit '.$locked->reference,
                        'payment_transaction_id' => $locked->id,
                        'external_reference' => $locked->provider_reference,
                        'initiated_by' => $actor->id,
                    ],
                );
                $reversalId = $reversal->id;
            }

            $deletedFromStatus = $locked->status;
            $locked->forceFill([
                'status' => 'deleted',
                'failure_reason' => 'Deleted by administrator; original financial history retained.',
                'payload' => array_merge($locked->payload ?? [], [
                    'deleted_at' => now()->toIso8601String(),
                    'deleted_from_status' => $deletedFromStatus,
                    'deleted_by' => $actor->id,
                    'wallet_reversal_transaction_id' => $reversalId,
                ]),
            ])->save();

            $this->audit->log('payment.deleted', $locked, [
                'status' => $deletedFromStatus,
            ], [
                'status' => 'deleted',
                'wallet_reversed' => $wasCredited,
                'wallet_reversal_transaction_id' => $reversalId,
            ], $actor);

            return ['deleted' => true, 'reversed' => $wasCredited];
        });
    }

    public function approvePayment(Request $request, PaymentTransaction $payment)
    {
        abort_unless($payment->method?->driver === 'manual', 422);
        if ($payment->status !== 'pending_review') {
            return back()->with('error', 'Only manual deposits awaiting review can be verified.');
        }

        $verification = $this->payments->driver('manual')->verify($payment, [
            'admin_approved' => true,
            'provider_reference' => $payment->provider_reference,
        ]);
        $this->payments->applyVerification($payment, $verification, $request->user());
        $this->audit->log('payment.approved', $payment, [], [], $request->user());

        return back()->with('success', 'Transfer verified. The wallet was credited only for the stored deposit amount.');
    }

    public function rejectPayment(Request $request, PaymentTransaction $payment)
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:8']]);
        if ($payment->method?->driver !== 'manual') {
            return back()->with('error', 'Only manual deposits can be rejected from this screen.');
        }

        $rejected = DB::transaction(function () use ($payment, $data, $request): bool {
            $locked = PaymentTransaction::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== 'pending_review') {
                return false;
            }

            $locked->status = 'failed';
            $locked->failure_reason = $data['reason'];
            $locked->verified_by = $request->user()->id;
            $locked->save();
            $payment->refresh();

            return true;
        });
        if (! $rejected) {
            return back()->with('error', 'Only manual deposits awaiting review can be rejected.');
        }

        $this->notifications->send($payment->user, 'deposit_failed', 'Deposit not verified', $data['reason']);
        $this->audit->log('payment.rejected', $payment, [], ['reason' => $data['reason']], $request->user());

        return back()->with('success', 'Deposit rejected. No wallet credit was posted.');
    }

    public function ledger(Request $request)
    {
        $filters = AdminListFilters::validated($request, [
            'view' => ['nullable', 'in:all,profit,wallet'],
        ]);
        $view = (string) ($filters['view'] ?? 'all');

        $entries = LedgerEntry::query()
            ->with(['account', 'transaction.user', 'transaction.auction'])
            ->when($view === 'profit', function ($query): void {
                $query->whereHas('account', fn ($account) => $account->whereIn('code', [
                    'participation_revenue',
                    'bid_fee_revenue',
                ]));
            })
            ->when($view === 'wallet', function ($query): void {
                $query->whereHas('account', fn ($account) => $account->where('code', 'customer_funds'));
            })
            ->when(AdminListFilters::term($filters), function ($query) use ($filters): void {
                $term = AdminListFilters::term($filters);
                $query->where(function ($inner) use ($term): void {
                    $inner->whereHas('account', fn ($account) => $account->where('name', 'like', $term)->orWhere('code', 'like', $term))
                        ->orWhereHas('transaction', function ($transaction) use ($term): void {
                            $transaction->where('reference', 'like', $term)
                                ->orWhere('description', 'like', $term)
                                ->orWhere('type', 'like', $term)
                                ->orWhereHas('user', function ($user) use ($term): void {
                                    $user->where('name', 'like', $term)
                                        ->orWhere('first_name', 'like', $term)
                                        ->orWhere('last_name', 'like', $term)
                                        ->orWhere('phone', 'like', $term)
                                        ->orWhere('email', 'like', $term);
                                })
                                ->orWhereHas('auction', function ($auction) use ($term): void {
                                    $auction->where('title', 'like', $term)
                                        ->orWhere('reference', 'like', $term);
                                });
                        });
                });
            })
            ->when(filled($filters['from'] ?? null), fn ($query) => $query->whereDate('created_at', '>=', $filters['from']))
            ->when(filled($filters['to'] ?? null), fn ($query) => $query->whereDate('created_at', '<=', $filters['to']))
            ->latest('id')
            ->paginate(40)
            ->withQueryString();

        $profitQuery = WalletTransaction::query()
            ->where('status', 'posted')
            ->whereIn('type', ['participation_fee', 'bid_fee'])
            ->when(filled($filters['from'] ?? null), fn ($query) => $query->whereDate('created_at', '>=', $filters['from']))
            ->when(filled($filters['to'] ?? null), fn ($query) => $query->whereDate('created_at', '<=', $filters['to']));

        return view('admin.finance.ledger', [
            'entries' => $entries,
            'filters' => AdminListFilters::bag($filters, ['q', 'from', 'to', 'view']),
            'view' => $view,
            'profitTotals' => [
                'entry_fees' => (string) BigDecimal::of((string) (clone $profitQuery)->where('type', 'participation_fee')->sum('amount'))
                    ->plus((string) PaymentTransaction::query()->directEntryFees()
                        ->when(filled($filters['from'] ?? null), fn ($query) => $query->whereDate('verified_at', '>=', $filters['from']))
                        ->when(filled($filters['to'] ?? null), fn ($query) => $query->whereDate('verified_at', '<=', $filters['to']))->sum('amount'))->toScale(2),
                'bid_payments' => (string) (clone $profitQuery)->where('type', 'bid_fee')->sum('amount'),
            ],
        ]);
    }

    public function settlements(Request $request)
    {
        $filters = AdminListFilters::validated($request, [
            'status' => ['nullable', 'string', 'max:40'],
        ]);

        $settlements = AuctionSettlement::query()->with(['auction', 'user', 'collectionRecorder'])
            ->when(AdminListFilters::term($filters), function ($query) use ($filters): void {
                $term = AdminListFilters::term($filters);
                $query->where(function ($inner) use ($term): void {
                    $inner->where('reference', 'like', $term)
                        ->orWhereHas('user', function ($user) use ($term): void {
                            $user->where('name', 'like', $term)
                                ->orWhere('first_name', 'like', $term)
                                ->orWhere('last_name', 'like', $term)
                                ->orWhere('phone', 'like', $term);
                        })
                        ->orWhereHas('auction', function ($auction) use ($term): void {
                            $auction->where('title', 'like', $term)
                                ->orWhere('reference', 'like', $term);
                        });
                });
            })
            ->when(filled($filters['status'] ?? null), fn ($query) => $query->where('status', $filters['status']))
            ->when(filled($filters['from'] ?? null), fn ($query) => $query->whereDate('created_at', '>=', $filters['from']))
            ->when(filled($filters['to'] ?? null), fn ($query) => $query->whereDate('created_at', '<=', $filters['to']))
            ->latest()
            ->paginate(20)
            ->withQueryString();

        return view('admin.finance.settlements', [
            'settlements' => $settlements,
            'filters' => AdminListFilters::bag($filters, ['q', 'from', 'to', 'status']),
            'statuses' => ['pending', 'paid', 'defaulted'],
        ]);
    }

    public function refunds()
    {
        return view('admin.finance.refunds', [
            'refunds' => Refund::query()->with(['user', 'auction'])->latest()->paginate(20),
        ]);
    }

    public function deliveries(Request $request)
    {
        $filters = AdminListFilters::validated($request, [
            'status' => ['nullable', 'in:pending,preparing,ready,shipped,delivered,collected'],
        ]);

        $deliveries = Delivery::query()->with(['auction', 'user', 'settlement'])
            ->when(AdminListFilters::term($filters), function ($query) use ($filters): void {
                $term = AdminListFilters::term($filters);
                $query->where(function ($inner) use ($term): void {
                    $inner->whereHas('user', function ($user) use ($term): void {
                        $user->where('name', 'like', $term)
                            ->orWhere('first_name', 'like', $term)
                            ->orWhere('last_name', 'like', $term)
                            ->orWhere('phone', 'like', $term);
                    })->orWhereHas('auction', function ($auction) use ($term): void {
                        $auction->where('title', 'like', $term)
                            ->orWhere('reference', 'like', $term);
                    });
                });
            })
            ->when(filled($filters['status'] ?? null), fn ($query) => $query->where('status', $filters['status']))
            ->when(filled($filters['from'] ?? null), fn ($query) => $query->whereDate('created_at', '>=', $filters['from']))
            ->when(filled($filters['to'] ?? null), fn ($query) => $query->whereDate('created_at', '<=', $filters['to']))
            ->latest()
            ->paginate(20)
            ->withQueryString();

        return view('admin.operations.deliveries', [
            'deliveries' => $deliveries,
            'filters' => AdminListFilters::bag($filters, ['q', 'from', 'to', 'status']),
            'statuses' => ['pending', 'preparing', 'ready', 'shipped', 'delivered', 'collected'],
        ]);
    }

    public function updateDelivery(Request $request, Delivery $delivery)
    {
        $status = (string) $request->input('status');
        $needsReceipt = in_array($status, ['delivered', 'collected'], true)
            && $delivery->settlement?->status === 'pending';
        $rules = [
            'status' => ['required', 'in:pending,preparing,ready,shipped,delivered,collected'],
            'method' => ['nullable', 'in:collection,delivery'],
            'admin_notes' => ['nullable', 'string', 'max:2000'],
        ];
        if ($needsReceipt) {
            $rules['collection_payment_method'] = ['required', 'in:cash,telebirr,cbe_birr,bank_transfer,other'];
            $rules['collection_payment_reference'] = ['nullable', 'string', 'max:120', 'required_unless:collection_payment_method,cash'];
        }
        $data = $request->validate($rules);

        if ($needsReceipt) {
            $this->settlements->recordCollectionPayment(
                $delivery,
                $request->user(),
                $data['collection_payment_method'],
                $data['collection_payment_reference'] ?? null,
                $data['status'],
                $data['method'] ?? null,
                $data['admin_notes'] ?? null,
            );
        } else {
            DB::transaction(function () use ($delivery, $data): void {
                $locked = Delivery::query()->whereKey($delivery->id)->lockForUpdate()->firstOrFail();
                $locked->status = $data['status'];
                $locked->method = $data['method'] ?? $locked->method;
                $locked->admin_notes = $data['admin_notes'] ?? null;
                $locked->status_changed_at = now();
                $locked->save();
            });
        }
        $delivery->refresh();
        $auctionTitle = $delivery->auction?->title ?? 'an archived auction';
        $this->notifications->send(
            $delivery->user,
            'delivery_update',
            'Collection update',
            'The status for '.$auctionTitle.' is now '.$delivery->status.'.',
            $delivery->auction ? route('auctions.show', $delivery->auction) : null,
        );
        if (! $needsReceipt) {
            $this->audit->log('delivery.updated', $delivery, [], $data, $request->user());
        }

        return back()->with('success', 'Delivery status updated.');
    }

    public function bulkDeliveries(Request $request)
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer', 'exists:deliveries,id'],
            'bulk_action' => ['required', 'in:delete'],
        ]);

        $deliveries = Delivery::query()->whereIn('id', $data['ids'])->get();
        $count = 0;

        foreach ($deliveries as $delivery) {
            $this->audit->log(
                'delivery.deleted',
                $delivery,
                $delivery->only(['id', 'auction_id', 'user_id', 'settlement_id', 'status', 'method']),
                [],
                $request->user(),
            );
            $delivery->delete();
            $count++;
        }

        if ($count === 0) {
            return back()->with('error', 'No deliveries were deleted.');
        }

        return back()->with('success', "Deleted {$count} delivery record(s).");
    }
}
