# API conventions

Phase 01 IAM checkpoint, 2026-11-25. Versioned customer identity and staff administration operations are listed in [PHASE01_API_CONTRACT.md](PHASE01_API_CONTRACT.md); the shared response schemas remain machine-readable in [openapi.yaml](openapi.yaml). `/up` is Laravel's framework health route and remains outside the versioned API contract.

## Routes and authentication boundaries

| Prefix | Intended audience | Authentication | Foundation status |
| --- | --- | --- | --- |
| `/api/v1/health` | Dashboard / monitoring clients | None | Implemented |
| `/api/v1/public/*` | Public search and content | Public reads; identity for personal actions | No routes |
| `/api/v1/mobile/*` | Native Flutter clients | Sanctum bearer tokens | No routes or token issuance |
| `/api/v1/admin/*` | INSIDE staff dashboard | Separate staff session, CSRF, completed MFA, permissions and record scope | No routes or staff authentication |
| `/api/v1/office/*` | Office portal | Independent organization-scoped authorization | D3; no routes |

Route names follow `api.v1.<audience>.<resource>.<action>`, with `api.v1.health` for the shared probe. Future module route providers use the configured version and audience groups. A module may not expose generated example CRUD routes. Unimplemented paths return 404.

## Health contract

`GET /api/v1/health`, without authentication or request body, returns HTTP 200:

```json
{
  "success": true,
  "data": {"status": "ok", "service": "inside-backend", "api_version": "v1"},
  "meta": {"request_id": "6a54a72e-845b-4e90-880a-d9bd4b275441"}
}
```

The endpoint reports application liveness only. It does not query a database, cache, queue, storage service, or session, and makes no readiness, dependency-health, availability-SLA, or performance claim. It sends `Cache-Control: no-store` and no session cookie. It does not disclose software versions, environment, credentials, or database details. GET automatically supports HTTP HEAD through Laravel; POST returns 405 with `Allow`.

## Correlation

Send an optional UUID in `X-Request-ID`. A valid supplied UUID is normalized to lowercase; missing or invalid input is replaced with a generated UUID. The response header matches `meta.request_id` on success or `error.request_id` on failure. Clients should retain this identifier for support reports. It is a correlation value, never an authentication credential or idempotency key. The middleware adds it to Laravel's request logging context and clears that context when the request completes.

## Responses and errors

Success responses use `{success:true,data:{...},meta:{request_id:...}}`. Future lists may use an array in `data` with documented pagination metadata when implemented; the current helper serves object responses. Errors for `/api` and `/api/*` are JSON even when `Accept: text/html` is sent:

```json
{
  "success": false,
  "error": {
    "code": "VALIDATION_ERROR",
    "message": "Validation failed",
    "details": {"phone": ["The phone field is required."]},
    "request_id": "6a54a72e-845b-4e90-880a-d9bd4b275441"
  }
}
```

| HTTP status | Stable code |
| --- | --- |
| 400 | `BAD_REQUEST` |
| 401 | `UNAUTHENTICATED` |
| 403 | `FORBIDDEN` |
| 404 | `NOT_FOUND` |
| 405 | `METHOD_NOT_ALLOWED` |
| 419 | `CSRF_TOKEN_MISMATCH` |
| 422 | `VALIDATION_ERROR` |
| 429 | `RATE_LIMITED` |
| 503 | `SERVICE_UNAVAILABLE` |
| Other 5xx | `INTERNAL_ERROR` |
| Other HTTP error | `HTTP_ERROR` |

`details` is an object, including `{}` when empty; validation failures contain field-to-message arrays. Error messages are generic, and the API does not return exception traces, SQL, paths, secrets, or raw internal exception messages, including when local debug is enabled. `Allow`, `Retry-After`, and `WWW-Authenticate` are preserved when provided by the original HTTP response. Future business exceptions require documented stable codes and safe messages before exposure. The Foundation tests invoke exception scenarios through test-only routes; these are absent from production routing.

## Business rule codes

A domain rule violation implements `App\Shared\Contracts\BusinessRuleViolation`, which carries a stable code, an operator-safe message and its HTTP status. `ApiExceptionResponse` renders it through the same envelope instead of collapsing it into `INTERNAL_ERROR`, so these codes are part of the contract and clients may branch on them.

| Code | Status | Raised when |
| --- | --- | --- |
| `TERMS_VERSION_IMMUTABLE` | 409 | Editing a published or retired brokerage terms version (FR-ADM-11) |
| `TERMS_VERSION_NOT_DRAFT` | 409 | Publishing or deleting a version that is not a draft |
| `TERMS_VERSION_HAS_CONSENT` | 409 | Deleting a terms version that has been accepted (FR-ADM-11 AC-2) |
| `TERMS_VERSION_NOT_PUBLISHED` | 409 | Accepting terms when no version is published |
| `TERMS_VERSION_NUMBER_TAKEN` | 409 | A concurrent draft claimed the allocated version number; retry |
| `CONSENT_NOT_RECORDED` | 409 | Consent could not be persisted |
| `TRIAL_ALREADY_CLAIMED` | 409 | A trial was already used for that commercial registration (FR-OFC-02 AC-1) |
| `TRIAL_NOT_AVAILABLE` | 422 | The chosen package does not offer a trial |
| `ACTIVE_SUBSCRIPTION_EXISTS` | 409 | The office already has a scheduled or active subscription |
| `ORGANIZATION_NOT_VERIFIED` | 409 | A subscription was requested before office verification |
| `MISSING_COMMERCIAL_REGISTRATION` | 422 | The office has no canonical registration on record |
| `PACKAGE_VERSION_NOT_PUBLISHED` | 422 | Subscribing to a draft or retired package version |
| `SUBSCRIPTION_NOT_ACTIVE` | 409 | Consuming entitlement outside the active period |
| `ALLOWANCE_EXHAUSTED` | 409 | Featured credit or social quota is insufficient |
| `UNKNOWN_FEATURE` | 422 | The requested feature is not a package entitlement |
| `INVALID_QUANTITY` | 422 | A consumed quantity below one |

## React Dashboard connection and CORS

`CORS_ALLOWED_ORIGINS` is an explicit comma-separated origin allowlist. Local defaults are `http://localhost:5173,http://127.0.0.1:5173`; set the actual deployed dashboard origin before deployment. CORS applies to `api/*` and `sanctum/csrf-cookie`, allows credentials for the future staff session flow, and exposes `X-Request-ID`. Wildcard credentialed origins are not configured. CORS controls browser access; it is not authorization.

```javascript
const response = await fetch('http://127.0.0.1:8000/api/v1/health', {
  headers: { Accept: 'application/json' },
});
const payload = await response.json();
if (!response.ok || !payload.success) throw new Error(payload.error?.code ?? 'HTTP_ERROR');
console.log(payload.data.status, response.headers.get('X-Request-ID'));
```

Health needs no cookies. Future admin writes will need session cookies and CSRF protection once Identity is implemented. Installing Sanctum does not make a mobile token valid for administrative access.

## Contracts required for future operations

Before enabling each endpoint, document its authentication, granular permissions and record scope, request/response schemas, pagination limits, filter/sort allowlists, HTTP errors, state transitions, idempotency, and requirement references in OpenAPI 3.1. Use Form Requests, policies, safe resources, bounded eager-loaded queries, and UTC timestamps. Never expose seeker/owner phone numbers or organization verification documents through public/mobile resources (NFR-SEC-03); sensitive staff reveals require a separate audited permission (NFR-PRV-02).

Filters, sorting, pagination, idempotent writes, and business transitions are not implemented by the health operation. They must not be inferred from this Foundation contract.
