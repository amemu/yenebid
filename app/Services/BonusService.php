<?php

namespace App\Services;

use App\Models\AccountActivity;
use App\Models\Bid;
use App\Models\BonusExpiryRun;
use App\Models\BonusProgram;
use App\Models\BonusTransaction;
use App\Models\PaymentTransaction;
use App\Models\SystemSetting;
use App\Models\User;
use App\Models\Wallet;
use App\Support\DepositBonusTiers;
use App\Support\Money;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class BonusService
{
    public function __construct(
        private readonly WalletService $wallets,
        private readonly NotificationService $notifications,
        private readonly AuditLogger $audit,
    ) {}

    public function awardWelcome(User $user): ?BonusTransaction
    {
        $program = $this->currentProgram('welcome');
        if (! $program || ! $user->phone_verified_at) {
            return null;
        }

        $registration = AccountActivity::query()
            ->where('user_id', $user->id)
            ->where('action', 'registered')
            ->latest('created_at')
            ->first();
        $fingerprint = $registration?->ip_address && $registration?->user_agent
            ? hash_hmac('sha256', $registration->ip_address.'|'.$registration->user_agent, (string) config('app.key'))
            : null;
        $phoneHash = hash_hmac(
            'sha256',
            preg_replace('/\D+/', '', (string) $user->phone) ?: (string) $user->phone,
            (string) config('app.key'),
        );
        $resetKey = $user->bonus_reset_at?->format('YmdHis.u');
        $sourceId = $resetKey === null ? (string) $user->id : $user->id.':'.$resetKey;
        $idempotencyKey = $resetKey === null
            ? 'welcome:user:'.$user->id
            : 'welcome:user:'.$user->id.':reset:'.$resetKey;

        return $this->issue(
            $user,
            $program,
            (string) $program->amount,
            'registration',
            $sourceId,
            $idempotencyKey,
            ['reset_at' => $user->bonus_reset_at?->toIso8601String()],
            $phoneHash,
            $fingerprint,
        );
    }

    public function awardDeposit(PaymentTransaction $payment): ?BonusTransaction
    {
        return DB::transaction(function () use ($payment): ?BonusTransaction {
            $payment = PaymentTransaction::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();
            $program = $this->currentProgram('deposit');
            if (! $program || $payment->status !== 'succeeded') {
                return null;
            }

            $amount = $this->depositBonusAmount($program, (string) $payment->amount);
            if ($amount === null) {
                return null;
            }

            if ($program->deposit_first_only) {
                $earlierSuccessful = PaymentTransaction::query()
                    ->where('user_id', $payment->user_id)
                    ->where('status', 'succeeded')
                    ->where('id', '!=', $payment->id)
                    ->exists();
                if ($earlierSuccessful) {
                    return null;
                }
            }

            return $this->issue(
                $payment->user,
                $program,
                (string) $amount,
                'deposit',
                $payment->reference,
                'deposit:'.$payment->reference,
                ['payment_reference' => $payment->reference, 'deposit_amount' => (string) $payment->amount],
            );
        }, 3);
    }

    public function awardForBid(Bid $bid): ?BonusTransaction
    {
        $program = $this->currentProgram('loyalty');
        if (! $program || $program->loyalty_required_bids < 1 || $bid->status !== 'accepted') {
            return null;
        }

        $bidResetAt = $this->bidResetBoundary($bid->user);
        $validBids = Bid::query()
            ->where('user_id', $bid->user_id)
            ->where('status', 'accepted')
            ->when($bidResetAt, fn ($query, $resetAt) => $query->where('submitted_at', '>', $resetAt))
            ->when($program->campaign_start_at, fn ($query, $startedAt) => $query->where('submitted_at', '>=', $startedAt));

        if ($program->loyalty_exclude_bonus_funded_bids) {
            $validBids->whereDoesntHave('walletTransactions', fn ($query) => $query->where('bonus_amount', '>', 0));
        }

        $count = $validBids->count();
        $requiredBids = (int) $program->loyalty_required_bids;
        $cycle = intdiv($count, $requiredBids);
        if ($cycle < 1
            || ($program->loyalty_repeats && $count % $requiredBids !== 0)
            || (! $program->loyalty_repeats && $count !== $requiredBids)) {
            return null;
        }

        $qualifyingBidIds = (clone $validBids)
            ->orderByDesc('submitted_at')
            ->orderByDesc('id')
            ->limit((int) $program->loyalty_required_bids)
            ->pluck('id')
            ->all();

        $awards = BonusTransaction::query()
            ->where('user_id', $bid->user_id)
            ->where('type', 'loyalty')
            ->when($bid->user?->bonus_reset_at, fn ($query, $resetAt) => $query->where('credited_at', '>=', $resetAt))
            ->count();
        if ($program->loyalty_max_awards_per_user !== null && $awards >= $program->loyalty_max_awards_per_user) {
            return null;
        }

        $sourceId = 'bid-cycle-'.$cycle;
        return $this->issue(
            $bid->user,
            $program,
            (string) $program->amount,
            'bid',
            (string) $bid->id,
            'loyalty:user:'.$bid->user_id
                .':reset:'.($bid->user?->bonus_reset_at?->format('YmdHis.u') ?? 'initial')
                .':cycle:'.$cycle,
            [
                'bid_reference' => $bid->reference,
                'valid_bid_count' => $count,
                'cycle' => $sourceId,
                'qualifying_bid_ids' => $qualifyingBidIds,
            ],
        );
    }

    public function reverseLoyaltyForBid(Bid $bid, User $actor, string $reason): void
    {
        BonusTransaction::query()
            ->where('type', 'loyalty')
            ->whereIn('status', ['credited', 'used'])
            ->whereJsonContains('metadata->qualifying_bid_ids', (int) $bid->id)
            ->orderBy('id')
            ->get()
            ->each(fn (BonusTransaction $bonus) => $this->cancel($bonus, $reason, $actor));
    }

    public function reverseDeposit(PaymentTransaction $payment, User $actor): void
    {
        BonusTransaction::query()
            ->where('type', 'deposit')
            ->where('source_type', 'deposit')
            ->where('source_id', $payment->reference)
            ->whereIn('status', ['credited', 'used'])
            ->orderBy('id')
            ->get()
            ->each(fn (BonusTransaction $bonus) => $this->cancel($bonus, 'Source deposit reversed: '.$payment->reference, $actor));
    }

    /**
     * Consume the earliest-expiring bonus records first. The caller holds a
     * transaction and wallet row lock, so cash and bonus cannot be double-spent.
     *
     * @return array{amount: BigDecimal, allocations: list<array{id: int, amount: BigDecimal}>}
     */
    public function consumeForSpend(Wallet $wallet, BigDecimal $requested): array
    {
        $this->expireDueForWallet($wallet);

        $left = $requested;
        $consumed = BigDecimal::zero()->toScale(2);
        $allocations = [];
        $records = BonusTransaction::query()
            ->where('wallet_id', $wallet->id)
            ->where('status', 'credited')
            ->where('amount_remaining', '>', 0)
            ->where(fn ($query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', now('UTC')))
            ->orderByRaw('case when expires_at is null then 1 else 0 end')
            ->orderBy('expires_at')
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        foreach ($records as $record) {
            if ($left->isLessThanOrEqualTo(0)) {
                break;
            }
            $remaining = BigDecimal::of((string) $record->amount_remaining);
            $used = BigDecimal::min($remaining, $left)->toScale(2, RoundingMode::Unnecessary);
            if ($used->isLessThanOrEqualTo(0)) {
                continue;
            }

            $record->amount_remaining = (string) $remaining->minus($used);
            $record->amount_used = (string) BigDecimal::of((string) $record->amount_used)->plus($used);
            $record->status = BigDecimal::of((string) $record->amount_remaining)->isEqualTo(0) ? 'used' : 'credited';
            $record->used_at = $record->status === 'used' ? now('UTC') : $record->used_at;
            $record->save();

            $allocations[] = ['id' => $record->id, 'amount' => $used];
            $consumed = $consumed->plus($used);
            $left = $left->minus($used);
        }

        return ['amount' => $consumed, 'allocations' => $allocations];
    }

    public function expireDueForWallet(Wallet $wallet): int
    {
        $expiredCount = 0;
        $records = BonusTransaction::query()
            ->where('wallet_id', $wallet->id)
            ->where('status', 'credited')
            ->where('amount_remaining', '>', 0)
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', now('UTC'))
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        foreach ($records as $record) {
            $remaining = BigDecimal::of((string) $record->amount_remaining);
            if ($remaining->isLessThanOrEqualTo(0)) {
                continue;
            }

            $transaction = $this->wallets->debit(
                $wallet,
                (string) $remaining,
                'bonus_expiry',
                'bonus-expiry:'.$record->id,
                [
                    'description' => $record->program->localized('title').' expired',
                    'initiated_by' => $record->user_id,
                ],
            );
            $record->forceFill([
                'amount_remaining' => '0.00',
                'amount_expired' => (string) $remaining,
                'status' => 'expired',
                'expiry_wallet_transaction_id' => $transaction->id,
            ])->save();
            $expiredCount++;
            $this->notifications->send(
                $record->user,
                'bonus_expired',
                'Bonus expired',
                money($remaining).' of your '.$record->program->localized('title').' bonus expired unused.',
                route('wallet.index'),
            );
        }

        return $expiredCount;
    }

    public function runScheduledMaintenance(): BonusExpiryRun
    {
        $run = BonusExpiryRun::query()->create(['started_at' => now('UTC'), 'status' => 'running']);
        $count = 0;
        $sum = BigDecimal::zero()->toScale(2);

        try {
            BonusTransaction::query()
                ->where('status', 'credited')
                ->where('amount_remaining', '>', 0)
                ->whereNotNull('expires_at')
                ->where('expires_at', '<=', now('UTC'))
                ->orderBy('id')
                ->chunkById(100, function ($records) use (&$count, &$sum): void {
                    foreach ($records as $record) {
                        DB::transaction(function () use ($record, &$count, &$sum): void {
                            $wallet = Wallet::query()->whereKey($record->wallet_id)->lockForUpdate()->firstOrFail();
                            $due = BonusTransaction::query()
                                ->where('wallet_id', $wallet->id)
                                ->where('status', 'credited')
                                ->where('amount_remaining', '>', 0)
                                ->whereNotNull('expires_at')
                                ->where('expires_at', '<=', now('UTC'))
                                ->lockForUpdate()
                                ->get(['amount_remaining']);
                            if ($due->isEmpty()) {
                                return;
                            }
                            $expiredCount = $this->expireDueForWallet($wallet);
                            $count += $expiredCount;
                            foreach ($due as $expiredRecord) {
                                $sum = $sum->plus((string) $expiredRecord->amount_remaining);
                            }
                        }, 3);
                    }
                });

            $this->sendExpiryReminders();
            $run->forceFill([
                'finished_at' => now('UTC'),
                'expired_count' => $count,
                'expired_amount' => (string) $sum,
                'status' => 'completed',
            ])->save();
        } catch (\Throwable $exception) {
            $run->forceFill([
                'finished_at' => now('UTC'),
                'expired_count' => $count,
                'expired_amount' => (string) $sum,
                'status' => 'failed',
                'message' => mb_substr($exception->getMessage(), 0, 1000),
            ])->save();
            Log::error('Bonus expiry run failed.', ['run_id' => $run->id, 'exception' => $exception::class]);
            throw $exception;
        }

        return $run->fresh();
    }

    private function sendExpiryReminders(): void
    {
        $records = BonusTransaction::query()
            ->where('status', 'credited')
            ->where('amount_remaining', '>', 0)
            ->whereNotNull('expires_at')
            ->where('expires_at', '>', now('UTC'))
            ->where('expires_at', '<=', now('UTC')->addDays(3))
            ->orderBy('id')
            ->limit(1000)
            ->get();

        foreach ($records as $record) {
            DB::transaction(function () use ($record): void {
                $locked = BonusTransaction::query()->whereKey($record->id)->lockForUpdate()->first();
                if (! $locked || $locked->status !== 'credited' || BigDecimal::of((string) $locked->amount_remaining)->isLessThanOrEqualTo(0)) {
                    return;
                }

                $daysLeft = now('UTC')->diffInHours($locked->expires_at, false) <= 24 ? 1 : 3;
                $column = $daysLeft === 1 ? 'reminder_1d_sent_at' : 'reminder_3d_sent_at';
                if ($locked->{$column} !== null) {
                    return;
                }

                $locked->{$column} = now();
                $locked->save();
                $date = $locked->expires_at->timezone(config('app.timezone'))->format('d M');
                $this->notifications->send(
                    $locked->user,
                    'bonus_expiry_reminder',
                    'Your bonus expires soon',
                    'Your '.money($locked->amount_remaining).' '.$locked->program->localized('title').' expires on '.$date.'. Use it on your next bid.',
                    route('wallet.index'),
                );
            });
        }
    }

    public function extendExpiry(BonusTransaction $bonus, \DateTimeInterface $expiresAt, string $reason, User $actor): void
    {
        DB::transaction(function () use ($bonus, $expiresAt, $reason, $actor): void {
            $locked = BonusTransaction::query()->whereKey($bonus->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== 'credited' || BigDecimal::of((string) $locked->amount_remaining)->isLessThanOrEqualTo(0)) {
                throw new \DomainException('Only an active bonus with remaining funds can be extended.');
            }
            $before = ['expires_at' => $locked->expires_at?->toIso8601String()];
            $locked->expires_at = $expiresAt;
            $locked->admin_note = trim(($locked->admin_note ? $locked->admin_note."\n" : '').'Extended by admin: '.$reason);
            $locked->save();
            $this->audit->log('bonus.expiry_extended', $locked, $before, [
                'expires_at' => $locked->expires_at->toIso8601String(),
                'reason' => $reason,
            ], $actor);
        });
    }

    public function cancel(BonusTransaction $bonus, string $reason, User $actor): void
    {
        DB::transaction(function () use ($bonus, $reason, $actor): void {
            $walletId = BonusTransaction::query()->whereKey($bonus->id)->value('wallet_id');
            $wallet = Wallet::query()->whereKey($walletId)->lockForUpdate()->firstOrFail();
            $locked = BonusTransaction::query()->whereKey($bonus->id)->lockForUpdate()->firstOrFail();
            if (! in_array($locked->status, ['credited', 'used'], true)) {
                throw new \DomainException('Only an active or fully used bonus can be cancelled.');
            }

            $remaining = BigDecimal::of((string) $locked->amount_remaining);
            $expiryTransaction = null;
            if ($remaining->isGreaterThan(0)) {
                $expiryTransaction = $this->wallets->debit(
                    $wallet,
                    (string) $remaining,
                    'bonus_reversal',
                    'bonus-reversal:'.$locked->id,
                    [
                        'description' => 'Bonus cancelled by administrator',
                        'initiated_by' => $actor->id,
                    ],
                );
            }

            $locked->forceFill([
                'amount_remaining' => '0.00',
                'amount_reversed' => (string) $remaining,
                'status' => 'reversed',
                'expiry_wallet_transaction_id' => $expiryTransaction?->id,
                'admin_note' => trim(($locked->admin_note ? $locked->admin_note."\n" : '').'Cancelled by admin: '.$reason),
            ])->save();
            $this->audit->log('bonus.cancelled', $locked, [], [
                'amount_removed' => (string) $remaining,
                'amount_already_used' => (string) $locked->amount_used,
                'reason' => $reason,
            ], $actor);
        });
    }

    /**
     * Cancel several bonus records atomically and retain each financial record.
     *
     * @param  list<int>  $bonusIds
     */
    public function cancelMany(array $bonusIds, string $reason, User $actor): int
    {
        $bonusIds = array_values(array_unique(array_map('intval', $bonusIds)));
        if ($bonusIds === []) {
            throw new \DomainException('Select at least one bonus record.');
        }

        return DB::transaction(function () use ($bonusIds, $reason, $actor): int {
            $bonuses = BonusTransaction::query()
                ->whereIn('id', $bonusIds)
                ->orderBy('wallet_id')
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            if ($bonuses->count() !== count($bonusIds)) {
                throw new \DomainException('One or more selected bonus records are no longer available. Refresh the report and try again.');
            }

            foreach ($bonuses as $bonus) {
                $this->cancel($bonus, $reason, $actor);
            }

            return $bonuses->count();
        }, 3);
    }

    public function resetUser(User $user, User $actor, string $reason): int
    {
        return DB::transaction(function () use ($user, $actor, $reason): int {
            $lockedUser = User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();
            $bonuses = BonusTransaction::query()
                ->where('user_id', $lockedUser->id)
                ->whereIn('status', ['credited', 'used'])
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            foreach ($bonuses as $bonus) {
                $this->cancel($bonus, 'Participant bonus reset: '.$reason, $actor);
            }

            // Keep the hashes in bonus_identity_claims; clear the per-award unique
            // columns so a reset can issue a new welcome award for this same user.
            BonusTransaction::query()
                ->where('user_id', $lockedUser->id)
                ->where('type', 'welcome')
                ->update(['phone_hash' => null, 'fingerprint_hash' => null]);

            $before = ['bonus_reset_at' => $lockedUser->bonus_reset_at?->toIso8601String()];
            $lockedUser->forceFill(['bonus_reset_at' => now('UTC')])->save();
            $this->audit->log('bonus.user_reset', $lockedUser, $before, [
                'bonus_records_reversed' => $bonuses->count(),
                'reason' => $reason,
                'bonus_balance_after' => (string) $lockedUser->wallet()->value('bonus_balance'),
            ], $actor);

            return $bonuses->count();
        }, 3);
    }

    public function loyaltyProgress(User $user, BonusProgram $program): array
    {
        $bidResetAt = $this->bidResetBoundary($user);
        $query = Bid::query()
            ->where('user_id', $user->id)
            ->where('status', 'accepted')
            ->when($bidResetAt, fn ($bids, $resetAt) => $bids->where('submitted_at', '>', $resetAt))
            ->when($program->campaign_start_at, fn ($bids, $startedAt) => $bids->where('submitted_at', '>=', $startedAt));
        if ($program->loyalty_exclude_bonus_funded_bids) {
            $query->whereDoesntHave('walletTransactions', fn ($walletTransactions) => $walletTransactions->where('bonus_amount', '>', 0));
        }
        $count = $query->count();
        $needed = max(1, (int) $program->loyalty_required_bids);

        return [
            'count' => $count,
            'needed' => $needed,
            'progress' => $program->loyalty_repeats ? $count % $needed : min($count, $needed),
            'complete' => $count >= $needed && ! $program->loyalty_repeats,
        ];
    }

    public function userHistory(User $user)
    {
        return BonusTransaction::query()
            ->where('user_id', $user->id)
            ->where('status', 'credited')
            ->where('amount_remaining', '>', 0)
            ->where(fn ($query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', now('UTC')))
            ->with('program')
            ->latest('credited_at')
            ->limit(20)
            ->get();
    }

    private function currentProgram(string $type): ?BonusProgram
    {
        $program = BonusProgram::query()->where('type', $type)->first();

        return $program && $program->activeNow() ? $program : null;
    }

    private function depositBonusAmount(BonusProgram $program, string $depositAmount): ?BigDecimal
    {
        $deposit = BigDecimal::of($depositAmount);
        $tiers = $program->deposit_tiers;

        if (is_array($tiers) && $tiers !== []) {
            $tier = DepositBonusTiers::forAmount($tiers, $depositAmount);
            if ($tier === null) {
                return null;
            }

            $amount = $deposit
                ->multipliedBy((string) $tier['percentage'])
                ->dividedBy('100', 2, RoundingMode::HalfUp);
        } else {
            if ($deposit->isLessThan((string) $program->deposit_minimum)) {
                return null;
            }

            if ($program->deposit_percentage === null) {
                return BigDecimal::of((string) $program->amount);
            }

            $amount = $deposit
                ->multipliedBy((string) $program->deposit_percentage)
                ->dividedBy('100', 2, RoundingMode::HalfUp);
        }

        if ($program->deposit_cap !== null) {
            $amount = BigDecimal::min($amount, BigDecimal::of((string) $program->deposit_cap));
        }

        return $amount;
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    private function issue(
        User $user,
        BonusProgram $program,
        string $amount,
        string $sourceType,
        ?string $sourceId,
        string $idempotencyKey,
        array $metadata = [],
        ?string $phoneHash = null,
        ?string $fingerprintHash = null,
    ): ?BonusTransaction {
        try {
            return DB::transaction(function () use ($user, $program, $sourceType, $sourceId, $idempotencyKey, $metadata, $phoneHash, $fingerprintHash): ?BonusTransaction {
                $user = User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();
                if (! $user->phone_verified_at) {
                    return null;
                }
                if ($program->type === 'welcome') {
                    $phoneHash = hash_hmac(
                        'sha256',
                        preg_replace('/\D+/', '', (string) $user->phone) ?: (string) $user->phone,
                        (string) config('app.key'),
                    );
                }

                $existing = BonusTransaction::query()->where('idempotency_key', $idempotencyKey)->first();
                if ($existing) {
                    return $existing;
                }

                $wallet = $this->wallets->provision($user);
                $wallet = Wallet::query()->whereKey($wallet->id)->lockForUpdate()->firstOrFail();
                $program = BonusProgram::query()->whereKey($program->id)->lockForUpdate()->firstOrFail();
                if (! $program->activeNow()) {
                    return null;
                }

                if ($program->type === 'deposit') {
                    $payment = PaymentTransaction::query()
                        ->where('reference', $sourceId)
                        ->where('user_id', $user->id)
                        ->where('status', 'succeeded')
                        ->first();
                    if (! $payment) {
                        return null;
                    }
                    $programAmount = $this->depositBonusAmount($program, (string) $payment->amount);
                    if ($programAmount === null) {
                        return null;
                    }

                    $awards = BonusTransaction::query()
                        ->where('user_id', $user->id)
                        ->where('type', 'deposit')
                        ->when($user->bonus_reset_at, fn ($query, $resetAt) => $query->where('credited_at', '>=', $resetAt))
                        ->count();
                    if ($program->deposit_max_awards_per_user !== null && $awards >= $program->deposit_max_awards_per_user) {
                        return null;
                    }
                    if ($program->deposit_first_only && PaymentTransaction::query()
                        ->where('user_id', $user->id)
                        ->where('status', 'succeeded')
                        ->where('id', '!=', $payment->id)
                        ->exists()) {
                        return null;
                    }

                    $value = Money::parse((string) $programAmount, 2);
                } else {
                    $value = Money::parse((string) $program->amount, 2);
                }

                if ($program->type === 'loyalty' && $program->loyalty_max_awards_per_user !== null) {
                    $awards = BonusTransaction::query()
                        ->where('user_id', $user->id)
                        ->where('type', 'loyalty')
                        ->when($user->bonus_reset_at, fn ($query, $resetAt) => $query->where('credited_at', '>=', $resetAt))
                        ->count();
                    if ($awards >= $program->loyalty_max_awards_per_user) {
                        return null;
                    }
                }
                if ($value->isLessThanOrEqualTo(0)) {
                    return null;
                }

                $cappedValue = $this->applyUserCaps($user, $value, $user->bonus_reset_at);
                if ($cappedValue->isLessThanOrEqualTo(0)) {
                    return null;
                }
                if ($program->type === 'welcome'
                    && ! $this->claimWelcomeIdentity($user, $phoneHash, $fingerprintHash)) {
                    $this->audit->log('bonus.welcome_blocked', $user, [], [
                        'reason' => 'phone_or_device_fingerprint_claimed_by_another_user',
                    ]);

                    return null;
                }

                $creditedAt = now('UTC');
                $expiresAt = $program->expiry_days === null ? null : $creditedAt->copy()->addDays($program->expiry_days);
                $walletTransaction = $this->wallets->credit(
                    $wallet,
                    (string) $cappedValue,
                    'promotional_credit',
                    $program->type === 'deposit' ? 'bonus-credit:'.$idempotencyKey : $idempotencyKey,
                    [
                        'description' => $program->localized('title').' bonus',
                        'initiated_by' => $user->id,
                    ],
                );

                // An idempotent ledger lookup must never turn an unrelated
                // transaction into a bonus award without a promotional credit.
                if ((int) $walletTransaction->wallet_id !== (int) $wallet->id
                    || (int) $walletTransaction->user_id !== (int) $user->id
                    || $walletTransaction->type !== 'promotional_credit'
                    || $walletTransaction->direction !== 'credit'
                    || $walletTransaction->status !== 'posted'
                    || ! BigDecimal::of((string) $walletTransaction->amount)->isEqualTo($cappedValue)
                    || ! BigDecimal::of((string) $walletTransaction->bonus_amount)->isEqualTo($cappedValue)) {
                    throw new \LogicException('Bonus credit conflicts with an existing wallet ledger entry. No bonus award was recorded.');
                }

                $bonus = BonusTransaction::query()->create([
                    'user_id' => $user->id,
                    'bonus_program_id' => $program->id,
                    'wallet_id' => $wallet->id,
                    'wallet_transaction_id' => $walletTransaction->id,
                    'type' => $program->type,
                    'amount' => (string) $cappedValue,
                    'amount_remaining' => (string) $cappedValue,
                    'amount_used' => '0.00',
                    'source_type' => $sourceType,
                    'source_id' => $sourceId,
                    'status' => 'credited',
                    'idempotency_key' => $idempotencyKey,
                    'phone_hash' => $phoneHash,
                    'fingerprint_hash' => $fingerprintHash,
                    'metadata' => $metadata,
                    'credited_at' => $creditedAt,
                    'expires_at' => $expiresAt,
                ]);

                $expiryCopy = $expiresAt ? ' It expires on '.$expiresAt->timezone(config('app.timezone'))->format('d M Y').'.' : ' It does not expire.';
                $this->notifications->send(
                    $user,
                    'bonus_credited',
                    $program->localized('title').' credited',
                    money($cappedValue).' has been added to your bonus balance for bidding.'.$expiryCopy,
                    route('wallet.index'),
                );
                $this->flashBonusReceived($user, $bonus);

                return $bonus;
            }, 3);
        } catch (QueryException $exception) {
            if (str_contains(strtolower($exception->getMessage()), 'phone_hash')
                || str_contains(strtolower($exception->getMessage()), 'fingerprint_hash')
                || str_contains(strtolower($exception->getMessage()), 'idempotency_key')) {
                return BonusTransaction::query()->where('idempotency_key', $idempotencyKey)->first();
            }
            throw $exception;
        }
    }

    private function applyUserCaps(User $user, BigDecimal $requested, ?\DateTimeInterface $resetAt = null): BigDecimal
    {
        $amount = $requested;
        $dailyCap = BigDecimal::of((string) SystemSetting::get('bonus_daily_cap', '0'));
        $lifetimeCap = BigDecimal::of((string) SystemSetting::get('bonus_lifetime_cap', '0'));

        if ($dailyCap->isGreaterThan(0)) {
            $dailyTotal = BonusTransaction::query()
                ->where('user_id', $user->id)
                ->where('credited_at', '>=', now('UTC')->startOfDay())
                ->whereNotIn('status', ['reversed'])
                ->sum('amount');
            $remaining = BigDecimal::max($dailyCap->minus((string) $dailyTotal), BigDecimal::zero());
            $amount = BigDecimal::min($amount, $remaining);
        }

        if ($lifetimeCap->isGreaterThan(0)) {
            $total = BonusTransaction::query()
                ->where('user_id', $user->id)
                ->whereNotIn('status', ['reversed'])
                ->when($resetAt, fn ($query, $at) => $query->where('credited_at', '>=', $at))
                ->sum('amount');
            $remaining = BigDecimal::max($lifetimeCap->minus((string) $total), BigDecimal::zero());
            $amount = BigDecimal::min($amount, $remaining);
        }

        return $amount->toScale(2, RoundingMode::HalfUp);
    }

    private function claimWelcomeIdentity(User $user, ?string $phoneHash, ?string $fingerprintHash): bool
    {
        foreach (['phone' => $phoneHash, 'fingerprint' => $fingerprintHash] as $type => $hash) {
            if (! $hash) {
                continue;
            }
            DB::table('bonus_identity_claims')->insertOrIgnore([
                'claim_type' => $type,
                'identity_hash' => $hash,
                'user_id' => $user->id,
                'claimed_at' => now('UTC'),
                'created_at' => now('UTC'),
                'updated_at' => now('UTC'),
            ]);
            $claim = DB::table('bonus_identity_claims')
                ->where('claim_type', $type)
                ->where('identity_hash', $hash)
                ->lockForUpdate()
                ->first();
            if ($claim && (int) $claim->user_id !== (int) $user->id) {
                $previousOwner = User::query()->find($claim->user_id);
                if ($previousOwner && $this->isAnonymizedAccount($previousOwner)) {
                    // Older deployments may have anonymized the account before
                    // deletion began releasing its claims. Recover those legacy
                    // claims here without weakening protection for active users.
                    DB::table('bonus_identity_claims')
                        ->where('user_id', $previousOwner->id)
                        ->delete();
                    BonusTransaction::query()
                        ->where('user_id', $previousOwner->id)
                        ->where('type', 'welcome')
                        ->update(['phone_hash' => null, 'fingerprint_hash' => null]);

                    DB::table('bonus_identity_claims')->insertOrIgnore([
                        'claim_type' => $type,
                        'identity_hash' => $hash,
                        'user_id' => $user->id,
                        'claimed_at' => now('UTC'),
                        'created_at' => now('UTC'),
                        'updated_at' => now('UTC'),
                    ]);
                    $claim = DB::table('bonus_identity_claims')
                        ->where('claim_type', $type)
                        ->where('identity_hash', $hash)
                        ->lockForUpdate()
                        ->first();
                }
            }
            if (! $claim || (int) $claim->user_id !== (int) $user->id) {
                DB::table('bonus_identity_claims')
                    ->where('user_id', $user->id)
                    ->whereIn('identity_hash', array_values(array_filter([$phoneHash, $fingerprintHash])))
                    ->delete();

                return false;
            }
        }

        return true;
    }

    private function isAnonymizedAccount(User $user): bool
    {
        return $user->status === 'suspended'
            && $user->phone === null
            && $user->phone_verified_at === null
            && $user->first_name === null
            && $user->last_name === null
            && $user->suspension_reason === 'Account deleted and identifying information removed.'
            && in_array($user->name, [
                'Deleted participant #'.$user->id,
                'Deleted admin #'.$user->id,
            ], true);
    }

    private function bidResetBoundary(User $user): ?\Carbon\CarbonImmutable
    {
        $raw = $user->getRawOriginal('bonus_reset_at');
        if (! $raw) {
            return null;
        }

        return \Carbon\CarbonImmutable::parse($raw, 'UTC')->setTimezone(config('app.timezone'));
    }

    private function flashBonusReceived(User $user, BonusTransaction $bonus): void
    {
        $currentRequest = request();
        if (! $currentRequest->hasSession() || (int) $currentRequest->user()?->id !== (int) $user->id) {
            return;
        }
        $payload = [
            'title' => $bonus->program?->localized('title') ?? 'Bonus received',
            'amount' => (string) $bonus->amount,
        ];
        $session = $currentRequest->session();
        DB::afterCommit(fn () => $session->flash('bonus_received', $payload));
    }
}
