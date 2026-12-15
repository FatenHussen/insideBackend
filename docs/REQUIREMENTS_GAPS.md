# Requirements gap register

Baseline reviewed on 2026-11-25: INS-SRS-001 v1.0, INS-UCS-002 v1.0 and INS-ROL-101–107 v1.0, all November 2026, together with the user-provided engineering specification. The source documents state **for review and approval**; this review does not assert signed business acceptance.

## Source inventory

| Source | Available file | Review scope |
| --- | --- | --- |
| INS-SRS-001 | C:/Users/FATEN/Desktop/Inside_01_SRS.docx | FR/BR/NFR text, logical entities, permission/notification matrices, verification and delivery appendices |
| INS-UCS-002 | C:/Users/FATEN/Desktop/Inside_02_UseCase_Specification.docx | 55 use cases, main/alternative/exception paths and trace matrix |
| INS-ROL-101 | C:/Users/FATEN/Desktop/Inside_R01_Seeker.docx | Visitor/seeker boundaries and acceptance scenarios |
| INS-ROL-102 | C:/Users/FATEN/Desktop/Inside_R02_Property_Owner.docx | Owner identity/privacy, quotas, terms and scenarios |
| INS-ROL-103 | C:/Users/FATEN/Desktop/Inside_R03_Real_Estate_Office.docx | Office/trial/subscription phase boundaries and exclusions |
| INS-ROL-104 | C:/Users/FATEN/Desktop/Inside_R04_Property_Developer.docx | D3 developer verification, units, progress and exclusions |
| INS-ROL-105 | C:/Users/FATEN/Desktop/Inside_R05_Investment_Company.docx | D3 investment publication; company cannot directly inspect interested persons |
| INS-ROL-106 | C:/Users/FATEN/Desktop/Inside_R06_Administrator.docx | Administration authority and immutable audit/terms restrictions |
| INS-ROL-107 | C:/Users/FATEN/Desktop/Inside_R07_Reviewer.docx | Review/verification, locked items, denial of personal-number reveal |
| INS-ROL-108–110 | Not provided | Follow-up/support/sales use SRS §3.9 and UCS workflows as the authorized fallback |
| INS-DGM-003; underlying PRD; previous implementation | Not provided | Dedicated design package, signed precedence and legacy regression evidence remain unavailable |

DOCX paragraph/table text was extracted locally through ZIP/XML without uploading the documents. Repeated FR/UCS text in role files was compared with the primary sources and role-specific limits reviewed. Embedded diagram artwork has not been certified as a complete executable state model; Foundation does not implement business states. The other three old pasted attachments concern a different storefront project and are excluded.

## Open issues and gates

