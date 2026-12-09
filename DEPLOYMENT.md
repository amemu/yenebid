# 5Santim combined update deployment

This update combines Telegram account security, configurable SMS OTP delivery,
StarPay payment handling, admin finance and auction-history changes, Error Logs,
wallet UI, safe retention, manual wallet top-ups, and the configurable bonus
management system.
Use this complete archive rather than mixing it with older single-feature ZIPs.
For the precise cPanel scheduler setup, see `docs/INSTALLATION.md`.

## Additions in this archive

- A profile phone change now requires sharing the user's own Telegram contact;
  the number entered on the site must match it. The changed account stays
  unverified until the Telegram OTP is confirmed.
- Admin → Telegram can enable SMS OTP for registration, password resets, and
  profile phone changes. SMS mode replaces Telegram phone verification in those
  flows; new users sign in after registration and receive a verification modal.
  The SMSEthiopia API key is encrypted in the database with Laravel `APP_KEY`.
  Keep the existing `APP_KEY` unchanged after saving it.
- Admins can suspend accounts without typing a reason. The media library is a
  paginated list with safe multi-file deletion and a confirmation prompt.
- Dashboard wallet activity shows up to seven recent entries.
- Admin participant details include a permission-checked, reason-required,
  idempotent manual wallet top-up. It is recorded as an administrative ledger
  adjustment, not as a provider deposit.
- Admin → Bonuses configures welcome, loyalty, and confirmed-deposit rewards,
  English/Amharic copy, campaign dates, expiry, terms, banner images, per-user
  caps, and audit attribution. Bonus funds are kept separately from cash and
  may only pay bid/entry fees; they are not withdrawable and have no extra
  wagering requirement. Referral bonuses are not included.
- Public `/bonus` explains active rewards, rules, FAQ, and logged-in progress.
  Bonus use is earliest-expiry-first. Unused amounts expire hourly, with
  3-day/1-day reminders; spent amounts and winnings are not clawed back.
  Expiry runs and CSV history are available in Admin → Bonuses.
- Pages & SEO includes editable Amharic title, body, and SEO fields. The `/terms`
  and `/help` pages have English/Amharic language switches; the homepage’s
  four steps, `/bonus` banner, FAQ, and safeguards are managed in that CMS.
  `CmsTranslationSeeder` adds missing translations without replacing existing
  admin edits. The Amharic legal translation should be checked by a fluent
  reviewer before being treated as authoritative.
- Admin → Bonuses no longer edits a separate Amharic campaign title. It uses
  the English campaign title and the program’s Amharic short description; the
  public bonus-page banner, FAQs, and safeguards remain CMS-managed.
- Participants, auctions, bids, results (including an individual result),
  wallets, payments, settlements, and deliveries can export all matching rows
  to a filtered `.xlsx` workbook. Export columns omit authentication secrets,
  provider payloads, credentials, and private identity-document paths. Enable
  PHP ZIP on cPanel to use these Excel downloads.
- Bonus financial timestamps are stored in UTC and displayed in the configured
  app timezone (Africa/Addis_Ababa for this deployment).
- StarPay can use a separate auction direct-pay Product ID when the merchant
  has registered one. If that field is unset, auction payments use the wallet
  Product ID. A rejected payment may include a redacted provider detail.
- Pages & SEO now lets an admin upload, preview, replace, and remove a hero
  image for Home, Auctions, Winners, Login, Register, and CMS pages that have
  a hero section. A migration adds the nullable image-path field.
- Admin → Media now accepts image files and PDFs up to 15 MB. Files are
  tracked in the database and can be downloaded or removed from the library.
- Telegram contact challenges are stored in the application database rather
  than the cache, expire after 20 minutes, and are tied to the Telegram user.
  Starting the same verification more than once no longer invalidates an
  already-open link; sharing the linked account's own contact verifies the
  active links for that same purpose. A link opened from a different Telegram
  account gets a specific message.
  Registration and profile phone checks now poll more slowly and use
  session-aware limits to prevent ordinary verification attempts from hitting
  a shared-IP rate limit.
