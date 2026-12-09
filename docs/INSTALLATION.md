# Santim installation and deployment

Santim is a Laravel 13 lowest unique-bid auction platform with an internal ETB wallet ledger and modular payment drivers (sandbox, Chapa, manual bank transfer).

## Requirements

- PHP 8.3+ with extensions: `pdo_mysql` or `pdo_sqlite`, `mbstring`, `openssl`, `tokenizer`, `xml`, `ctype`, `json`, `bcmath`, `fileinfo`
- Composer 2
- Node.js 20+ and npm
- MySQL 8.0+ for production (SQLite is acceptable for local development)
- Queue worker process
- Cron or systemd timer for `php artisan schedule:run`
- HTTPS reverse proxy (Nginx or Apache)

## Local setup

```bash
composer install
copy .env.example .env   # Windows
# cp .env.example .env  # Linux/macOS
php artisan key:generate
# Optional SQLite file:
# type nul > database\database.sqlite
php artisan migrate --seed
npm install
npm run build
php artisan storage:link
php artisan serve
```

In a second terminal:

```bash
php artisan queue:work
```

Scheduler (every minute):

```bash
php artisan schedule:work
```

### Seeded accounts

| Email | Password | Role |
| --- | --- | --- |
| `admin@santim.test` | `password` | Administrator |
| `participant@santim.test` | `password` | Participant |

Change these passwords before any shared or production use.

Sandbox checkout is enabled only when `APP_ENV` is `local` or `testing`.

## Production checklist

1. Set `APP_ENV=production`, `APP_DEBUG=false`, and a strong `APP_KEY`.
2. Use MySQL with a dedicated database user and restricted privileges.
3. Put secrets only in environment variables (`TELEGRAM_BOT_TOKEN`,
   `TELEGRAM_WEBHOOK_SECRET`, `CHAPA_SECRET_KEY`, `CHAPA_WEBHOOK_SECRET`, mail,
   DB). Generate the Telegram webhook secret privately with
   `php -r 'echo bin2hex(random_bytes(32)), PHP_EOL;'`.
4. Disable the sandbox payment method in **Admin → Settings and payments**.
5. Enable Chapa only after merchant approval and successful verification of initialize + webhook/signature flows.
6. Run `npm run build` and serve `public/` as the web root.
7. Configure queue workers with Supervisor or systemd.
8. Configure the cPanel cron job described below so Laravel's scheduler runs once each minute.
9. Schedule database backups (`php artisan system:backup-database` if MySQL dump path is configured).
10. Keep HTTPS terminated at Nginx/Apache and forward to PHP-FPM.
11. Validate consumer-protection, privacy, and payment licensing rules for the operating jurisdiction before launch.

## Scheduled jobs

| Command | Purpose |
| --- | --- |
| `auctions:sync` | Open scheduled auctions and calculate overdue closings |
| `settlements:watch` | Winner payment reminders and default handling |
| `system:backup-database` | Optional mysqldump backup |
| `wallets:reconcile` | Ledger versus wallet balance checks |
| `errors:prune` | Delete application error logs older than 10 days |
| `notifications:prune` | Delete notifications older than 2 years |
| `auctions:retention-archive` | Mark eligible 5-year auction and related records archived without deleting financial history |

## cPanel scheduler and retention jobs

The Laravel scheduler is already configured in `bootstrap/app.php`. It runs the existing auction and settlement jobs, plus daily error-log cleanup, 2-year notification cleanup, 5-year archival, and hourly bonus expiry/reminder processing. Bonus expiry removes only unused bonus funds; the run totals and failures are recorded in Admin → Bonuses.

Create one cron job in **cPanel → Advanced → Cron Jobs**:

- Minute: `*`
- Hour: `*`
- Day: `*`
- Month: `*`
- Weekday: `*`
- Command (assuming the Laravel app root is `/home/zalate6/5santim.com` and cPanel PHP is `/usr/local/bin/php`):

```sh
/usr/local/bin/php /home/zalate6/5santim.com/artisan schedule:run >> /home/zalate6/5santim.com/storage/logs/scheduler.log 2>&1
```

The website document root you supplied is `/home/zalate6/5santim.com/public`; the Laravel app root is the parent only if that directory contains `artisan`. In cPanel Terminal, confirm it with:

```sh
find /home/zalate6 -maxdepth 5 -type f -name artisan
which php
php -v
```

Use the PHP 8.3 executable selected for the site if `which php` is not the same PHP version as its PHP-FPM configuration. cPanel commonly exposes PHP 8.3 at `/opt/cpanel/ea-php83/root/usr/bin/php`; verify that path exists with `ls -l` before using it. Replace the two paths in the cron command with the confirmed executable and directory. If a `schedule:run` cron entry already exists, update that entry rather than adding a duplicate. Do not create a separate cron for each cleanup command.

Verify the setup from the app root:

```sh
php artisan schedule:list
php artisan schedule:run -v
tail -n 50 storage/logs/scheduler.log
tail -n 50 storage/logs/retention-*.log
```

`storage/logs/retention-*.log` is a separate daily operational log kept for 30 days. Error-log records older than 10 days and notifications older than 2 years are deleted in batches. Auctions, bids, resolved deposits, result details, and related auction metadata older than 5 years receive an archive timestamp; those rows are retained, pending deposits are excluded, and no wallet or ledger balance is changed. Existing audit records are no longer automatically pruned by the scheduler.

## Telegram registration

After setting the bot token, username, and `TELEGRAM_WEBHOOK_SECRET` in `.env`,
run these from the Laravel root after deploying:

```sh
php artisan config:clear
php artisan config:cache
php artisan telegram:set-webhook
```

The user connects Telegram, shares their own phone contact in the bot, and
continues only when the verified number is displayed. The account activates
immediately after registration without a separate signup OTP. If the user later
changes their phone number on the profile page, the account becomes unverified
until they confirm the Telegram OTP sent for that change. This contact webhook
is separate from the per-minute Laravel scheduler Cron Job above.

## Financial integrity notes

- The internal wallet ledger is authoritative for balances.
- External gateways only confirm deposits; they are not the wallet itself.
- Participation fees, optional bid fees, and winning payments are separate ledger transaction types.
- Posted wallet and ledger rows are not silently edited; corrections use compensating entries.
