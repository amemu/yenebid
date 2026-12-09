# Bonus wallet credit safeguards

Welcome, eligible Deposit bonuses (fixed, percentage or tiered), and eligible Loyalty awards accumulate in the same promotional bonus balance. Cash remains separate. The available bidding total is cash plus unspent bonus. Bonus funds remain non-withdrawable.

Eligibility, phone verification, campaign dates, deposit minimums, tiers, daily/lifetime caps, repeat limits and expiry still apply. Disabled, ineligible or expired bonuses do not become spendable.

The shared award service now requires its wallet transaction to be a posted promotional credit for the same user, wallet and exact bonus amount before recording a new credited bonus. An unrelated ledger-key collision raises an error and rolls back instead of creating misleading bonus history.

## Install

Back up the database and replaced files first. Extract the patch into the Laravel root.

```bash
php artisan optimize:clear
php artisan config:cache
```

Compiled frontend assets are included. Hard-refresh the browser. No Composer install is required.

This cumulative archive includes the deposit-tier migration. If you have not already applied it, inspect migration status and apply only this migration:

```bash
php artisan migrate:status
php artisan migrate --force --path=database/migrations/2026_11_06_120000_add_deposit_bonus_tiers.php
```

Do not reapply older standalone archives over this one.

## Historical missing deposit credits

Preview first, without changing money:

```bash
php artisan bonuses:repair-deposit-credits
```

Review the preview. After backing up the database, apply eligible repairs explicitly:

```bash
php artisan bonuses:repair-deposit-credits --apply
```

Use `--user=123` to restrict either command to an actual participant ID. The repair credits only exact historical deposit-key collisions with confirmed payments and untouched, unexpired awards. Used, expired, reversed, unconfirmed or inconsistent cases are skipped for manual review. It does not indiscriminately add historical credited amounts, which would double-credit spent or expired money.

## Verification

All 222 Laravel tests and four frontend tests passed. The combined bonus test confirms cash 300 plus bonuses 57 equals a bidding total of 357, with distinct promotional ledger credits and no duplicate awards on repeated calls. Existing tests cover bonus-first spending, expiry, reversals, resets, verification eligibility and caps.

No live cPanel database was changed. Existing missing balances are not repaired merely by uploading this archive.
