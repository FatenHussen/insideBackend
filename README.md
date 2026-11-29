# INSIDE Backend

Laravel 13 API backend for the INSIDE real estate platform. Current delivery: **Phase 02 review checkpoint**, adding dynamic Catalog, office Organizations verification/private documents, and historical exchange rates to the Phase 01 IAM baseline.

```powershell
composer install
php artisan serve --host=127.0.0.1 --port=8000
```

For a fresh checkout, copy `.env.example` to `.env` only if `.env` is absent, then run `php artisan key:generate`. Do not replace an existing application key or database. See [development setup](docs/DEVELOPMENT_SETUP.md).

Public liveness endpoint: `GET http://127.0.0.1:8000/api/v1/health`. It does not check infrastructure readiness. React origins are configured through `CORS_ALLOWED_ORIGINS`.

```powershell
composer test
composer analyse
composer validate --strict
composer format
```

Start with [architecture](docs/ARCHITECTURE.md), the [module registry](docs/MODULE_REGISTRY.md), [API contract](docs/openapi.yaml), [requirements gaps](docs/REQUIREMENTS_GAPS.md), and [implementation roadmap](docs/IMPLEMENTATION_ROADMAP.md). The Arabic [Foundation report](docs/FOUNDATION_REPORT.md) records changes and validation.

Full Identity, staff MFA/RBAC, listing workflows, payments, and investments are pending their delivery phases. This checkpoint does not assert production readiness or measured SLA compliance.
