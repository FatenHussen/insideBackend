# Security design and checkpoint

Foundation checkpoint: 2026-11-25. Source requirements are INS-SRS-001 v1.0, INS-UCS-002 v1.0, the supplied INS-ROL-101–107 documents, and the user's implementation specification. Document prose is requirements evidence; executable instructions are governed by the user's request and repository guidance. No business authentication or authorization endpoint is complete at this checkpoint.

## Implemented Foundation controls

- The public health response contains only liveness status, service identifier, API version and a UUID correlation ID. It needs no session, database, Redis or storage service.
- API exception responses have a stable JSON envelope and safe generic messages. Even in local debug mode, the API response omits traces, SQL, credentials, tokens and internal exception messages. Field validation messages remain visible; future validators must not interpolate secrets into their messages.
- Correlation headers accept UUIDs only. Untrusted arbitrary header text is replaced, and request logging context is cleared after each request.
- CORS uses an explicit configurable origin allowlist. Credentialed wildcard origins are absent. CORS never substitutes for authorization.
- Laravel's existing web middleware retains CSRF protection. No staff login or administrative business routes are enabled. Sanctum is installed without activating staff session authentication or exposing token issuance.
- Dependencies are locked with Composer, installed with TLS verification, and checked for advisories. No embedded credentials or runtime integration secrets are added.

These controls are infrastructure preparation, not evidence of completed MFA, RBAC, private-document access, audit immutability, or production hardening.

## Identity and access implementation gates

| Requirement | Required next-stage behavior | Required acceptance evidence |
| --- | --- | --- |
| FR-AUTH-02/03; NFR-SEC-04 | E.164 phone login, secure hashed six-digit OTP, one-time consumption, phone/device/IP limits and configured lockout | Replay, expiry, resend, concurrent consumption, throttling and enumeration tests |
| FR-AUTH-09; UC-48; NFR-SEC-05 | Separate `StaffUser`, password hashing, mandatory second factor, temporary failed-login lockout, configurable inactivity timeout | No administrative resource before MFA; logout/revocation and lockout tests |
| NFR-SEC-02; FR-ADM-12 | Spatie permissions under the staff guard plus policies, assignment scope and organization ownership | Permission matrix, horizontal/vertical escalation and cross-organization tests |
| NFR-SEC-03 | Seeker/owner phone numbers and organization documents excluded from public/mobile APIs; private documents require authorized temporary links | Resource leakage, guessed IDs, expired links and unauthorized document tests |
| NFR-PRV-02 | Masked staff views; independent reveal permission; every reveal recorded | Permission denial, field masking and audit entry assertions |
| NFR-SEC-06; BR-34 | Append-only administrative/access logs, redacted before/after values, retained at least one year | Denied mutation/deletion, secret redaction, sensitive-access and infrastructure grant review |
| FR-AUTH-07/08; NFR-PRV-01 | Published privacy policy and versioned consent; verified account deletion with approved anonymization/retention | Deletion confirmation, session/token revocation and approved retention tests |

TOTP is the engineering proposal for staff MFA, not an already integrated provider. Enrollment, encrypted secret storage, recovery, replay control, and authorized reset need explicit implementation and tests. A client bearer token must never authenticate the staff session guard. Assign permissions to operations and authorize records; a role label alone is insufficient.

The existing default `users` and `sessions` schema uses numeric identifiers. New UUID identity models, Sanctum tokenable IDs, Spatie model morph IDs and separate staff session ownership need an additive reviewed migration design before authentication is enabled; existing rows and migrations are preserved during Foundation.

## Data, files and audit boundaries

Use private S3-compatible storage for verification documents. Media processing must validate actual content, size and type, avoid serving uploaded executable content, and generate listing variants asynchronously. Document access and phone reveals must authorize the current actor and record before releasing data. Business modules own their data; cross-module access uses documented application contracts or events.

Never log OTPs, passwords, MFA secrets, recovery codes, bearer tokens, signed URLs or raw request bodies containing personal data. Correlation middleware does not provide complete audit logging. Audit records should include actor, action, target, timestamp, request ID and approved reason, with redacted changes. Future audit writes should use a restricted database identity; application roles must lack UPDATE/DELETE privileges on audit storage, with retention-controlled backups or an immutable external copy as an additional infrastructure layer. These grants and storage controls require production verification.

Financial amounts use exact decimals and ISO currency codes; transaction state changes, quota use and moderation decisions need database transactions and concurrency tests. Redis locks do not replace database constraints or transactions. Payment integrations, signed webhooks, receipts and idempotency remain D2; no gateway protocol is invented. Investment fund collection and financial wallets remain outside scope.

## Production release requirements

NFR-SEC-01 requires TLS on every external connection. Before production, configure a trusted ingress/proxy, HTTPS-only cookies, correct session and CORS domains, `APP_DEBUG=false`, restricted database/storage access, secrets outside repository and public settings, queue failure alerts, and tested backups. NFR-REL-01 requires daily database/image backups with periodic restore tests; NFR-REL-02 requires measured monthly availability of at least 99.5%. Neither is established by a passing liveness response.

Use OWASP ASVS and OWASP API Security Top 10 as engineering review frameworks, with the adopted versions and controls recorded during the hardening phase. Foundation does not claim compliance certification, a completed penetration test, or production readiness. Outstanding policy/provider decisions and document conflicts are tracked in [REQUIREMENTS_GAPS.md](REQUIREMENTS_GAPS.md).
