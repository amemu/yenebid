# 5Santim combined update: Telegram and StarPay

This single patch combines the latest StarPay fixes with the previous working
Telegram authentication and session fixes. It intentionally uses the newest
shared `routes/web.php` and `bootstrap/app.php`; do not replace them with older
versions from one of the earlier ZIPs.

## Telegram authentication, signup, and password recovery

- Keep Telegram bot login secure with signed, time-bound Telegram login data.
- Let new accounts connect Telegram and verify registration with a Telegram OTP.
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

## Installation cautions

- Back up the application and production database.
- Merge the complete ZIP into the application root beside `artisan`; deploy the
  included `public/build` assets to the actual public document root.
- Run the database migrations and cache-refresh commands in `DEPLOYMENT.md`.
- Never overwrite `.env`, replace the production database, delete migrations, or
  run `migrate:fresh`.
- Rotate previously exposed Telegram, StarPay, database, and payment credentials
  privately. Do not regenerate `APP_KEY` without a planned encrypted-data/key
  migration.
- Re-test Telegram delivery and StarPay sandbox payments after cPanel activation.
  Local test fakes do not contact Telegram or StarPay and do not process real
  money.
- This is not a whole-site security guarantee. The remaining audit items are
  documented in `SECURITY-NOTES.md`.
