# ArifPay BOA USSD request

The production Bank of Abyssinia flow now sends one full payment-detail
request directly to:

`https://gateway.arifpay.net/api/checkout/boa-ussd/direct/payment`

The configured Admin > Payment methods > ArifPay base URL is the host only:
`https://gateway.arifpay.net`. Do not put the endpoint path into the base URL.
The request body follows the direct Telebirr checkout structure and contains
the nonce, amount, item details, phone, email, return/callback URLs, expiry,
and language. It does not create a checkout session first and does not send
only a `sessionId`.

The app stores the session reference returned by ArifPay and credits the wallet
only after session-matched verification or a valid signed callback confirms
success. The sandbox endpoint is unchanged.

The published BOA guide observed in this project may still describe the older
session-then-transfer flow. This implementation follows the user's specified
USSD endpoint and full request body. Tests mock ArifPay; they do not prove that
the production merchant is enabled for this route. Confirm the route with
ArifPay and test carefully on cPanel before using a real deposit.

## Verification

```sh
php artisan test --filter=ArifPayPaymentsTest
```

## cPanel deployment

Replace `app/Services/Payments/ArifPayDriver.php`. No database migration,
dependency installation, or frontend build is required. From the Laravel
project root, run:

```sh
php artisan optimize:clear
php artisan config:cache
```
