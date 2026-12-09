# Direct Pay & Place Bid update

## Behavior

- **Deposit On Wallet To Bid** opens the normal shared deposit modal. Its amount
  remains editable and verified deposits credit the wallet normally.
- **Direct Pay & Place Bid** opens a separate in-site wallet picker for configured,
  enabled StarPay/ArifPay methods. StarPay is the default if both are available.
- Direct Pay shows the participation fee read-only. The sealed bid is a separate
  value, not the payment amount. Coupon discounts apply to the entry fee; existing
  provider processing fees remain separately disclosed.
- A direct payment does not credit or debit the wallet and does not earn a
  deposit bonus. Normal bid-based loyalty rules still apply to an accepted bid.

## Verification and accounting

The server calculates and freezes the participation fee when initiating payment.
An optional browser price check rejects stale fees rather than charging a changed
amount without review. Changing browser input does not set the payable fee.
Provider verification must match the stored reference, charged amount and
currency before the payment authorizes the stored sealed bid.

Idempotency keys, database locks and the unique provider-reference constraint
prevent duplicate charges/bids from repeated requests. A pending auction payment
blocks another new payment attempt for the same bidder/auction until resolved.
Existing coupon reservations cannot be reused by another bidder or auction, and
failed unstarted requests cannot release a reservation attached to a payment.

Auction availability, bidder eligibility, current bid limits and duplicate-bid
rules are checked again at settlement. An entry-fee change does not reprice an
already initiated payment. If payment is confirmed but a valid bid can no longer
be recorded, the payment remains succeeded with a bid error and refund-review
flag. Both the participant and administrator can see this; no wallet fallback is
created. This update does not implement provider refunds automatically.

Direct receipts are retained and cannot be deleted/reversed through the wallet
deposit deletion action. Revenue totals include successfully recorded direct
entry fees, but exclude payments awaiting refund review. Wallet deposit totals
remain wallet-only.

## Admin direct-payment report

The new admin-only **Direct payment report** has independent `read` and `delete`
permissions. It filters by date range, customer name/phone/email, auction name or
reference, and pending/delivered/failed/refund-review outcome. The ordinary
Deposits page and its export contain wallet deposits only.

Authorized admins may permanently delete selected resolved direct-payment rows
(delivered bids and confirmed failures). Each deletion records the actor, amount,
payment/auction/bid references and prior status in the audit log. Pending,
disputed and refund-review records cannot be deleted. Deletion never changes a
wallet balance or removes wallet-ledger entries.

New payments use the `auction_entry_fee` accounting purpose. Historical pending
`sealed_bid` payments retain their existing wallet-credit-then-bid semantics;
this update does not rewrite earlier payment agreements or financial history.

## cPanel installation

1. Back up the application and database.
2. Merge the patch into the Laravel root containing `artisan`.
3. If the public document root is separate, also copy `public/build` and the
   included `public/images/wallets` images into that actual document root.
4. Do not replace `.env` or change provider credentials.
5. Run:

```sh
php artisan optimize:clear
php artisan config:cache
php artisan queue:restart
```

No database migration, Composer install or Node build is required on cPanel.
Compiled assets are included. Hard-refresh the browser after upload. Give staff
the Direct payment report read permission and, only when authorized, its delete
permission in the admin-access screen.

## Local regression checks

```sh
php artisan test --compact
node --test tests/js/starpay-components.test.mjs
npm run build
```

Provider calls in automated tests are mocked; they do not charge real wallets.
Production provider connectivity and actual phone prompts still require a
controlled live payment after installing the patch.
