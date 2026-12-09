# Deposit bonus percentages and tiers

Deposit bonuses support one of three configurations:

- **Fixed amount:** set the fixed bonus amount and the minimum confirmed deposit.
- **Flat percentage:** set one percentage and the minimum confirmed deposit; the fixed amount is not required.
- **Tiered percentages:** leave the fixed amount and flat percentage blank, then add amount ranges with a percentage for each.

Tier minimums and maximums are inclusive. If one tier ends at the same amount the next tier starts, that exact amount uses the tier with the higher minimum. Overlapping tiers are rejected. A blank maximum means no upper limit and is allowed only on the final tier. Deposits in gaps or outside all tiers receive no tiered deposit bonus. A percentage cap, when set, limits each calculated percentage bonus.

All bonuses are calculated from the confirmed deposit amount, rounded to two decimal places, and credited to the separate bonus balance. The existing safeguards remain in effect: only succeeded deposits from phone-verified accounts qualify; idempotency prevents duplicate credits; first-deposit and per-user limits, campaign dates, expiry, and global caps still apply.

## cPanel deployment

Replace the files in this patch from the Laravel project root. Check migration status before applying changes:

```sh
php artisan migrate:status
```

If the new migration is pending, apply only this migration:

```sh
php artisan migrate --force --path=database/migrations/2026_11_06_120000_add_deposit_bonus_tiers.php
```

Then clear and rebuild Laravel's config cache:

```sh
php artisan optimize:clear
php artisan config:cache
```

No Composer install or frontend asset build is required.
