# Deposit bonus credits and wallet display

## Cause

The cash deposit and its deposit bonus used the same wallet-transaction
idempotency key. WalletService correctly prevented the duplicate key, but
returned the cash transaction to the bonus service. A bonus-history record
was created without a corresponding promotional wallet credit.

New deposit bonus credits now use a separate key. Bonus award records keep
their existing stable keys, so repeated payment callbacks do not create
duplicate awards.

Wallet cards, the header total, and bonus history now refresh together after
a confirmed deposit. History shows the original amount, amount used, amount
remaining, expiry, and status. The zero-fee hint has been removed; actual
method fees remain disclosed.

## Upload

Back up the live database and affected files before replacing files.
Extract this patch into the Laravel project root. It includes the current
percentage/tier bonus dependencies to avoid mixing older bonus code with
this fix. The ArifPay/StarPay drivers are not replaced by this patch.

Check migrations:

```sh
php artisan migrate:status
```

If the deposit-tier migration is still pending, run only that migration:

```sh
php artisan migrate --force --path=database/migrations/2026_11_06_120000_add_deposit_bonus_tiers.php
```

Then run:

```sh
php artisan optimize:clear
php artisan config:cache
```

The patch includes compiled frontend assets. No frontend build or Composer
install is required on cPanel. Refresh the browser after uploading.

## Existing missing credits

Uploading the files prevents new collisions. It does not automatically change
historical financial records.

First preview the exact legacy collisions:

```sh
php artisan bonuses:repair-deposit-credits
```

This default command changes no balances or records. It lists eligible
credits and records that require manual review. After reviewing the preview
and keeping a database backup, explicitly apply the eligible missing credits:

```sh
php artisan bonuses:repair-deposit-credits --apply
```

Use `--user=123` on either command to restrict it to participant ID 123;
replace 123 with the actual participant ID.

The repair checks that the recorded bonus points to the confirmed cash
deposit with the exact collided key, matching owner, wallet, amount, currency,
and deposit reference. It restores only untouched, active bonus awards and
relinks them to their promotional credit. Cash balances and original bonus
amounts/expiry are unchanged. Repeating the command does not credit twice.
Used, expired, reversed, unconfirmed, or inconsistent records are skipped,
not automatically recalculated.

The command records each applied correction in the audit log. It does not
create a second bonus award or repeat the payment.

## Verification

Local checks passed:

- 219 Laravel tests, including full deposit verification, bonus stacking,
  duplicate callbacks, spending, read-only preview, idempotent repair, and
  unsafe-record exclusions.
- Two Node tests for live balance/history updates and fee visibility.
- Vite production build.

No live cPanel financial records were changed or tested here.
