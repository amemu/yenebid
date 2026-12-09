<?php

namespace App\Console\Commands;

use App\Models\BonusTransaction;
use App\Models\PaymentTransaction;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use App\Services\AuditLogger;
use App\Services\WalletService;
use Brick\Math\BigDecimal;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class RepairDepositBonusCredits extends Command
{
    protected $signature = 'bonuses:repair-deposit-credits {--user= : Restrict the check to a participant ID} {--apply : Credit eligible missing bonuses; otherwise preview only}';

    protected $description = 'Preview or repair untouched deposit bonuses linked to cash deposits by the old transaction-key collision';

    public function handle(WalletService $wallets, AuditLogger $audit): int
    {
        $userId = $this->option('user');
        if ($userId !== null && (! ctype_digit((string) $userId) || (int) $userId < 1)) {
            $this->error('The user option must be a positive participant ID.');

            return self::FAILURE;
        }

        $apply = (bool) $this->option('apply');
        $this->info($apply ? 'Applying eligible missing bonus credits. Cash balances will not change.' : 'Preview only: no balances or records will be changed.');
        $count = 0;
        BonusTransaction::query()
            ->where('type', 'deposit')
            ->where('source_type', 'deposit')
            ->when($userId !== null, fn ($query) => $query->where('user_id', (int) $userId))
            ->whereHas('walletTransaction', fn ($query) => $query->where('type', 'deposit'))
            ->chunkById(100, function ($bonuses) use ($apply, $wallets, $audit, &$count): void {
                foreach ($bonuses as $candidate) {
                    $message = DB::transaction(function () use ($candidate, $apply, $wallets, $audit): string {
                        $payment = PaymentTransaction::query()->where('reference', $candidate->source_id)->lockForUpdate()->first();
                        $user = User::query()->whereKey($candidate->user_id)->lockForUpdate()->first();
                        $wallet = Wallet::query()->whereKey($candidate->wallet_id)->lockForUpdate()->first();
                        $bonus = BonusTransaction::query()->whereKey($candidate->id)->lockForUpdate()->firstOrFail();
                        $cash = WalletTransaction::query()->find($bonus->wallet_transaction_id);
                        $key = 'deposit:'.$bonus->source_id;

                        if (! $payment || ! $user || ! $wallet || ! $cash
                            || $payment->status !== 'succeeded'
                            || $payment->user_id !== $bonus->user_id || $wallet->user_id !== $bonus->user_id
                            || $cash->user_id !== $bonus->user_id || $cash->wallet_id !== $wallet->id
                            || $cash->payment_transaction_id !== $payment->id
                            || $cash->type !== 'deposit' || $cash->direction !== 'credit' || $cash->status !== 'posted'
                            || $cash->idempotency_key !== $key || $bonus->idempotency_key !== $key
                            || ! BigDecimal::of($cash->amount)->isEqualTo($payment->amount)
                            || ! BigDecimal::of($cash->bonus_amount)->isZero()
                            || $cash->currency !== $wallet->currency || $payment->currency !== $wallet->currency) {
                            return 'SKIPPED: source records do not match the known collision; manual review required.';
                        }

                        if ($bonus->status !== 'credited'
                            || ($bonus->expires_at && $bonus->expires_at->lte(now('UTC')))
                            || ! BigDecimal::of($bonus->amount)->isGreaterThan(0)
                            || ! BigDecimal::of($bonus->amount_remaining)->isEqualTo($bonus->amount)
                            || ! BigDecimal::of($bonus->amount_used)->isZero()
                            || ! BigDecimal::of($bonus->amount_expired)->isZero()
                            || ! BigDecimal::of($bonus->amount_reversed)->isZero()) {
                            return 'SKIPPED: bonus is used, expired, reversed, or changed; manual review required.';
                        }
                        if (! $wallets->reconcile($wallet)['balanced']) {
                            return 'SKIPPED: wallet already differs from its posted transactions; manual review required.';
                        }

                        $repairKey = 'bonus-credit:'.$key;
                        $existing = WalletTransaction::query()->where('idempotency_key', $repairKey)->first();
                        if ($existing && ($existing->wallet_id !== $wallet->id || $existing->user_id !== $bonus->user_id
                            || $existing->type !== 'promotional_credit' || $existing->direction !== 'credit'
                            || $existing->status !== 'posted' || $existing->currency !== $wallet->currency
                            || ! BigDecimal::of($existing->amount)->isEqualTo($bonus->amount)
                            || ! BigDecimal::of($existing->bonus_amount)->isEqualTo($bonus->amount))) {
                            return 'SKIPPED: conflicting repair transaction; manual review required.';
                        }

                        if (! $apply) {
                            return $existing ? 'Would link the existing bonus credit; no additional money.' : 'Would add '.$bonus->amount.' '.$wallet->currency.' to bonus funds only.';
                        }

                        $credit = $wallets->credit($wallet, (string) $bonus->amount, 'promotional_credit', $repairKey, [
                            'description' => 'Repair missing deposit bonus for '.$payment->reference,
                            'initiated_by' => $user->id,
                        ]);
                        $oldTransactionId = $bonus->wallet_transaction_id;
                        $bonus->wallet_transaction_id = $credit->id;
                        $bonus->save();
                        $audit->log('bonus.deposit_credit_repaired', $bonus, ['wallet_transaction_id' => $oldTransactionId], [
                            'wallet_transaction_id' => $credit->id,
                            'amount' => (string) $bonus->amount,
                            'cash_changed' => false,
                        ]);

                        return $existing ? 'Linked existing bonus credit; no additional money.' : 'Credited '.$bonus->amount.' '.$wallet->currency.' to bonus funds only.';
                    }, 3);
                    $count++;
                    $this->line('Bonus #'.$candidate->id.' / participant #'.$candidate->user_id.': '.$message);
                }
            });
        $this->info($count.' candidate(s) checked. Skipped records are never changed automatically.');

        return self::SUCCESS;
    }
}
