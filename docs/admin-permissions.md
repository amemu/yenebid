# Per-administrator access control

## Using the admin screens

1. Sign in as an existing full-access administrator.
2. Open **System admins → Create administrator**.
3. Enter the new staff member's name, mobile number and password.
4. Leave **Full administrator access** unchecked for restricted staff.
5. Select the allowed actions for each feature and create the account.
6. To change an existing account, open **System admins → Permissions** beside that account.

An empty selection denies all administrator features. Grant Read / view for a feature if the person needs to open its list or sidebar menu. Create, Edit / update and Delete are independent and shown only where that feature supports those operations.

Sensitive actions have separate permissions: exports, password resets, identity downloads, wallet adjustments and top-ups, deposit approval/rejection, top-up reversals, auction publishing and status changes, bid invalidation, bonus reset/cancel/expiry extension, API credential management, provider connection tests, support downloads and backups.

An administrator without Dashboard read access is sent to the first allowed read screen when entering `/admin`. Staff without any allowed read screen receive HTTP 403.

## Existing accounts and full access

Existing administrator access is preserved to avoid locking the site owner out. Existing finance/support role access also remains until that person's permissions are explicitly saved.

Review every existing staff account after installing and change non-owner accounts to explicit restricted permissions. A full-access administrator can access all *registered* features, including future features after they are registered in the permission catalog.

New accounts created with this screen are restricted by default. Promoting a participant through the legacy role editor also starts them with no explicit staff permissions; set their permissions separately. Only full-access administrators can use that role editor.

Changing a person's permissions takes effect on subsequent requests, including requests from an already signed-in session. Suspended staff cannot enter the admin area.

## Enforcement and escalation protection

- Every current admin route is explicitly mapped in `config/admin_permissions.php`. Unknown/unmapped routes are denied, including for full-access administrators.
- Checks run on the server, not just the sidebar. Hidden buttons are presentation, not the security boundary.
- Read-only access does not authorize POST/PUT/PATCH/DELETE, exports or money movements.
- Bulk operations check the selected action, not just permission to open the list.
- Shared participant/staff routes distinguish staff targets, including finance and support accounts.
- Staff permission editors cannot grant more access than they possess or modify a higher-access account.
- Only full-access administrators can grant full access or alter legacy roles.
- Administrators cannot change their own permission selection or roles.
- The last active full-access administrator cannot be suspended, demoted, deleted or restricted.
- Access-changing writes lock staff rows in a consistent order and recheck the actor inside the transaction.
- Creation and permission changes are recorded in the audit log without passwords.
- Alternate participant support routes enforce the same staff read/update/download permissions.
- Financial, bonus and bid sections on participant detail screens require their corresponding read permissions.

Permissions are not a claim that every possible security issue in the application is eliminated. These controls address administrator authorization and the tested escalation paths; ongoing route coverage tests must remain enabled.

## cPanel installation

Back up your database and replaced files. Keep a known full-access administrator login available. Put the site in maintenance mode before replacing files:

```bash
php artisan down --retry=60
```

Extract the archive into the Laravel application root, preserving its folders. Then:

```bash
php artisan optimize:clear
php artisan migrate --force --path=database/migrations/2026_11_06_150000_add_per_user_admin_permissions.php
php artisan config:cache
php artisan up
```

Compiled frontend files are included in `public/build`; no Composer installation or npm build is required on cPanel. Hard-refresh the browser.

Only this new migration is required for this permissions patch. Do not run every unrelated pending migration blindly. If it was applied already, Laravel will report nothing to migrate.

The cumulative archive also preserves the recent bonus-wallet and BOA-popup fixes. If you have not installed the earlier deposit-tier update, check `php artisan migrate:status` and apply its included migration separately:

```bash
php artisan migrate --force --path=database/migrations/2026_11_06_120000_add_deposit_bonus_tiers.php
```

Do not remove this schema column while the new code is installed. Do not overlay an older User model, middleware or routes archive afterward; that could remove permission enforcement. Restore a matching database/code backup in maintenance mode if rollback is necessary.

## Verification

Run:

```bash
php artisan test --compact
node --test tests/Frontend/*.test.cjs
```

Coverage includes all admin-route mappings, restricted admin-role bypass prevention, CRUD/exports/bulk denials, staff-versus-participant targeting, forged role changes, self-escalation, over-delegation, protected full-access accounts, last-admin lockout prevention, existing-session revocation, sidebar rendering, financial-section isolation and alternate support-route enforcement.

At delivery, all 239 Laravel tests and five frontend checks passed. The catalog covers 122 current admin routes, 28 feature groups and 91 selectable permissions. The browser check confirmed administrator creation, permission persistence, read-only category visibility, hidden management controls and 403 responses for forbidden screens and forged writes. Temporary browser-test accounts were disabled and their sessions invalidated after testing; no production accounts were involved.

No production accounts, balances, secrets or permissions are modified by the local tests.
