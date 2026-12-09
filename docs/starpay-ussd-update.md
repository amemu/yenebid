# StarPay ERP USSD update

This update changes StarPay only. ArifPay behavior and existing pending-payment
polling are preserved. No new Composer dependency, migration, or seeder is needed.

## cPanel deployment

1. Privately back up the application and database. Preserve the existing APP_KEY.
2. Extract the ZIP in a private temporary folder. Merge matching files into the
   Laravel root containing artisan; do not replace entire directories.
3. Copy every included public/build file to the actual public document root's
   build directory, including manifest.json, fonts-manifest.json and hashed assets.
4. Run from the Laravel root:

   ```sh
   php artisan optimize:clear
   php artisan config:cache
   ```

5. Open Admin > Payment methods > StarPay > Edit.
   - Production ERP base: https://api.starpayethiopia.com/v1/starpay-api/erp
   - Sandbox ERP base: https://sandbox-api.starpayethiopia.com/v1/starpay-api/erp
   - Default product ID: 6812220726f547936d6c1976 (the working request's value).
     Replace it only with the product ID confirmed for your merchant.
   - VAT: 0.03. This is passed to StarPay, not added to the local deposit again.
   - Enter API/webhook secrets privately. Blank fields preserve saved secrets.
   - Save StarPay settings. The separate payment-method form controls enabled.
6. Test saved settings. It fetches institutions without creating a payment.
   This test does not prove a complete USSD transaction or callback works.

Admin DB settings override the environment immediately. Origins/API roots from
older settings are normalized to the full ERP base. Individual endpoint URLs and
untrusted hosts are rejected; ERP paths are never duplicated.

## Payment and callback behavior

- GET {ERP base}/get-institutions, with x-api-secret, is cached for ten minutes
  per environment and API key. Only ussdPayment=true institutions are offered.
- POST {ERP base}/initiate-payment uses the actual customer, selected swift_code,
  server-calculated charged amount, itemName=santim and unit_price. Defaults come
  from Admin rather than posted browser values.
- bill_ref/billRefNo is saved on the local pending payment. HTTP 200 and a bill
  reference mean initiation, not paid funds. Existing automatic polling remains.
- The callback URL is APP_URL plus /webhooks/starpay. APP_URL must be the real
  public HTTPS application origin, or your public tunnel for local callbacks.
- POST /webhooks/starpay is already public and CSRF-exempt. It requires
  X-Timestamp and X-Signature, validates HMAC-SHA256(timestamp + "." + raw body)
  and rejects signatures outside the five-minute timestamp window.
- A signed callback triggers POST {ERP base}/check-txn with billRefNo. Callback
  amount/status alone never credits funds. Reference, verified amount, currency,
  row locking and wallet-ledger idempotency protect crediting and sealed bids.
- Signed callback diagnostic payloads are encrypted in payment_webhook_events,
  with sensitive-key fields redacted and a raw-body SHA-256 hash. Request headers
  and plaintext raw callbacks are not logged. Only trusted server-side debugging
  should decrypt callback_encrypted using the application's existing key.
- A pending event can later become processed; replaying a completed event does
  not credit again. The existing authenticated Check status action is the
  verification fallback if callbacks are missed.

## WAMP / local testing

1. Use a separate local test database, not the production database. Imported
   production encrypted payment settings cannot be read with a different local
   APP_KEY; reset/sanitize those settings and enter sandbox credentials locally.
   Do not generate a new APP_KEY for an existing database of encrypted values.
2. Install the patch and dependencies already required by composer.lock:

   ```sh
   composer install
   php artisan optimize:clear
   php artisan serve --host=127.0.0.1 --port=8000
   ```

3. For callback testing expose port 8000 through a public HTTPS tunnel. Set local
   APP_URL to its HTTPS origin, clear config, then use sandbox credentials in
   Admin. Do not use live payment secrets just to test local UI.
4. Automated regression commands (using the project's isolated testing database):

   ```sh
   php artisan test --filter=StarPayPaymentsTest
   node --test tests/js/starpay-components.test.mjs
   ```

5. For a merchant-approved sandbox payment, choose an advertised USSD wallet,
   enter its registered phone, and approve its prompt. Verify that one success
   credits exactly the intended wallet amount. Rechecking/duplicate callbacks
   must not create a second ledger entry. Declines and amount/currency/reference
   mismatches must never credit.

Automated HTTP tests use simulated provider responses. Browser/UI checks do not
prove real USSD delivery. A working Postman request confirms initiation from that
machine; an HTML HTTP 418 from cPanel still requires comparing server connectivity
and gateway access. This patch does not bypass a provider gateway block or disable
TLS certificate validation.

## Included source files

- app/Support/StarPaySettings.php
- app/Services/Payments/StarPayDriver.php
- app/Http/Controllers/Admin/PaymentMethodController.php
- app/Http/Controllers/WalletController.php
- app/Http/Controllers/TradeController.php
- config/santim.php
- resources/views/admin/finance/partials/starpay-settings.blade.php
- resources/views/site/auction.blade.php
- resources/js/app.js
- public/build/ (compiled assets and manifests)
- tests/Feature/StarPayPaymentsTest.php
- tests/js/starpay-components.test.mjs
- docs/starpay-ussd-update.md

No source files were removed.