| ID | Evidence or ambiguity | Consequence | Resolution and gate |
| --- | --- | --- | --- |
| GAP-001 | SRS/UCS/roles available but marked for review/approval; PRD and INS-DGM-003 absent | Versioned acceptance baseline is not signed; visual state diagrams need reconciliation before business code | Keep provided documents as source baseline; obtain commercial decisions for conflicts before affected implementation, without blocking Foundation |
| GAP-002 | Dedicated INS-ROL-108,109,110 absent | Detailed follow-up/support/sales edge cases and delegation rules may be incomplete | Use SRS §3.9 and UC-37–39/42/44/50; record missing detail and confirm before role-specific acceptance |
| GAP-003 | FR-REQ-02 acceptance 1 defines open as every state except closed/rejected; UC-37 alternative 2 closes duplicate as merged | A single status enum could count a merged record as still open or inflate accepted-request KPI | Resolved in Phase 04 (engineering decision, pending business confirmation): merged is status `closed` with `closure_reason=merged` and `merged_into_id`; only a pending-review duplicate of the same seeker can be merged, so it is excluded from the open limit and can never emit `request.accepted`; both timelines keep merged_into/merged_from entries |
| GAP-004 | SRS logical User.accountType is a single enum; BR-36 and UC-30 allow developer and investment accounts together | A naive account-type field would create duplicate personal identities or block valid dual capability | Engineering specification requires one personal identity with linked organization capabilities; proposed representation is documented in DATABASE_DESIGN, final mapping reviewed before Identity/Organizations migrations |
| GAP-005 | Skeleton users.id and sessions.user_id are integers; target logical model uses UUID | Existing phone association cannot be inferred from legacy email identities | Phase 01 uses additive UUID identity_users and staff_users/staff_sessions while preserving legacy users/sessions; see PHASE01_MIGRATION_STRATEGY. Test actual Sanctum/Spatie/session roundtrips; any future legacy import needs verified phone mapping |
| GAP-006 | Phase 01 preflight verified live XAMPP MariaDB 10.4.32 at localhost:3308; target remains MySQL 8.4 LTS | Local MariaDB integration can verify real SQL/triggers/locks, but does not certify target-version behavior | Configure project-scoped inside_db user and isolated inside_db_test as requested; record real test evidence in Phase 01 report; retain MySQL 8.4 acceptance gate |
| GAP-007 | Redis service/topology/failover not established | Distributed locks and queues not production-validated | Database cache/queues remain local defaults; validate Redis before deployment |
| GAP-008 | SMS/push providers, S3 endpoint/credentials and private document operational policy unavailable | No real delivery/storage integration can be claimed | Use contracts when needed; official sandbox integration in relevant phase; never expose OTP in responses/logs. SMS: a configuration-only operator HTTP gateway adapter (`SMS_DRIVER=http`, `identity.sms.http`) is ready for Syriatel/MTN Syria; no public operator API document exists, so it stays `unavailable` until the signed operator document provides the endpoint, parameter names, sender ID and success marker. Push remains unconfigured |
| GAP-009 | FR-AUTH-09 defines MFA/lockout/inactivity without all numeric defaults; Phase 01 explicitly authorizes TOTP and a documented recovery strategy | Production enrollment/recovery procedure and operator values need review | Authentication settings defaults/ranges are now explicit engineering decisions in AUTHENTICATION_SETTINGS. TOTP/recovery behavior and tests belong in staff flow docs; no MFA-disable setting exists |
| GAP-010 | Verification document types are configurable under FR-INV-01; jurisdiction-specific registration rules are not supplied | Duplicate commercial identity/trial prevention depends on canonical registration | Phase 02 conservatively trims/collapses whitespace and case-folds before a unique SHA-256 lookup while retaining the encrypted official value and punctuation. Approve jurisdiction/check-digit rules and requirement catalog before D3/Subscriptions; do not silently strip official punctuation |
| GAP-011 | BR-30/UC-26 require remaining-period price difference but exact rounding, effective FX and discount interaction are unspecified | Financial arithmetic cannot be finalized by choosing an arbitrary formula | Approve monetary precision/rounding and price-adjustment policy before D2 billing |
| GAP-012 | SRS FR-PAY-02 lists Paymera in D2; engineering specification makes integration conditional on confirmed support | Provider availability/scope unresolved; no official gateway protocol or sandbox credentials supplied | Retain D2 requirement, mark integration blocked on provider support/docs; do not silently remove Paymera or fabricate APIs/signatures |
| GAP-013 | FR-ADM-15/UC-52 are classified existing; no legacy implementation/contracts/fixtures in this Laravel skeleton | Cannot certify prior banner/user-management/mass-message parity | Obtain old fixtures/behavior baseline and run regression acceptance before Content completion |
| GAP-014 | FR-AUTH-07 specifies irreversible deletion, request closure, listing archive, device removal and anonymized financial history, but privacy deletion period/legal holds unspecified | Timing and retained-data schema cannot be finalized | Obtain published policy and per-entity retention matrix; audit remains at least one year (NFR-SEC-06) |
| GAP-015 | NFR-PERF-02 says normal-operation p95 ≤1.5s, but workload/data volume are not quantified | No substantiated production performance/availability claim | Agree load profile and monitoring; health is liveness only, not proof of DB/Redis readiness or 99.5% availability |
| GAP-016 | React Dashboard origin, host and cookie domain unspecified | Credentialed CORS/CSRF settings cannot be finalized | Configure explicit origins by environment; validate TLS/cookies during staff phase; no wildcard origins with credentials |
| GAP-017 | Git executable exists but inspected application is not a Git repository | No original diff/commit baseline can be asserted | Preserve files/data and report changed paths; repository initialization is separate; no push/deployment |
| GAP-018 | Staff assignment rules are present, but exact exceptions and delegation authority are not exhaustive in available role docs | Resource-level authorization could overgrant unassigned records | Apply documented grants plus deny-by-default policies; resolve record-scope exceptions before AccessControl acceptance |

## Resolved reading distinctions

- FR-LST-09 explicitly splits **D1 office package-credit featuring** from **D2 owner paid featuring**; its D1 heading does not authorize online owner payments early.
- FR-OFC-09 paid promoted placements and FR-OFC-10 office web portal remain D3. D1 manual promotion under FR-ADM-07 is a separate authorized workflow.
- FR-PAY-05 removal of old payment methods is D1 even though gateway integrations are D2.
- FR-ADM-15 remains classified existing rather than being silently relabeled D1.
- FR-LST-08 defines active individual listings as pending review plus published; FR-LST-03 excludes archived/hidden office listings from quota.
- Appendix C and INS-ROL-103 exclude multi-employee office accounts, per-listing office analytics, maps, chat, interior-design services, investment fund collection, cash representatives and electronic additional-service collection.
- UC-15 adds a seven-day no-response mark for an inactive property request; it is separate from the seven-day office listing availability rule.

Open issues block their specific commercial acceptance decisions. They do not prevent reversible Foundation configuration, the Identity shell, documentation or public liveness.
