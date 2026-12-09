# StarPay wallet and Direct Pay update

This combined patch contains the Telegram login, registration, and password-
recovery changes plus the StarPay wallet and Direct Pay changes. It is for the
existing 5Santim Laravel installation, not a new installation. It has not been
installed on your live cPanel server.

Review `ALL-CHANGES.md` for the complete list of included features.

## Before uploading

1. Back up the current application files, production database, and `.env` privately.
2. Rotate the StarPay API and webhook secrets previously shared in chat. Do not reuse
   those exposed values. Enter replacements privately in Admin after installing.
3. Find the Laravel **application root**: the directory containing `artisan`, `app`,
   `bootstrap`, `resources`, and `routes`.
   - Normally this is `/home/zalate6/5santim.com`.
   - Its public document root should be `/home/zalate6/5santim.com/public`.
   - Do not extract `app`, `database`, `.env`, or `vendor` into the publicly served
     directory merely because cPanel opens that directory first.
   - If your `artisan` is actually inside `/home/zalate6/5santim.com/public`, your
     layout differs. Match source folders beside `artisan` and the bundled
     `public/build` contents to the actual web document root's `build` folder.
     Do not accidentally create `public/public/build`. Have the host correct the
     document root so only Laravel's public files are web-accessible.

## Upload and activate

Use cPanel File Manager to extract the ZIP into a private temporary directory.
Merge the patch's folders into the application root, preserving every unrelated
file. Replace matching files only; never delete whole existing folders.

During replacement, put the application into maintenance mode from cPanel Terminal:

```sh
cd /home/zalate6/5santim.com
php artisan down --retry=60
```

Adjust that `cd` to the actual directory containing `artisan`.

Copy **all** bundled `public/build` files, including both manifests, fonts, CSS,
and JavaScript. Uploading only PHP files will leave the old payment popup active.
Keep older hashed assets until old browser sessions have expired; the new
manifest selects the new assets.

Then run, using the same PHP version as the site (PHP 8.2 or newer):

```sh
php artisan migrate --force
php artisan optimize:clear
php artisan config:cache
php artisan view:cache
php artisan up
```

Check each command for errors. If migration fails, leave maintenance mode on and
ask the host to resolve the error rather than continuing with half an update.
The new migration encrypts existing StarPay settings without deleting users,
bids, balances, or transactions. Keep your existing `APP_KEY` and back it up
privately: encrypted credentials depend on it.

No SQL import, fresh database installation, Composer install, or Node build is
needed for this patch. Compiled frontend assets are included. The `tests` folder
is optional on production.

**Do not replace `.env`, regenerate `APP_KEY`, run `migrate:fresh`, or import the
old SQL dump.** If cPanel Terminal is unavailable, ask your host to run the
commands. Do not create a public PHP installer or unauthenticated Artisan runner.

## Configure StarPay in Admin

Open either:

- `https://5santim.com/admin/payment-methods`
- `https://5santim.com/admin/payment-methods/4/edit` (if 4 is still StarPay)

In **StarPay Direct API**, enter:

1. The newly rotated API Secret Key.
2. The newly rotated Webhook Secret Code.
3. The API base URL matching those credentials:
   - Sandbox: `https://sandbox-api.starpayethiopia.com/v1/starpay-api`
   - Live: `https://api.starpayethiopia.com`
   - An official live `/v1/starpay-api` base is also accepted if StarPay explicitly
     issues that base for your merchant's ERP gateway.
4. The real **Product ID issued for your merchant account**. The existing
   `santim-wallet-deposit` default is a placeholder, not proof of a valid product.
5. Click **Save StarPay settings**, then **Test saved StarPay settings**.
6. Ensure the StarPay payment method's driver is `starpay` and it is enabled;
   save the method separately from the shared credentials.

Saved Admin values override environment fallbacks. Blank secret fields preserve
saved values, and saved secrets are never filled back into HTML inputs.
The connection test fetches the supported institution list and does not charge
anyone. It does not verify a Product ID or replace a complete sandbox payment test.

In the StarPay merchant portal, configure the callback URL:

```text
https://5santim.com/webhooks/starpay
```

The callback must be reachable over HTTPS without login, a CDN challenge, or an
IP-only restriction that blocks StarPay. Keep CSRF protection active on normal
site forms; only the existing signed webhook endpoint is exempt.

