# 5Santim combined cPanel update

This update combines Telegram authentication and recovery, StarPay wallet
payments, admin finance and auction fixes, and scheduled data retention. It
intentionally uses the newest shared `routes/web.php` and `bootstrap/app.php`;
do not replace them with older versions from earlier ZIPs.

## Telegram authentication, signup, and password recovery

- Keep Telegram bot login secure with signed, time-bound Telegram login data.
- Show an understandable registration popout if Telegram login has no linked
  account, with a direct registration link.
- Require new registrants to share their own Telegram contact and display the
  verified phone read-only; activate the account immediately after signup.
- If an active user changes their phone, mark the account unverified and require
  a Telegram OTP before restoring active status.
- Send password-reset OTPs to Telegram and require that OTP before setting the
  new password; provide a usable Telegram resend/sign-in path.
- Expire/reset recovery codes safely and rate-limit OTP sending and guesses.
- Revoke previous saved sessions after successful password recovery, including
  multi-browser and remember-me sessions.
- Configure secrets through the existing environment/admin flow, not this ZIP.
- Preserve admin Telegram settings and clear the old database-held bot token so
  the active production bot credential stays on the server.

## StarPay Direct API payments

- Make Fund wallet open the StarPay wallet chooser directly.
- Use provider-advertised wallet capabilities for USSD, in-app push, or OTP.
- Show the amount and fee review before confirming deposits and Direct Pay.
- Handle payment OTP, pending status, errors, retry, and success in each popup.
- Show the server-calculated auction entry, bid, and payment fees.
- Save StarPay API/webhook secrets encrypted from both payment-method Admin
  screens; test the saved connection without making a charge.
- Require provider verification of the bill reference, charged amount, and
  currency before crediting; validate signed, recent callbacks and prevent replay
  credits.
- Restrict provider destinations to official HTTPS hosts and keep certificate
  verification on.

## Admin finance, users, and auction history

- Bulk verification processes only selected manual deposits awaiting review,
  reports status-specific skip reasons, and credits each deposit once.
- Bulk delete is separate from verification; credited deposits are reversed
  exactly once in the same transaction, while uncredited deposits do not alter
  wallet balances.
- StarPay API settings are managed from its Edit Payment Method screen and
  sensitive credential values are never shown back to admins.
- Participant and admin bulk-removal uses account anonymization, retains
  financial/audit records, and protects the signed-in, system, and last active
  admin accounts.
- Auction removal is soft deletion. Bid, result, settlement, delivery, and
  ledger screens show clear `DELETED`/archived fallbacks rather than failing.
- Deleting a credited deposit creates one traceable ledger reversal in the same
  database transaction. If available funds cannot cover it, the payment stays
  unchanged for manual review. Uncredited payments do not change wallet funds.
- Payment reference pages show participant, provider, verification, error, and
  linked wallet transaction details without exposing provider credentials.
- Admin Error Logs supports search, provider/severity/date filters, and a
  detail view; sensitive token-like values and reset links are redacted.

## Wallet, listing, and data retention

- Auction-card ribbons were removed; a colored, subtle-shadow Item Condition
  label is visible on all auction grids.
- Registration address and country fields share a desktop row.
- The wallet has Reference, Pending Deposits, and Wallet Activity tabs, with
  filtering, sorting, pagination, and the Fund Wallet button in its heading.
  The previous Deposits and Paid summary cards are removed.
- A daily error-log job removes application error logs after 10 days; a daily
  notification job removes notification records after 2 years.
- Eligible auctions, bids, resolved deposits, results, and related metadata
  older than 5 years are archived in batches. Active auctions, pending or
  unresolved payments, wallet balances, wallet ledger rows, and audit history
  are preserved. The old scheduled audit-log deletion was removed.
- Retention activity is logged separately for 30 days. All scheduled tasks use
  Laravel's scheduler; cPanel needs one `schedule:run` cron entry per minute.

## Installation cautions

- Back up the application and production database.
- Merge the complete ZIP into the application root beside `artisan`; deploy the
  included `public/build` assets to the actual public document root.
- Run the database migrations and cache-refresh commands in `DEPLOYMENT.md`,
  then configure the scheduler using `docs/INSTALLATION.md`.
- Telegram contact-sharing webhook setup is required for signup; it is separate
  from the once-per-minute Laravel scheduler.
- Never overwrite `.env`, replace the production database, delete migrations, or
  run `migrate:fresh`.
- Rotate previously exposed Telegram, StarPay, database, and payment credentials
  privately. Do not regenerate `APP_KEY` without a planned encrypted-data/key
  migration.
- Re-test Telegram delivery and StarPay sandbox payments after cPanel activation.
  Local test fakes do not contact Telegram or StarPay and do not process real
  money.
- This is not a whole-site security guarantee. StarPay-specific remaining
  security notes are documented in `docs/starpay-security-notes.md`.

## Verification and source limitation

- Local Laravel tests: 64 tests passed, 434 assertions passed.
- PHP syntax checks passed and Blade templates compiled.
- The cPanel site has not been changed or tested from this workspace.
- The supplied requirements document ends at item 15.9 after the word `Run`;
  no missing acceptance text was inferred.
