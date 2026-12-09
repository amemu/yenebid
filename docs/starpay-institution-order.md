# StarPay USSD wallet order

This patch sorts the StarPay USSD wallet picker as requested:

1. Telebirr (`telebirr`)
2. Dashen Bank (`DASHETAA`)
3. Commercial Bank of Ethiopia / CBE (`Cbe`)
4. Mpesa (`Mpesa`)
5. Bank of Abyssinia (`ABYSETAA`)
6. Nib Bank (`NIBIETAA`)

Other institutions that advertise USSD support remain available after these
preferred wallets. Bill-only and unsupported wallets remain excluded. The
provider's institution names, logos, and capability flags are not rewritten.
Sorting is applied after reading the cached catalog so an existing cached list
also uses the new order.

## CBE USSD

The Commercial Bank of Ethiopia catalog row shared for this request contains:

```json
{
  "swiftCode": "CBETETAA",
  "institutionName": "Commercial Bank of Ethiopia",
  "ussdPayment": true,
  "billPayment": true,
  "ussdCallbackType": "Callback"
}
```

That `CBETETAA` row advertises USSD, so the site includes it in the USSD wallet
picker and sends the existing USSD initiation type. `CBETETAA` is a different
institution code from the requested CBE Birr wallet (`Cbe`): CBE Birr remains
third in the preferred order, while the Commercial Bank row remains after the six
preferred wallets in the provider's relative order.

`ussdCallbackType: Callback` identifies the provider's callback mode; it is
distinct from the `ussdPayment` capability. The USSD flag does not guarantee that
every merchant/channel will deliver a phone prompt; StarPay controls the live
merchant's payment routing.

## cPanel update

Back up the Laravel application first. Merge the included PHP file into the
application root next to `artisan`, preserving unrelated files. No database
migration, dependency install, or frontend rebuild is needed.

From the Laravel root, clear Laravel's cached configuration and views:

```sh
php artisan optimize:clear
```

The regression test is included for local verification; it is not required on
the production host.