### If the connection test fails

| Result | What to check |
| --- | --- |
| HTTP 401 | Correct, active key for the selected sandbox/live environment. |
| HTTP 403 | Merchant API Gateway **and ERP/Direct API** access activation. |
| HTTP 404 | Correct ERP API base URL and merchant access to the direct endpoints. |
| HTTP 400/422 during payment | Real Product ID, registered phone, selected wallet, or payment OTP. |
| Connection/TLS failure | Outbound HTTPS on cPanel, DNS, current CA certificates, and provider availability. Do not disable certificate verification. |
| No supported wallets | Merchant wallet capabilities and ERP access must be enabled by StarPay. |

StarPay documents merchant production approval and API Gateway activation as
separate steps. Application code cannot grant those permissions.

## Telegram login and account recovery

This ZIP includes the combined Telegram login/registration/password-recovery
source and tests. Preserve the current Telegram routes, profile-linking logic,
and one-time database migrations when merging.

The previously shared Telegram bot token is exposed. Rotate it with Telegram
BotFather, then privately replace `TELEGRAM_BOT_TOKEN` in the production `.env`;
the username stays the same if the bot itself does not change. Do not add the new
token to this ZIP or post it in chat. Keep the existing bot-domain setup linked
to `5santim.com`.

After activation, test a participant's Telegram login, contact-verified
registration, and
password-reset OTP. Telegram delivery must actually reach the account's private
chat; the local tests fake delivery and cannot verify the production bot or
Telegram domain configuration.

## Participant flow

**Wallet:** Fund wallet opens the StarPay wallet picker immediately. Select a
wallet, enter an amount and its registered phone number, review fees and total,
then confirm. Approve USSD/in-app requests on the phone, or enter the payment OTP
inside the popup when the chosen institution requires it. Never enter a wallet PIN.

**Auction Direct Pay:** Enter a bid and accept the rules, choose Direct Pay, pick
a wallet and registered phone, review the bid plus server-calculated fees, and
confirm. A verified payment credits the wallet and then attempts the bid under
the normal auction rules. If bidding becomes invalid, the credited money remains
in the wallet; the popup reports that the bid was not placed.

Errors, pending status, verified success, and failures stay inside the popup.
Automatic polling stops after approximately five minutes, with a manual status
check instead of claiming failure. Before starting a new payment after a network
timeout, check payment history and the provider to avoid paying twice.

## What changed

- Correct StarPay ERP institution, initiation, status-check, and payment-OTP flows.
- Capability-based USSD, in-app push, or OTP selection validated on the server.
- Shared, encrypted Admin credentials and a saved-configuration connection test
  on both list and edit pages.
- Native wallet-first popups and bounded, non-overlapping status polling.
- Per-attempt idempotency, cross-account isolation, and rate limits.
- Signed callbacks with timestamp freshness checks and authoritative server-side
  reference/amount/currency verification before wallet credit.
- Required HTTPS certificate validation and restricted official API destinations.
- Credential/environment-specific catalog caching; short-lived pending-status
  caching reduces repeated gateway requests.

## Verification and limitations

Automated PHP tests cover the payment backend with simulated StarPay responses,
including callback replay, mismatched or missing amounts, wrong references, HTTP
failures, owner isolation, OTP, Admin secret handling, and server-calculated Direct
Pay totals. Browser checks use simulated payment endpoints, not real charges.
The completed local suite passed 49 PHP tests (294 assertions) and three JavaScript
regression tests. Browser simulations exercised wallet success, payment OTP,
mobile layouts, catalog errors, auction Direct Pay, and both Admin settings pages.
The catalog retry defect found by that pass was fixed and confirmed by an
executable JavaScript regression test; it was not subjected to a second full
browser pass.

No real merchant credentials or live funds were used. Test with **approved sandbox
credentials first**. A successful real sandbox payment and callback delivery from
your cPanel server remain required before enabling live collections.

This is payment-flow hardening, not a guarantee that the entire website is secure
or a measured cPanel performance benchmark. See `SECURITY-NOTES.md` for remaining
security work.

## Official references

- https://developer.starpayethiopia.com/api/introduction
- https://developer.starpayethiopia.com/get-started
- https://erp-developer.starpayethiopia.com/api/introduction
- https://erp-developer.starpayethiopia.com/api-reference/openapi.json
