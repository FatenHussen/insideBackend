# Authentication settings and audit controls

Phase 01 implements typed authentication settings owned by Settings, consumed through the Identity-owned AuthenticationSettings contract. The composition root binds AuthenticationSettingsService to that port. Identity imports no Settings implementation; Settings has a documented dependency on Identity. AuditRecorder is a Shared contract bound to DatabaseAuditRecorder; Audit has no dependency on Identity business models.

## Implemented settings contract

GET /api/v1/admin/settings/authentication requires staff session, active account, confirmed MFA and settings.view. PATCH on the same path requires settings.manage and CSRF. PATCH accepts any nonempty or empty subset of the fields below, returns the complete effective configuration, rejects unknown/secret fields, and audits effective changes atomically with the database update.

| Field | Default | Accepted values | Source or engineering decision |
| --- | --- | --- | --- |
| otp_length | 6 | Exactly 6 | FR-AUTH-02; not configurable to an unsafe length |
| otp_expiration_seconds | 300 | Integer 60–600 | Source default 5 minutes; bounded engineering range |
| otp_resend_cooldown_seconds | 60 | Integer 60–900 | Source default 60 seconds; cannot lower below it |
| otp_attempt_limit | 5 | Integer 1–10 | Source default 5; bounded adjustable attempt budget |
| otp_hourly_limit | 3 | Integer 1–10 | FR-AUTH-03 default 3 per phone per hour |
| otp_daily_limit | 10 | Integer 1–30, at least hourly limit | FR-AUTH-03 default 10 per phone per rolling day |
| otp_lockout_seconds | 900 | Integer 900–86400 | Source default 15 minutes; cannot shorten below it |
| otp_ip_hourly_limit | 30 | Integer 1–1000 | Required additional scope; numeric default/range engineering choice |
| otp_device_hourly_limit | 10 | Integer 1–100 | Required additional scope; numeric default/range engineering choice |
| staff_login_attempt_limit | 5 | Integer 1–10 | Required lockout; numeric default/range engineering choice |
| staff_login_lockout_seconds | 900 | Integer 900–86400 | Required lockout; numeric default/range engineering choice |
| staff_session_inactivity_seconds | 1800 | Integer 300–3600 | FR-AUTH-09 requires configurable inactivity; 30-minute default engineering choice |
| supported_languages | [ar,en] | Distinct array containing ar and en exactly once | FR-AUTH-06 bilingual launch requirement |

There is no setting to disable MFA, bypass OTP, select a fixed login code or expose credentials. SMS credentials, TOTP secrets, recovery codes and bearer tokens never belong in this table/API. Bounds are explicit engineering safety decisions, not extra SRS clauses. Operations may tighten or adjust within these bounds under permission and audit; changing code/security minimums requires review.

Settings live in one typed authentication_settings record with a stable UUID. No arbitrary key-value settings API exists. Migration defaults are frozen inside the migration; the idempotent seeder inserts a missing singleton and never overwrites existing operator values. Changes lock the singleton and persist an audit event (settings.authentication.updated), updated_by, before/after and changed field names. Audit failure rolls back the change.

The read service caches effective values and invalidates after updates and after the enclosing transaction commits. Before the table exists, source-safe defaults are available for bootstrap. A missing singleton also falls back to safe defaults; unavailable/broken database errors are allowed to fail visibly instead of being mistaken for a pre-migration environment. Database-backed local cache is supported; Redis is not required.

## Implemented audit contract

DatabaseAuditRecorder stores UUID event ID, nullable UUID actor/target identifiers for pre-authentication events, event_type, request ID, UTC microsecond occurred_at, structured metadata and before_values/after_values. It does not load Identity models or impose foreign keys that would delete audit history when a person is de-identified.

The sanitizer recursively removes password/hash/confirmation, OTP/code/hash, MFA/TOTP secret/code, recovery code, access/refresh/plaintext token, authorization, cookie, session credential and API-key fields. It removes opaque objects/resources and excessive nesting, limits string length, and redacts recognizable bearer credentials or credential query parameters. Callers must pass structured allowlisted context, not raw HTTP bodies/headers, serialized model dumps or free-text credential material. No sanitizer can reliably recognize an arbitrary password hidden under an unrelated harmless label.

Models reject update/delete, and SQLite/MySQL/MariaDB triggers reject direct SQL UPDATE/DELETE for both audit_logs and sensitive_access_logs. GET /api/v1/admin/audit-logs is the only audit API operation and requires staff MFA plus audit.view; it supports bounded pagination and event/UUID/date filters. Its resource sanitizes again defensively. No mutation/export/private-number reveal endpoint is fabricated.

SensitiveAccessLog is a UUID append-only storage/model/factory foundation for future authorized personal-number/document access. It is not a claim that reveal authorization, future record-level policies or those business modules already exist.

Retention is at least one year under NFR-SEC-06. Application APIs never update/delete retained audit. Before production, use separate migration/runtime/retention database principals and restrict ALTER, DROP and TRUNCATE; MySQL TRUNCATE does not invoke DELETE triggers. The local migration-capable project account is not evidence of production least-privilege grants. Protect backups and database administrators' access separately; trigger protection is not a tamper-proof external audit archive.

## Executable evidence

- Modules/Audit/tests/Feature/AuditCoreTest.php covers UUID/request/timestamp persistence, nested redaction, Eloquent and direct SQL mutation denial on both tables, staff/MFA/permission denial, bounded queries and no mutation API.
- Modules/Settings/tests/Feature/AuthenticationSettingsTest.php covers defaults, valid update/cache invalidation, unsafe/secret values, inconsistent limits, failed-audit rollback and independent read/manage authorization.
- Modules/Settings/tests/Feature/AuthenticationSettingsBootstrapTest.php covers pre-migration defaults and visible connection failure.

The focused SQLite run passed 27 tests and 76 assertions during implementation. Final integrated/MariaDB results belong in the Phase 01 report; SQLite alone does not prove row-lock behavior or production MySQL 8.4 compatibility.
