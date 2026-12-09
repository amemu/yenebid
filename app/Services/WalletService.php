<?php

namespace App\Services;

use App\Exceptions\AuctionRuleException;
use App\Exceptions\ImmutableRecordException;
use App\Models\LedgerAccount;
use App\Models\LedgerEntry;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use App\Support\Money;
use App\Support\Reference;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

class WalletService
{
    public function provision(User $user): Wallet
    {
        return Wallet::query()->firstOrCreate(
            ['user_id' => $user->id],
            [
                'currency' => config('santim.currency', 'ETB'),
                'available_balance' => '0.00',
                'reserved_balance' => '0.00',
            ],
        );
    }

    /**
     * @param  array<string, mixed>  $context
     */
    public function credit(Wallet $wallet, string $amount, string $type, string $idempotencyKey, array $context = []): WalletTransaction
    {
        return $this->post($wallet, $amount, 'credit', $type, $idempotencyKey, $context);
    }

    /**
     * @param  array<string, mixed>  $context
     */
    public function debit(Wallet $wallet, string $amount, string $type, string $idempotencyKey, array $context = []): WalletTransaction
    {
        return $this->post($wallet, $amount, 'debit', $type, $idempotencyKey, $context);
    }

    /**
     * @param  array<string, mixed>  $context
     */
    private function post(Wallet $wallet, string $amount, string $direction, string $type, string $idempotencyKey, array $context): WalletTransaction
    {
        $value = Money::parse($amount, 2);

        if ($value->isLessThanOrEqualTo(0)) {
            throw new AuctionRuleException('The amount must be greater than zero.');
        }

        try {
            return DB::transaction(function () use ($wallet, $value, $direction, $type, $idempotencyKey, $context) {
                $existing = WalletTransaction::query()->where('idempotency_key', $idempotencyKey)->first();
                if ($existing) {
                    return $existing;
                }

                $locked = Wallet::query()->whereKey($wallet->id)->lockForUpdate()->firstOrFail();
                $current = BigDecimal::of((string) $locked->available_balance)->toScale(2, RoundingMode::Unnecessary);
                $bonusCurrent = BigDecimal::of((string) $locked->bonus_balance)->toScale(2, RoundingMode::Unnecessary);
                $bonusUsed = BigDecimal::zero()->toScale(2);

                if ($direction === 'credit' && $type === 'promotional_credit') {
                    $bonusUsed = $value;
                } elseif ($direction === 'debit' && in_array($type, ['bonus_expiry', 'bonus_reversal'], true)) {
                    $bonusUsed = $value;
                } elseif ($direction === 'debit' && in_array($type, ['participation_fee', 'bid_fee'], true) && $bonusCurrent->isGreaterThan(0)) {
                    $allocation = app(BonusService::class)->consumeForSpend($locked, $value);
                    $bonusUsed = $allocation['amount'];
                    $locked->refresh();
                    $current = BigDecimal::of((string) $locked->available_balance)->toScale(2, RoundingMode::Unnecessary);
                    $bonusCurrent = BigDecimal::of((string) $locked->bonus_balance)->toScale(2, RoundingMode::Unnecessary);
                }

                $cashAmount = $value->minus($bonusUsed)->toScale(2, RoundingMode::Unnecessary);
                $next = $direction === 'credit' ? $current->plus($cashAmount) : $current->minus($cashAmount);
                $nextBonus = $direction === 'credit' ? $bonusCurrent->plus($bonusUsed) : $bonusCurrent->minus($bonusUsed);

                if ($next->isNegative()) {
                    $totalAvailable = $current->plus($bonusCurrent);
                    throw new AuctionRuleException(
                        'Your available wallet balance is not enough for this payment.',
                        422,
                        [
                            'required' => (string) $value,
                            'available' => (string) $totalAvailable,
                            'shortfall' => (string) $value->minus($totalAvailable),
                        ],
                    );
                }
                if ($nextBonus->isNegative()) {
                    throw new AuctionRuleException('Your bonus balance is not enough for this payment.');
                }

                [$debitCode, $creditCode] = $this->accountsFor($direction, $type);

                $transaction = WalletTransaction::query()->create([
                    'reference' => Reference::make('WLT'),
                    'wallet_id' => $locked->id,
                    'user_id' => $locked->user_id,
                    'type' => $type,
                    'direction' => $direction,
                    'amount' => (string) $value,
                    'bonus_amount' => (string) $bonusUsed,
                    'currency' => $locked->currency,
                    'status' => 'posted',
                    'balance_after' => (string) $next,
                    'auction_id' => $context['auction_id'] ?? null,
                    'bid_id' => $context['bid_id'] ?? null,
                    'payment_transaction_id' => $context['payment_transaction_id'] ?? null,
                    'external_reference' => $context['external_reference'] ?? null,
                    'idempotency_key' => $idempotencyKey,
                    'description' => $context['description'] ?? ucfirst(str_replace('_', ' ', $type)),
                    'initiated_by' => $context['initiated_by'] ?? $locked->user_id,
                ]);

                if ($direction === 'credit' && $type === 'promotional_credit') {
                    $this->entry($transaction, 'promotional_expense', $value, 'debit', $locked);
                    $this->entry($transaction, 'bonus_funds', $value, 'credit', $locked);
                } elseif ($direction === 'debit' && in_array($type, ['bonus_expiry', 'bonus_reversal'], true)) {
                    $this->entry($transaction, 'bonus_funds', $value, 'debit', $locked);
                    $this->entry($transaction, 'promotional_expense', $value, 'credit', $locked);
                } elseif ($direction === 'debit' && $bonusUsed->isGreaterThan(0)) {
                    if ($cashAmount->isGreaterThan(0)) {
                        $this->entry($transaction, $debitCode, $cashAmount, 'debit', $locked);
                    }
                    $this->entry($transaction, 'bonus_funds', $bonusUsed, 'debit', $locked);
                    $this->entry($transaction, $creditCode, $value, 'credit', $locked);
                } else {
                    $this->entry($transaction, $debitCode, $value, 'debit', $locked);
                    $this->entry($transaction, $creditCode, $value, 'credit', $locked);
                }

                $locked->available_balance = (string) $next;
                $locked->bonus_balance = (string) $nextBonus;
                $locked->save();

                return $transaction;
            });
        } catch (UniqueConstraintViolationException) {
            return WalletTransaction::query()->where('idempotency_key', $idempotencyKey)->firstOrFail();
        } catch (QueryException $exception) {
            if (str_contains(strtolower($exception->getMessage()), 'available_balance')) {
                throw new AuctionRuleException('Your available wallet balance is not enough for this payment.');
            }

            throw $exception;
        }
    }

