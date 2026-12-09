# BOA deposit popup expression fix

## Changes

- Replaces the malformed nested Alpine expression with a tested paymentPrompt getter.
- Shows BOA USSD instructions for direct requests, or bank-page instructions for an actual redirect.
- Preserves provider-supplied instructions.
- Identifies ArifPay's confirmed FAILED, CANCELLED, CANCELED or EXPIRED status instead of the generic failure message.
- Preserves the existing full-payload BOA USSD endpoint, verification, amount matching and wallet credit rules.

## Install on cPanel

Back up the files being replaced. Extract this archive into the Laravel application root, preserving its folders.

Run:

```bash
php artisan optimize:clear
php artisan config:cache
```

Hard refresh the browser. Compiled public/build assets and their manifest are included; no npm build, Composer install or migration is needed.

This patch is based on the current application, including the preceding deposit-bonus fix. Do not replace it later with older standalone archives.

## What this does not prove

The Alpine syntax error was a local application defect. Fixing it does not establish that ArifPay sent a USSD prompt.

If a new deposit reports FAILED, CANCELLED or EXPIRED, inspect the matching ArifPay session in its merchant dashboard and ask ArifPay to investigate why the BOA USSD request ended without a phone prompt. Include the deposit reference, session ID, timestamp and endpoint /api/checkout/boa-ussd/direct/payment. Do not send API keys or wallet PINs.

Do not repeatedly create new payments if funds were deducted or a previous request is still pending. This patch does not change old terminal payment records or credit unverified funds.

## Verification

- All 220 Laravel tests passed.
- Four frontend tests passed, including compilation of every x-text expression in the shared deposit popup.
- Production asset build passed.
- Provider requests are mocked in tests. No live payment or phone prompt was initiated.