- Profile phone entry displays a fixed `+251` prefix and accepts only a 9-digit
  local number starting with 7 or 9. Verified accounts only show contact
  verification and save actions when the number is changed; a verified Telegram
  contact fills the matching number into the form. A phone already owned by
  another active account displays a clear alert; numbers used by inactive
  accounts are also blocked because phone numbers are unique. The profile
  checks number availability before showing Telegram verification, without
  disclosing the other account's details.
- The Home hero keeps the banner photo with the requested linear dark overlay;
  the radial glow and grid overlays have been removed.
- Uploaded profile, auction, support, identity, and CMS images are optimized
  before storage when the result is smaller. Images are not resized; PNG
  optimization is lossless, and JPEG/WebP use high-quality encoding. Files
  with color profiles or unsupported metadata are kept unchanged. Enable PHP
  GD on cPanel for image optimization; uploads still work without it.
- The Composer lockfile contains the patched Symfony Mime release. Run
  `composer install --no-dev --optimize-autoloader` from the Laravel project
  root when Composer is available on cPanel.

## Important prerequisites

- Secrets pasted into the earlier chat—including database, Telegram, SMS, and
  StarPay credentials—must be rotated before production use. This patch never
  includes `.env`. Do not rotate `APP_KEY` casually: it encrypts saved provider
  credentials and changing it invalidates sessions and encrypted settings;
  plan that migration separately.
- The bot token shared in the conversation is compromised. Revoke it with
  `@BotFather` and create a replacement. Do not put the new token in chat,
  source code, SQL, or a public folder.
- The SMS provider key shared in the conversation is also exposed. Revoke it
  with SMSEthiopia and enter a replacement only in Admin → Telegram. Do not add
  SMS API keys to source code or a public `.env` file.
- Set the replacement token in the Laravel `.env` file as
  `TELEGRAM_BOT_TOKEN=...`, set `TELEGRAM_BOT_USERNAME=santim_dev_bot`, and
  keep `TELEGRAM_WEBHOOK_SECRET` set to a private 32–256 character value.
  Keep `.env` outside the public document root and restrict its file
  permissions.
- With SMS OTP enabled, registration uses a manually entered phone number and
  requires SMS confirmation before the account becomes active. Otherwise,
  Telegram registration requires users to share their own contact through the
  bot, and the signed webhook verifies the Telegram sender and contact owner.

## Apply on cPanel

1. Back up the complete Laravel application and database first.
2. Put the new token in the server `.env` **before** running the migration.
3. Unzip this patch and copy its files into the matching paths under the
   Laravel project root (the directory containing `artisan`, `app/`, and
   `config/`). Do not put these files in the web document root if that is
   only the Laravel `public/` subdirectory.
4. From the Laravel project root (the directory containing `artisan`), run:

   ```sh
   composer install --no-dev --optimize-autoloader
   php artisan migrate --force
   php artisan webpush:generate-keys
   # Copy the three generated WEBPUSH_VAPID_* lines into the production .env.
   # Do not send or publish WEBPUSH_VAPID_PRIVATE_KEY.
   php artisan optimize:clear
   php artisan db:seed --class="Database\\Seeders\\CmsTranslationSeeder" --force
   php artisan config:cache
   ```

    The migrations add the bonus-balance/ledger tables, admin bonus reset
    tracking, CMS button labels, coupon configuration/redemptions, and preserve
     existing transaction history and create the browser-push subscription
     table. Back up the database first; do not run `migrate:fresh` or restore
     the compromised token.
5. Ensure PHP GD is enabled, and set cPanel `upload_max_filesize` and
   `post_max_size` to at least 16 MB for the media upload limit. If
    `public/storage` is not already a symlink, run `php artisan storage:link`.
    Enable the PHP ZIP extension for the new `.xlsx` admin exports.
6. In Admin → Telegram, select the phone-verification method. For SMS mode,
   enter the newly rotated SMSEthiopia API key and enable SMS OTP; the key is
   saved encrypted and is not displayed again. For Telegram mode, set the bot
   username and enable the Login Widget. Confirm `5santim.com` is set as the
   bot's authorized domain with `@BotFather`.
