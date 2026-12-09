# Santim

Production-oriented lowest unique-bid auction platform built with Laravel, MySQL/SQLite, Tailwind CSS, Alpine.js, and Chart.js.

## What it does

- Paid auction participation with a one-time wallet fee
- Multiple sealed bids per participant within admin-defined ranges
- Automatic lowest unique bid calculation (`lub-v1`)
- Internal ETB wallet ledger with sandbox, Chapa, and manual deposit adapters
- Separate winning-payment settlement through the wallet
- Admin oversight for users, auctions, deposits, refunds, settlements, content, and audit logs

## Quick start

```bash
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate --seed
npm install && npm run build
php artisan serve
```

Documentation:

- [Installation and deployment](docs/INSTALLATION.md)
- [User manual](docs/USER_MANUAL.md)
- [Administrator manual](docs/ADMIN_MANUAL.md)

## Tests

```bash
php artisan test
```

## License

MIT
