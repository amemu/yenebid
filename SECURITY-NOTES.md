# Security and performance notes

## Immediate production actions

The conversation contained several real secrets, not only the StarPay keys.
Rotate exposed StarPay, Telegram, database, and other payment-provider credentials
privately, updating their corresponding server settings together. Never put
replacement values in source code, screenshots, downloadable patches, or chat.

The previously shared Laravel application key also needs a **planned** rotation.
Do not run `artisan key:generate` blindly: encrypted settings and other encrypted
application data can become unreadable. Back up securely, identify encrypted data,
and use an appropriate key migration/previous-key plan before changing it.

Keep `APP_ENV=production`, `APP_DEBUG=false`, HTTPS, secure session cookies, least-
privilege database permissions, nonpublic backups, and a document root limited to
Laravel's `public` directory. These cPanel settings have not been remotely audited.

## This patch

Credentials saved through Admin are encrypted with Laravel's existing application
key. Secrets are neither prefilled in HTML nor flashed back on validation errors.
The existing `settings.manage` permission protects the save and connection-test
routes.

Only official StarPay HTTPS destinations are accepted. TLS certificate validation
is mandatory, including when an old `STARPAY_VERIFY_SSL=false` setting is present.
HTTP redirects are disabled to prevent forwarding the API secret elsewhere.
Transport and provider errors use safe, actionable messages rather than echoing
headers or raw sensitive request details.

The server validates institution membership and payment capability, derives auction
fees itself, checks ownership of status/OTP requests, and scopes idempotent retries
to the same user and immutable payment details. Initialization is serialized by
request key; provider initiation is never automatically retried.

Webhook signatures cover the exact raw body and timestamp, with a five-minute
freshness window (seconds and milliseconds supported). A signed `PAID` callback
alone cannot credit money: the server checks the provider's authenticated
transaction response. Wrong references, HTTP failures, missing amounts, incorrect
amounts or currency, and replayed completed events cannot create extra wallet
credits in the tested flows.

## Dependency findings

Audit performed on 2026-10-29:

- Composer production dependency audit: **one medium advisory** in `symfony/mime`
  (CVE-2026-45070, MIME header parameter injection). Upgrade to the compatible
  patched release and test notifications. On the 7.4 branch the fix is 7.4.22.
  This patch does not silently replace your production `vendor` directory.
- Workspace Node dependency audit: **0 critical, 7 high, 7 moderate, 2 low**
  findings. High findings include `body-parser`, `undici`, and `zod` in the
  workspace preview/tool services. These findings are not proof that those Node
  services run on the separately hosted cPanel Laravel site.
- Workspace static and privacy scanners returned no findings. Much of the Laravel
  staging tree is excluded from ordinary workspace tracking, so those results are
  **not** a whole-Laravel-codebase security certification. The affected payment
  paths were reviewed and exercised with PHP tests separately.

A full auction/admin/upload/authentication review, dependency upgrades, and an
audit of live hosting configuration remain separate work. Existing pending
authentication-hardening tasks remain applicable.

## Performance work and limits

- Supported-institution responses cached for ten minutes per credential/base URL.
- Pending provider status cached for ten seconds.
- Browser polls do not overlap, run at least five seconds apart, stop when closed
  or finished, and become manual after approximately five minutes.
- Provider connections have bounded connect/read timeouts.
- Compiled, minified frontend assets are bundled; no development server is needed
  on cPanel. Production configuration/view caching steps are in DEPLOYMENT.md.

No production load test, live response-time benchmark, or server capacity
measurement was performed. Do not interpret these changes as a performance SLA.