7. From the Laravel root, run `php artisan telegram:set-webhook`. It checks the
   existing webhook and refuses to replace a different URL unless `--force` is
   used. Telegram permits one webhook per bot; don't replace an existing
   integration without reviewing it.
8. For Telegram mode, link a test user's Telegram numeric ID in Admin → Telegram.
   For SMS mode, test registration with a phone that can receive SMS and confirm
   the OTP modal before bidding.
9. Configure the single per-minute Laravel scheduler cron from
   `docs/INSTALLATION.md`. If an existing `schedule:run` cron exists, update it
   instead of adding a duplicate.
10. Test the selected phone-verification flow for registration, password
    recovery, and profile phone changes. Also test Telegram login if enabled,
    StarPay in sandbox, manual deposit verification/reversal, and the admin
     error-log, retention, bonus award/expiry, and manual top-up pages before
     announcing the change.

11. After adding the generated VAPID lines and clearing configuration, users can
    enable browser notifications from the Notifications menu. On iPhone or iPad,
    first add 5Santim to the Home Screen and open that installed shortcut. Push
    delivery is immediate and does not need a new cron job or queue worker.

For a one-time bonus job check, run `php artisan bonuses:expire` from the Laravel
project root. The existing per-minute `schedule:run` cron invokes bonus expiry
and reminders hourly. No new `.env` variables or secrets are required for
bonuses.

With SMS OTP enabled, registration shows an editable mobile number and removes
Telegram phone-verification prompts. After signup, the user is logged in and
must confirm the SMS code shown in the dashboard pop-up before the account is
activated. Forgot-password codes and changed profile numbers also use SMS.
When SMS OTP is disabled, the existing Telegram contact-sharing flow remains in
place; a Telegram contact is required for registration and profile phone
changes.

The SMS integration uses `POST https://smsethiopia.com/api/sms/send`, the `KEY`
request header, and `msisdn` plus `text` JSON fields. SMS keys are configured in
Admin → Telegram; no SMS API key or endpoint needs to be added to `.env`.
Password recovery has send/resend controls, a one-minute resend cooldown, and
a maximum of five incorrect code attempts per account per 15 minutes. Reset
codes expire after 15 minutes and are consumed on successful use.
No changes are made to the uploaded SQL dump.

## Bonus wallet and auction coupon update

The October 30, 2026 update adds admin-configurable percentage coupons for the
participation fee only. Coupons can apply to all auctions or selected auctions,
have optional start/end times, and may limit uses per participant; leave that
limit blank for unlimited uses. Wallet bids and StarPay Direct Pay both
recalculate discounts on the server. A pending Direct Pay reservation occupies
one use for up to 30 minutes while payment is completed.

The participant wallet and site navigation display cash plus bonus as the total
available for bidding, while the underlying cash and bonus ledgers stay
separate. Bonus awards show a dismissible celebration. Admin bonus reset is
audited, restarts welcome eligibility and loyalty progress, preserves ledger
history, and reverses unused bonus funds; the confirmation describes this
before the reset is submitted.

Bonus management does not require new `.env` settings. Browser push uses
`WEBPUSH_VAPID_PUBLIC_KEY`, `WEBPUSH_VAPID_PRIVATE_KEY`, and
`WEBPUSH_VAPID_SUBJECT`; generate the keys once on cPanel with the command above.
The private key must remain in the server `.env`. If the key pair is replaced,
users need to enable push again on their devices. The ZIP contains compiled
`public/build` assets. Run the migrations with the command above and do not run
`migrate:fresh`.

## Rollback

Restore the backed-up application files if needed. Do not restore the
compromised bot token or the cleared database setting. If rolling back the
application code, configure the newly rotated token through the legacy admin
Telegram settings page after restore, then retest authentication.

## Files included

All files are placed at their Laravel project-relative paths. This package
does not include dependencies, user data, `.env`, or the SQL dump.
