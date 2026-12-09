# Password recovery: sign out old sessions

## Contents and scope

- `app/Http/Controllers/AuthController.php`: after a valid recovery code updates
  the password and rotates the remember token, delete only that user's
  database-backed sessions. Invalid, expired, or rejected requests do not
  revoke sessions.
- `tests/Feature/PasswordResetSessionsTest.php`: isolated SQLite checks for
  multiple browsers, unrelated users and guests, configured session
  connection/table, and rollback on deletion failure.

This is an uploadable patch for the existing Telegram password-recovery
implementation, not a complete Laravel installation. It does not contain
credentials, `.env`, dependencies, user data, database dumps, or migrations.
Compare the controller with your installed version before replacing it if
you have made other changes.

## Apply on cPanel

1. Back up `app/Http/Controllers/AuthController.php` outside the public web
   directory.
2. Extract this ZIP into the Laravel project root (the directory containing
   `artisan`), preserving the included relative paths. Do not upload it into
   `public/`.
3. Keep the existing `APP_KEY` and database settings unchanged. This patch
   targets `SESSION_DRIVER=database` (the application's default). It respects
   `SESSION_CONNECTION` and `SESSION_TABLE`; normally these use the default
   database connection and `sessions` table. Do not switch an existing
   installation from another driver without a separate migration plan.
4. From cPanel Terminal in that project root, using the site's PHP version:

   ```sh
   php artisan config:clear
   php artisan config:cache
   ```

   No schema migration, dependency installation, data import, or SQL command
   is required for this patch.
5. With a non-admin test account, sign in in two independent browser profiles.
   Keep a different test account signed in in a third profile. Recover the
   first account's password in a fourth, signed-out profile. On the next
   protected request, both old profiles should redirect to sign-in; the other
   account should remain signed in. Confirm the old password fails and the new
   password works. An incorrect recovery code must not sign anyone out.

The application deletes the targeted session rows only after successful code
validation. It does not flush the sessions table, log out other accounts, or
automatically sign in the recovering browser. Remember-token rotation also
prevents old remember-me cookies from restoring the recovered account.

Password changes and session deletion share the existing user transaction
when sessions use the same database connection. A deletion error aborts
recovery and rolls back that password/code/token update rather than returning
success. With a separately configured session connection, deletion is still
targeted correctly but the two databases do not have a distributed transaction:
a later user-transaction failure can leave sessions revoked without a password
change.

This revokes stored sessions; it cannot cancel requests already executing
before recovery. A concurrent authenticated request can potentially write a
session again. Stronger guarantees against that race require an additional
per-user authentication version check on protected requests.

## Automated checks (local or isolated test environment only)

Do not run database-resetting tests against your live database. In an isolated
checkout with development dependencies installed and no cached production
configuration:

```sh
php vendor/bin/phpunit
php vendor/bin/pint --test app/Http/Controllers/AuthController.php tests/Feature/PasswordResetSessionsTest.php
```

The project's `phpunit.xml` selects an in-memory SQLite database; the new test
explicitly selects database sessions. Telegram delivery in the existing tests
is faked. These checks do not verify real Telegram delivery or live cPanel.

Local verification: 16 tests passed, 129 assertions; formatting checks passed.
No live cPanel database was accessed or changed.

## Rollback

Restore the backed-up controller and clear/rebuild the configuration cache
with the commands above. Revoked sessions cannot be restored by code rollback;
affected users must sign in again. This rollback also removes the new
session-revocation protection.