    private function entry(WalletTransaction $transaction, string $accountCode, BigDecimal $amount, string $side, Wallet $wallet): void
    {
        LedgerEntry::query()->create([
            'wallet_transaction_id' => $transaction->id,
            'ledger_account_id' => LedgerAccount::byCode($accountCode)->id,
            'wallet_id' => $wallet->id,
            'debit' => $side === 'debit' ? (string) $amount : '0.00',
            'credit' => $side === 'credit' ? (string) $amount : '0.00',
            'currency' => $wallet->currency,
        ]);
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function accountsFor(string $direction, string $type): array
    {
        $map = [
            'deposit' => ['gateway_clearing', 'customer_funds'],
            'refund' => ['participation_revenue', 'customer_funds'],
            'adjustment_credit' => ['adjustments', 'customer_funds'],
            'promotional_credit' => ['promotional_expense', 'bonus_funds'],
            'participation_fee' => ['customer_funds', 'participation_revenue'],
            'bid_fee' => ['customer_funds', 'bid_fee_revenue'],
            'winning_payment' => ['customer_funds', 'settlement_holding'],
            'adjustment_debit' => ['customer_funds', 'adjustments'],
            'deposit_reversal' => ['customer_funds', 'gateway_clearing'],
            'bonus_expiry' => ['bonus_funds', 'promotional_expense'],
            'bonus_reversal' => ['bonus_funds', 'promotional_expense'],
            'withdrawal' => ['customer_funds', 'gateway_clearing'],
        ];

        if (! isset($map[$type])) {
            throw new ImmutableRecordException('Unknown wallet transaction type.');
        }

        if ($direction === 'credit' && ! in_array($type, ['deposit', 'refund', 'adjustment_credit', 'promotional_credit'], true)) {
            throw new ImmutableRecordException('This transaction type cannot be credited.');
        }

        if ($direction === 'debit' && ! in_array($type, ['participation_fee', 'bid_fee', 'winning_payment', 'adjustment_debit', 'withdrawal', 'deposit_reversal', 'bonus_expiry', 'bonus_reversal'], true)) {
            throw new ImmutableRecordException('This transaction type cannot be debited.');
        }

        return $map[$type];
    }

    public function available(User $user): string
    {
        $wallet = $user->wallet ?? $this->provision($user);

        return Money::format($wallet->fresh()->available_balance);
    }

    /**
     * @return array{balanced: bool, bonus_balanced: bool, ledger_balance: string, cached_balance: string, ledger_bonus_balance: string, cached_bonus_balance: string}
     */
    public function reconcile(Wallet $wallet): array
    {
        $credits = BigDecimal::of((string) $wallet->transactions()->where('direction', 'credit')->where('status', 'posted')->sum(DB::raw('amount - bonus_amount')));
        $debits = BigDecimal::of((string) $wallet->transactions()->where('direction', 'debit')->where('status', 'posted')->sum(DB::raw('amount - bonus_amount')));
        $ledger = $credits->minus($debits)->toScale(2, RoundingMode::HalfUp);
        $cached = BigDecimal::of((string) $wallet->available_balance)->toScale(2, RoundingMode::HalfUp);
        $bonusCredits = BigDecimal::of((string) $wallet->transactions()->where('direction', 'credit')->where('status', 'posted')->sum('bonus_amount'));
        $bonusDebits = BigDecimal::of((string) $wallet->transactions()->where('direction', 'debit')->where('status', 'posted')->sum('bonus_amount'));
        $ledgerBonus = $bonusCredits->minus($bonusDebits)->toScale(2, RoundingMode::HalfUp);
        $cachedBonus = BigDecimal::of((string) $wallet->bonus_balance)->toScale(2, RoundingMode::HalfUp);
        $cashBalanced = $ledger->isEqualTo($cached);
        $bonusBalanced = $ledgerBonus->isEqualTo($cachedBonus);

        return [
            'balanced' => $cashBalanced && $bonusBalanced,
            'bonus_balanced' => $bonusBalanced,
            'ledger_balance' => (string) $ledger,
            'cached_balance' => (string) $cached,
            'ledger_bonus_balance' => (string) $ledgerBonus,
            'cached_bonus_balance' => (string) $cachedBonus,
        ];
    }
}
