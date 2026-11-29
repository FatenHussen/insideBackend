# Phase 01 — Identity & Access Management

## Delivery status

Phase 01 core is implemented. The active modules are Identity, AccessControl,
Audit and Settings. Organization verification, real SMS delivery and the
cross-module account-deletion consumers remain deliberately unavailable until
their production integrations are configured; the API returns `503` instead of
simulating them.

## Implemented security boundaries

- Customers authenticate with six-digit, five-minute OTP challenges bound to a
  device UUID. Phone, device and IP rate limits are serialized in the database.
- OTP values are never returned or persisted in plaintext. Phone values inside
  challenges are encrypted and lookup identifiers use keyed HMAC digests.
- Customer access tokens are per-device, have no arbitrary expiry, and are
  revoked on logout, device revocation or deletion confirmation.
- Staff use a separate database session guard. Password verification only opens
  a short pending context; TOTP or a one-time recovery code is required before
  the staff guard is authenticated. TOTP replay is rejected.
- Five seeded staff roles and the Phase 01 permission catalogue are managed by
  UUID-backed RBAC. Last-administrator, self-escalation and over-grant checks
  are enforced transactionally.
- Audit rows are append-only and redact authentication secrets. Authentication
  settings are typed, bounded and audited.
- Account deletion enters `deletion_pending`, revokes access, and creates a
  durable outbox event. It does not falsely claim that future listing, finance,
  notification or retention work is complete.

## Database result

The application uses MariaDB at `127.0.0.1:3308` with a dedicated least-
privilege account. `inside_db_test` is isolated and may drop tables; the main
account cannot. All Phase 01 migrations are present in `inside_db`, and the
roles/permissions seeder was run without creating a staff administrator.

The pre-existing SQLite file was not used as a migration target. A checksum-
verified snapshot was placed under `storage/backups/` before the final database
verification. See [PHASE01_MIGRATION_STRATEGY.md](PHASE01_MIGRATION_STRATEGY.md).

## Verification evidence

- SQLite module suite: 69 tests, 331 assertions.
- Full MariaDB integration suite: 95 tests, 621 assertions.
- PHPStan level 6: zero errors.
- Pint: applied successfully.
- MariaDB migrations: all eight migration files applied successfully on the
  isolated test database and recorded as complete on the main database.

The suite covers customer OTP replay/device binding/rate limits/lockout,
profile mass assignment, device BOLA, staged deletion, staff MFA and recovery,
session invalidation, RBAC escalation/last-admin protection, audit immutability,
settings bounds, and shared API errors.

## Local commands

```powershell
composer install
php artisan migrate
php artisan db:seed --class="Modules\AccessControl\Database\Seeders\AccessControlDatabaseSeeder"
php artisan inside:staff:create-admin
php artisan serve
```

The administrator command is intentionally interactive and accepts no password
through command arguments or environment variables. On first login the new
administrator must enroll TOTP and store the recovery codes shown once.

For normal automated tests, run:

```powershell
php artisan test --compact
vendor\bin\phpstan.bat analyse --memory-limit=512M
php vendor\laravel\pint\builds\pint --test
```

Never point `migrate:fresh` or the test environment at `inside_db`.

## Frontend handoff

Customer clients use bearer tokens and should persist the stable device UUID.
Staff clients first request `/sanctum/csrf-cookie`, then send session-cookie
requests with CSRF protection. The exact route inventory and payload contract
are in [PHASE01_API_CONTRACT.md](PHASE01_API_CONTRACT.md), while settings and
permissions are documented in [AUTHENTICATION_SETTINGS.md](AUTHENTICATION_SETTINGS.md)
and [PERMISSION_MATRIX.md](PERMISSION_MATRIX.md).
