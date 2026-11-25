# Test strategy

Foundation checkpoint, 2026-11-25. PHPUnit 12.5.45 is the installed runner; Laravel 13.44.1 provides HTTP test helpers. Test design follows the Laravel Boost `testing-best-practices` guidance and existing project conventions. The root PHPUnit configuration discovers `tests/Unit`, `tests/Feature` and module test directories. Tests use an isolated in-memory SQLite database when needed, array cache/sessions, synchronous queues and an array mailer; they do not migrate or clear the developer's SQLite file.

## Foundation acceptance tests

| Test file | Distinct behavior protected | Requirement reference |
| --- | --- | --- |
| `tests/Feature/FoundationHealthTest.php` | Exact health payload, named route, no dependency/session requirement, no-store response; generated or validated correlation ID | FND-API, FND-TEST |
| `tests/Feature/FoundationApiErrorsTest.php` | JSON 404 even for HTML clients; no generated business routes; 405 preserves Allow; validation field errors; 401 without redirect; generic 400/403/409/419/429/503; 500 hides exception details despite debug | FND-API, foundation security boundary |
| `tests/Feature/FoundationCorsTest.php` | Configured credentialed dashboard origin; exposed request-ID header; unconfigured origin receives no usable browser grant; OPTIONS preflight | FND-API |
| `tests/Feature/FoundationArchitectureTest.php` | Eighteen unique module IDs; registered acyclic synchronous dependencies; generator dry-run plans backend files only and writes no probe module | FND-MOD |
| `Modules/Identity/tests/Feature/Providers/IdentityServiceProviderTest.php` | Enabled module discovered from manifest and both providers boot through module autoload | FND-MOD |

The complete integrated repository/module suite passed with **27 tests and 290 assertions** using `composer check` at this checkpoint. PHPStan/Larastan level 6 reported zero errors and Pint passed. The final Foundation report records commands and verification limits. Error scenarios are registered inside individual tests only. They are not API products or development-only production routes.

The liveness dependency test points SQLite at a nonexistent database file and configures unavailable cache/queue stores plus database sessions; health still succeeds without a session cookie. A nonexistent connection name is avoided because Laravel's HTTP test instrumentation resolves connection configuration before making a request. CORS tests account for the framework's safe single-origin optimization: the response may contain the configured origin, but never grants the attacker's origin or `*`.

Tests exercise observable contracts and use fresh application state. They do not mock query builders, implement authentication in a fake endpoint, or assert that a role configuration string itself grants access. Correlation tests assert UUID shape and consistent propagation; generated UUID randomness is not compared to a fixed value.

## Commands

```powershell
php artisan test --compact --filter=Foundation
php artisan test --compact --testsuite=Modules
composer test
php vendor/bin/phpstan analyse --no-progress
php vendor/bin/pint --format agent
composer validate --strict
composer check-platform-reqs
composer audit
```

Use the narrowest affected tests while changing code, then the full suite at each module gate. Formatting and static analysis must pass without introducing an error baseline to hide new failures. The working tree initially has no Git repository, so `--dirty` cannot identify files reliably; run Pint over explicit changed paths or the project when appropriate.

## Module acceptance coverage

Each module must connect source requirement IDs and business rules to test class/method names in [REQUIREMENTS_TRACEABILITY.md](REQUIREMENTS_TRACEABILITY.md). Start with a feature test for reachable behavior; use unit tests for pure rules/value objects and integration tests for real persistence, events and adapters. Cover applicable success, validation, ownership, permission, transition, duplicate/retry, and failure paths. Package installation and module discovery do not complete a module's definition of done.

| Module group | Mandatory failure and edge cases |
| --- | --- |
| Identity / AccessControl / Audit | OTP expiry, replay and limits per phone/device/IP; lockout; MFA bypass; session revocation; bearer token cannot reach staff routes; horizontal/vertical privilege escalation; masked fields and logged reveals; immutable secret-redacted audit entries |
| Organizations / Subscriptions | Private-document denial and temporary-link expiry; verification prerequisites; multi-capability organization; duplicate commercial-registration trial; concurrent trial/credit/quota use; immutable package snapshots; expiration hides and renewal restores only eligible listings |
| Catalog / Listings / Search / Moderation | Dynamic typed attributes and filter injection; 3–20 valid images; owner identity suppression; concurrent three-listing limit; approved revision survives edits; hidden/archive exclusion; deterministic ordering; exclusive review, stale version and contradictory-decision races |
| PropertyRequests / Brokerage | Private assigned records; concurrent three-open-request limit; same-seeker merge; first-offer timing from acceptance; eligible matching; daily notification cap; immutable brokerage consent; valid lead/deal transitions and offline commission collection |
| Services / Notifications / Content | Assigned support access; state-change delivery; marketing opt-out; preview/send recipient parity; retry deduplication; scheduled banner bounds, translations, files and links; legacy regression fixtures when supplied |
| Analytics / Settings | Accepted-request counting; distinct registered/verified/trial/paid offices; event deduplication; effective-dated FX and exact monetary values; typed validation and sensitive-change audit |
| Payments (D2 integrations) | Official provider sandbox/signatures; replay and idempotency; amount/currency/FX snapshots; unique provider references; server-verified activation; receipt deduplication; failure/reconciliation paths |
| Investments / office portal (D3) | Approved revisions/progress; mandatory disclaimer; no investment money collection; organization scoping; interested-person privacy; authorized logged exports |

## Database, reliability and performance gates

SQLite is appropriate for Foundation boot and isolated logic tests. It does not prove MySQL row locking, isolation, indexes, decimal behavior, foreign-key details, or concurrent quota/payment/review correctness. Before these features are accepted, run integration and concurrent-process tests on a dedicated **MySQL 8.4 LTS** test database with realistic schemas. MariaDB 10.4 is not equivalent evidence. Use unique isolated test databases and never destructive migrations on the existing local database.

NFR-REL-03 requires idempotent scheduled work and notification deduplication under retries; test crash/retry windows and database uniqueness, not only queue fake assertions. NFR-SEC-06 requires at least one year of immutable audit retention; test application behavior and separately verify database privileges/backup controls. NFR-REL-01 needs real backup restoration drills.

NFR-PERF-02 requires p95 API response time at most 1.5 seconds under defined normal operation; NFR-PERF-03 requires pagination. NFR-PERF-01 concerns processed image sizes and NFR-PERF-04 cached home performance on 3G. Before claiming these targets, record hardware, database and dataset sizes, endpoint mix, concurrency, network profile, warm/cold cache, sample count and p50/p95/p99/error results. Check eager loading and query plans on the actual search filters and ordering. Foundation suite runtime is not production latency evidence. NFR-REL-02's 99.5% monthly availability requires deployed monitoring over time.

OTP provider delivery, TOTP recovery, Redis distributed locks, S3 access, push providers, payment sandboxes, load tests, security penetration testing and restore drills remain pending their implementation stages. No test result at this checkpoint implies these integrations are operational.
