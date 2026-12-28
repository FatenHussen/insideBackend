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
| `PACKAGE_VERSION_NOT_DRAFT` | 409 | Editing or publishing a package version that is not a draft |
| `PROMOTION_NOT_CANCELLABLE` | 409 | Cancelling a promotion that has already ended or been cancelled |
| `CUSTOMER_NOT_ACTIVE` | 409 | Identity: suspending a customer account that is not active |
| `CUSTOMER_NOT_SUSPENDED` | 409 | Identity: reactivating an account that is not suspended, including one pending deletion |
| `PHONE_ALREADY_REGISTERED` | 409 | Identity: register OTP requested or verified for a phone that already has an account; the app must switch to login |
| `PHONE_NOT_REGISTERED` | 404 | Identity: login OTP requested or verified for a phone with no account; the app must register first |
| `OTP_CODE_INCORRECT` | 422 | Identity: the OTP is wrong for a live challenge; `details.attempts_remaining`, `details.attempt_limit` |
| `OTP_LOCKED` | 429 | Identity: too many wrong codes; `details.retry_after_seconds`, `locked_until`, `attempt_limit`; `Retry-After` |
| `ACCOUNT_SUSPENDED` | 403 | Identity: suspended customer, refused before an SMS is sent; `details.suspended_at`, `user_message` (staff internal `reason` is never returned) |
| `ACCOUNT_DELETION_PENDING` | 403 | Identity: the account is being deleted; the phone stays reserved until `identity:release-deleted-phones` |
| `ORGANIZATION_ALREADY_REGISTERED` | 409 | Organizations: the customer already owns an office |
| `ORGANIZATION_DOCUMENTS_MISSING` | 422 | Organizations: submitting without every required document; `details.missing` lists the codes |
| `ORGANIZATION_DOCUMENT_TYPE_UNKNOWN` | 422 | Organizations: the uploaded document type is not an active requirement for this account |
| `ORGANIZATION_NOT_EDITABLE` | 409 | Organizations: changing the profile, evidence or submission while verification is pending or approved; `details.verification_status` |
| `VERIFICATION_ALREADY_DECIDED` | 409 | Organizations: deciding a verification request that is not pending |
| `VERIFICATION_PROFILE_CHANGED` | 409 | Organizations: the office profile changed after the request was submitted |
| `ORGANIZATION_NOT_ACTIVE` | 409 | Organizations: suspending an office that is not active |
| `ORGANIZATION_NOT_SUSPENDED` | 409 | Organizations: reactivating an office that is not suspended |
| `CAPABILITY_DOCUMENTS_MISSING` | 422 | Organizations: Upload every required document before submitting. |
| `CAPABILITY_DOCUMENT_TYPE_UNKNOWN` | 422 | Organizations: This document is not required for the selected capability. |
| `CAPABILITY_NOT_ACTIVE` | 403 | Investments: An active verified account of this type is required. |
| `CAPABILITY_NOT_EDITABLE` | 409 | Organizations: This capability cannot be changed in its current state. |
| `CAPABILITY_NOT_REQUESTED` | 409 | Organizations: Request this capability for the organization first. |
| `CAPABILITY_REQUEST_ALREADY_DECIDED` | 409 | Organizations: This capability request has already been decided. |
| `COLLECTION_CLOSES_AFTER_INVESTMENT_START` | 422 | Investments: Collection must close on or before the investment start date. |
| `DISCLAIMER_NOT_PUBLISHED` | 409 | Investments: The investment disclaimer has not been published yet. |
| `DISCLAIMER_VERSION_MISMATCH` | 422 | Investments: Read and acknowledge the current disclaimer to register interest. |
| `DOCUMENT_REQUIREMENT_EXISTS` | 409 | Organizations: A requirement with this code already exists for the type. |
| `FUNDS_RETURN_BEFORE_INVESTMENT_START` | 422 | Investments: The funds return date must be after the investment start date. |
| `INVALID_MEDIA` | 422 | Investments: The file could not be processed. |
| `LISTING_ALREADY_REQUESTED` | 409 | Subscriptions: This listing was already selected for publication this month. |
| `LISTING_NOT_PUBLISHABLE` | 422 | Subscriptions: Only published listings of this office can be selected. |
| `MEDIA_LIMIT_REACHED` | 422 | Investments: The maximum number of files has been reached. |
| `MINIMUM_PARTICIPATION_EXCEEDS_COST` | 422 | Investments: The minimum participation cannot exceed the full cost. |
| `NOT_AN_INSIDE_DRAFT` | 409 | Investments: Only an INSIDE draft can be published directly by INSIDE. |
| `OPPORTUNITY_CLOSED` | 409 | Investments: Registration of interest for this opportunity has closed. |
| `OPPORTUNITY_NOT_EDITABLE` | 409 | Investments: This opportunity cannot be changed in its current state. |
| `ORGANIZATION_SUSPENDED` | 403 | Organizations: The organization account is suspended. |
| `PROGRESS_DECREASE_NOT_CONFIRMED` | 422 | Investments: The new percentage is lower than the current one; confirm the decrease and give a reason. |
| `PROGRESS_UPDATE_PENDING` | 409 | Investments: A progress update for this project is already waiting for review. |
| `PROJECT_INCOMPLETE` | 422 | Investments: The project is missing required information. |
| `PROJECT_NOT_EDITABLE` | 409 | Investments: This project cannot be changed in its current state. |
| `PROJECT_NOT_PUBLISHED` | 409 | Investments: Progress can be updated only on a published project. |
| `PROJECT_UNITS_REQUIRED` | 422 | Investments: Add at least one unit before submitting the project. |
| `REVIEW_ALREADY_DECIDED` | 409 | Investments: This item has already been decided. |
| `REVIEW_DECISION_NOT_ALLOWED` | 422 | Investments: A progress update can only be approved or rejected. |
| `REVIEW_LOCKED_BY_ANOTHER_REVIEWER` | 409 | Investments: Another reviewer is working on this item. |
| `SOCIAL_PUBLICATION_INVALID_TRANSITION` | 409 | Subscriptions: This publication request cannot change to that state. |
| `DEAL_NOT_ALLOWED_AT_STAGE` | 409 | Brokerage: a deal can be recorded only at the negotiation stage |
| `INQUIRY_INVALID_STAGE_TRANSITION` | 409 | Brokerage: skipped, backwards, repeated stage, or closing without a reason |
| `SERVICE_REQUEST_INVALID_TRANSITION` | 409 | Services: the status move is not allowed from the current status |
| `ASSIGNEE_NOT_ELIGIBLE` | 422 | PropertyRequests: The selected staff member cannot work on property requests. |
| `CAMPAIGN_NOT_CANCELLABLE` | 409 | Notifications: A campaign that is sending or sent cannot be cancelled. |
| `CAMPAIGN_NOT_DRAFT` | 409 | Notifications: Only a draft campaign can be edited or sent. |
| `COMMISSION_ALREADY_COLLECTED` | 409 | Brokerage: This commission is already marked as collected. |
| `COMMISSION_ALREADY_RECORDED` | 409 | Brokerage: A commission has already been recorded for this deal; correct it through the adjustment instead. |
| `COMMISSION_BELOW_COLLECTED` | 422 | Brokerage: The corrected amount must be more than zero and not below what has already been collected (`details.collected_amount`). |
| `COLLECTION_EXCEEDS_BALANCE` | 422 | Brokerage: The collected amount must be more than zero and not exceed the remaining balance (`details.remaining_amount`). |
| `COLLECTION_ALREADY_REVERSED` | 409 | Brokerage: This collection has already been reversed. |
| `ACTIVE_SUBSCRIPTION_REQUIRED` | 409 | Subscriptions: Promotion needs an active package for the office. |
| `PROMOTION_OPTION_UNKNOWN` | 422 | Subscriptions: This promotion placement and duration is not offered. |
| `PROMOTION_TARGET_NOT_PROMOTABLE` | 409 | Subscriptions: Only the office page or one of its listings visible to the public can be promoted. |
| `PROMOTION_SLOT_UNAVAILABLE` | 409 | Subscriptions: This placement is full for the chosen dates (`details.earliest_starts_at`, null when nothing fits within a year). |
| `COMMISSION_NOT_RECORDED` | 409 | Brokerage: No commission has been recorded for this inquiry. |
| `COMMISSION_REQUIRES_DEAL` | 409 | Brokerage: Record the deal before its commission. |
| `DEAL_ALREADY_RECORDED` | 409 | Brokerage: A deal has already been recorded for this inquiry. |
| `DUPLICATE_ALREADY_DECIDED` | 409 | Moderation: This duplicate candidate has already been decided. |
| `IMAGE_LIMIT_REACHED` | 422 | Listings: A listing may have at most 20 images. |
| `INQUIRY_ASSIGNEE_INELIGIBLE` | 422 | Brokerage: The selected staff member is not active or cannot follow up inquiries. |
| `INQUIRY_CLOSED` | 409 | Brokerage: This inquiry is closed and can no longer change. |
| `INQUIRY_DEAL_REQUIRES_RECORD` | 409 | Brokerage: Move an inquiry to the deal stage by recording the deal. |
| `INQUIRY_LISTING_NOT_BROKERED` | 422 | Brokerage: Only listings published by an owner through INSIDE accept inquiries; contact the office directly. |
| `INQUIRY_NOT_RECORDED` | 409 | Brokerage: The inquiry could not be recorded. Retry the request. |
| `INQUIRY_OWN_LISTING` | 422 | Brokerage: You cannot inquire about your own listing. |
| `INVALID_IMAGE` | 422 | Listings: The image could not be processed. |
| `INVALID_LISTING_TRANSITION` | 409 | Listings: This action is not allowed in the listing's current state. |
| `INVALID_REQUEST_TRANSITION` | 409 | PropertyRequests: This action is not allowed in the request's current status. |
| `LISTING_ALREADY_FEATURED` | 409 | Listings: This listing already has an active or scheduled featuring. |
| `LISTING_INCOMPLETE` | 422 | Listings: The listing is missing required information. |
| `LISTING_LIMIT_REACHED` | 409 | Listings: You already have the maximum number of active listings. Convert to an office account to publish more. |
| `LISTING_NOT_EDITABLE` | 409 | Listings: This listing cannot be edited in its current state. |
| `LISTING_NOT_FEATURABLE` | 409 | Listings: Only a published office listing can be featured from package credit. |
| `LISTING_NOT_OFFERABLE` | 422 | PropertyRequests: One or more selected properties are not publicly available. |
| `LISTING_NOT_REPORTABLE` | 404 | Moderation: Only a published listing can be reported. |
| `MERGE_DIFFERENT_SEEKER` | 422 | PropertyRequests: Only requests of the same seeker can be merged. |
| `MERGE_SAME_REQUEST` | 422 | PropertyRequests: A request cannot be merged into itself. |
| `MERGE_SOURCE_NOT_PENDING` | 409 | PropertyRequests: Only a request still pending review can be merged as a duplicate. |
| `MERGE_TARGET_NOT_OPEN` | 409 | PropertyRequests: The target request is closed or rejected. |
| `NO_AVAILABILITY_QUESTION` | 409 | Listings: There is no availability question to answer for this listing. |
| `NO_PENDING_CONTINUATION_QUESTION` | 409 | PropertyRequests: There is no pending "still searching?" question for this request. |
| `OFFERS_NOT_ALLOWED` | 409 | PropertyRequests: Offers can be sent only for an accepted open request. |
| `OFFER_ALREADY_ANSWERED` | 409 | PropertyRequests: This offer already has a different response. |
| `OFFER_UNAVAILABLE` | 409 | PropertyRequests: This property is no longer available. |
| `OFFICE_NOT_ENTITLED` | 409 | Listings: The office needs to be verified and to hold an active package or trial to publish. |
| `OPEN_REQUEST_LIMIT_REACHED` | 409 | PropertyRequests: You already have 3 open requests. Close one of them from "My requests" to send a new one. |
| `REPORT_ALREADY_RESOLVED` | 409 | Moderation: This report has already been resolved. |
| `REQUEST_NOT_EDITABLE` | 409 | PropertyRequests: A closed or rejected request can no longer be edited. |
| `REVIEW_CLAIM_REQUIRED` | 409 | Moderation: Open (claim) the item before deciding; your claim may have expired. |
| `REVIEW_TASK_CLOSED` | 409 | Moderation: This item has already been decided or is no longer current. |
| `REVIEW_TASK_LOCKED` | 409 | Moderation: Another reviewer is working on this item. |
| `REVISION_ALREADY_PENDING` | 409 | Listings: An edit of this listing is already waiting for review. |
| `SERVICE_REQUEST_ALREADY_ASSIGNED` | 409 | Services: The service request is already assigned to a staff member. |
| `SERVICE_REQUEST_CLAIM_REQUIRED` | 409 | Services: Claim the service request before acting on it. |
| `SERVICE_REQUEST_CLOSED` | 409 | Services: The service request is already executed or cancelled. |
| `SERVICE_REQUEST_INVALID_ASSIGNEE` | 422 | Services: The selected staff member cannot handle service requests. |
| `SERVICE_REQUEST_NOT_CANCELLABLE` | 409 | Services: An executed or already cancelled service request cannot be cancelled. |
| `SERVICE_TYPE_IN_USE` | 409 | Services: A service type with requests cannot be deleted; deactivate it instead. |
| `STALE_REVISION` | 409 | Listings: The listing changed since this revision was submitted. |
| `TERMS_VERSION_MISMATCH` | 422 | Listings: Accept the current version of the brokerage terms to submit. |
| `UNKNOWN_REJECTION_REASON` | 422 | Moderation: Choose an active rejection reason. |
| `PAYMENT_GATEWAY_UNAVAILABLE` | 503 | Payments: the payment method has no working gateway driver yet (GAP-012); nothing is recorded; `details.method` |
| `PAYMENT_METHOD_NOT_ENABLED` | 422 | Payments: the payment method is not enabled; `details.method` |
| `PACKAGE_CHANGE_NOT_PAYABLE` | 422 | Payments: a lower package is scheduled for renewal without payment (BR-30) |
| `PAYMENT_NOTHING_TO_PAY` | 422 | Payments: the price after discount is zero |
| `EXCHANGE_RATE_MISSING` | 422 | Payments: no exchange rate converts the price to the gateway currency; `details.from`, `details.to` |
| `RENEWAL_ALREADY_SCHEDULED` | 409 | Payments / Subscriptions: the next period of the package is already paid |
| `OFFICE_REQUIRED` | 403 | Payments: only an active, verified office owner can buy a package |
| `FEATURING_OPTION_UNKNOWN` | 422 | Payments: the featuring duration is not offered; `details.days` |
| `PAYMENT_ALREADY_PENDING` | 409 | Payments: a checkout for the same purchase is still open; `details.payment_id` |
| `PAYMENT_NOT_PENDING` | 409 | Payments: cancelling a payment that is no longer waiting for the gateway |
| `PAYMENT_NOT_FULFILLABLE` | 409 | Payments: retrying the fulfilment of a payment that is not succeeded or already applied |
| `PAYMENT_CALLBACK_INVALID` | 400 | Payments: a gateway notification that cannot be authenticated |
| `FEATURING_PAID_NOT_CANCELLABLE` | 409 | Listings: a bought featuring is not refunded, so it cannot be cancelled |
| `STAFF_INVITATION_INVALID` | 422 | Identity: unknown, used or revoked invitation token, or the account is no longer invited |
| `STAFF_INVITATION_EXPIRED` | 422 | Identity: the invitation link expired; ask for a new one |
| `STAFF_INVITATION_NOT_PENDING` | 409 | Identity: resending an invitation to an account that is not invited |

## React Dashboard connection and CORS

`CORS_ALLOWED_ORIGINS` is an explicit comma-separated origin allowlist. Local defaults are `http://localhost:5173,http://127.0.0.1:5173`; set the actual deployed dashboard origin before deployment. CORS applies to `api/*` and does not allow credentials: staff and customers authenticate with bearer tokens only, so no cookie or CSRF header is accepted. It exposes `X-Request-ID`, `Content-Disposition` (download file names), `Retry-After` (429 waits), `X-Export-Row-Count` and `X-Export-Truncated` (CSV exports). Wildcard origins are not configured. CORS controls browser access; it is not authorization.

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
