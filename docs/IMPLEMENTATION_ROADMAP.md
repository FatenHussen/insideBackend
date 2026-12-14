# Implementation roadmap and release gates

Source baseline: INS-SRS-001 v1.0 Appendix B/D, INS-UCS-002 v1.0, INS-ROL-101–107 and engineering specification §17/21. Engineering stages sequence implementation; D1/D2/D3 remain the source's delivery phases. Documents are marked for review/approval. Open commercial questions are tracked in REQUIREMENTS_GAPS rather than silently resolved in code.

## Current checkpoint: Foundation

Scope: inspect existing Laravel and preserve data; install compatible core packages; configure Nwidart, lean stubs/autoload/providers/test discovery; register all 18 modules while scaffolding only Identity; API v1 conventions, correlation/error envelopes, browser CORS configuration and documented GET /api/v1/health; automated checks; architecture, conceptual ERD, traceability and this roadmap.

Phase 02 completed the D1 Catalog and office-organization verification core plus effective-dated exchange rates.

Phase 03 completed stage 4: the M09 Brokerage terms slice (immutable numbered versions, owner consent register, deletion refused once accepted) and the M10 Subscriptions D1 core (packages with immutable versions, the once-per-commercial-registration trial with its launch-date start rule, manual activation with reason and duration, office-scoped special discounts, idempotent quota/credit consumption, and idempotent scheduled expiry plus deduplicated 7-day/1-day reminders). The verified badge is now entitlement-driven rather than hardcoded. Subscription pricing arithmetic stays blocked on GAP-011.

Phase 04 completed stages 5–9 for D1: M05 Listings write slice, M07 Moderation, M06 Search completion, M08 PropertyRequests, M09 Brokerage inquiries/deals/commissions, M12 Services, M14 Notifications, M15 Content banners and M16 Analytics, plus the FR-AUTH-07 deletion integrations (listings archive, request closure, device removal). Stage 10 (D2 Payments/online subscriptions/social publication) stays blocked on official provider documentation and credentials (GAP-012) and on GAP-011; stage 11 (D3 Investments, office portal, paid placement) is not exposed early. Stage 12 production hardening remains open.

Phase 05 added gated builds: D2 social publication (FR-OFC-08, the FR-ADM-13 queue) behind `inside.features.social_publication`, and D3 M13 Investments with the developer/investment-company capability flow (FR-INV-01..06, FR-ADM-14) behind `inside.features.investments`. Both gates default to closed, so their routes answer 404 and their dashboard sections stay hidden until the phase release gate is met. Payments (FR-PAY-01..04, the rest of FR-ADM-13) and paid promoted placement (FR-OFC-09) remain blocked on GAP-011/012; the office web portal (FR-OFC-10) reuses the mobile API and needs no separate backend.

**Stop here for Foundation review before full Identity.** A module registration or provider shell does not complete any business FR. No OTP sender, staff login, RBAC grant seed, business table, listing, subscription or payment endpoint is authorized as part of this checkpoint. Exact completed work/package versions/check results are recorded by the Foundation implementation report.

Review acceptance: application boots; Identity provider/autoload/module test is discovered; module generator has no unintended business/UI scaffolding; health contract matches actual response; errors carry request IDs; SQLite tests are isolated from current data; formatter/static analysis/tests pass; source-backed gaps/phases and next steps are reviewable. Redis and production SLA must not be claimed validated when unmeasured.

## Source delivery boundaries

| Delivery | Functional requirements from SRS Appendix B/D | Release gate |
| --- | --- | --- |
| D1 — Damascus pilot | FR-AUTH-01–09; FR-SRCH-01–10; FR-REQ-01–06; FR-LST-01–10; FR-OFC-01–06; FR-SRV-01–02; FR-ADM-01–12; FR-PAY-05; FR-NTF-01–06 | 62 FR families; accepted request/office funnel events measured from launch; security/privacy and scoped reliability acceptance |
| D2 — before first free trial ends | FR-OFC-07–08; FR-ADM-13; FR-PAY-01–04 | Seven FR families; verified online subscription/feature payment, reconciliation and social publication delivery |
| D3 — investment/projects/office tools | FR-OFC-09–10; FR-INV-01–06; FR-ADM-14 | Nine FR families; investment disclaimers/approval/privacy, office API isolation, paid promoted positions |
| Existing functionality | FR-ADM-15 / UC-52 | Preserve banner/customer administration/mass-message behavior; old implementation/fixtures absent, so regression parity remains a gap |

Subfeature split: FR-LST-09 has D1 office package-credit featuring and D2 owner paid featuring. FR-AUTH-04 may list account choices, but developer/company onboarding is D3 under UC-02/30. D1 manual promotion (FR-ADM-07) does not activate D3 self-service paid promoted placement (FR-OFC-09). FR-PAY-05 is D1 removal of legacy payment methods, not permission to enable gateways early.

## Engineering sequence

| Stage | Work package | Data/action/API deliverables | Verification and acceptance gate |
| --- | --- | --- | --- |
| 1 | Foundation | Shared API boundary; module configuration/registry; Identity shell; conceptual ERD and source traceability | Foundation checks and requested review checkpoint; **current scope ends here** |
| 2 | M01 Identity, M02 AccessControl, M17 Audit, M18 core Settings | Additive reviewed UUID migration plan; separate User/StaffUser/session guards; phone OTP actions/consent/device/token lifecycle; staff password/MFA; granular role/record policy; append-only audit; typed operational settings | OTP replay/expiry/phone-device-IP limits; staff/mobile isolation; MFA/CSRF/lockout/revocation; redaction and audit mutation denial. Resolve GAP-005/009/014/018. No real SMS claimed before official integration |
| 3 | M04 Catalog, M03 Organizations | Bilingual geography/type/purpose/attribute models + validation/filter contract; office owner/profile/canonical commercial registration/private evidence; verification application contract | Referenced catalog disable policy; dynamic type option tests; private URL expiry/access audit; office cannot publish before activation; duplicate registration; SRS §3.9 scopes |
| 4 | M09 Brokerage terms slice, M10 Subscriptions core | Immutable terms/owner consent; package versions/features; one-time trial/launch date; manual activation, private discounts, quota/credit contract, scheduled expiry/reminders | Concurrent trial claims and credits on MySQL; package edits do not rewrite active subscriptions; 7-day/1-day notices deduplicated; consent version retained |
| 5 | M05 Listings, M07 Moderation, M06 Search | Owner/office create draft/submit/revise actions; revision-owned images/typed values; eligibility; review leases/decisions; safe published query/filter/sort/favorites/reports; availability/archive jobs | 3-owner-active quota, office quota and 3–20 images; watermark/PII isolation; approved revision persists during edits; conflicting/stale decisions rejected; hidden/archive excluded; feature/package/recency order; expiry/renewal eligibility |
| 6 | M08 PropertyRequests | Private criteria/three-open limit; accept/reject/assign/merge/timeline; event-driven matching + score; batch offers/per-property responses; inactivity daily jobs | Resolve merged closure/open count GAP-003; parent-row concurrency locks; assignment/IDOR tests; exact matching exclusion; once/day per-seeker digest; accepted-request and first-offer time events |
| 7 | M09 Brokerage remaining workflows | Inquiry deduplication/recontact activity; assignment; follow-up/viewing/negotiation; deal and offline due/collected commission; separate masked-data reveal | Same seeker/listing repeated inquiry attaches activity; stages valid; financial input exact; no invented commission rate; authorized reveal audited; no electronic commission collection |
| 8 | M12 Services, M14 Notifications, M15 Content | Managed services/assigned support/status history; in-app/push provider contracts/queued templates/preferences/campaign preview; banner scheduling/localization/safe links; existing customer support operations | Each service status notifies once; self-assignment policy; SMS only OTP; marketing opt-out at selection+send; delivery retry deduplication; legacy Content parity fixtures required |
| 9 | M16 Analytics and D1 acceptance | Consume owner events; true accepted requests, office registered/verified/trial/paid funnels; review/first-offer/inquiry/deal/employee metrics; period comparison and authorized private exports | Replay produces no duplicate metric; no fake production data; compare real business totals; full D1 FR/TS regression; production-like MySQL/security/restore checks before pilot |
| 10 | D2 — M11 Payments, M10 online/social slices | Official Sham Cash/Paymera adapters after provider confirmation; trusted verification/webhooks/idempotency/FX snapshots/receipts/reconciliation; subscribe/renew/upgrade/downgrade; monthly social quota/queue/post URL | Provider sandbox docs/credentials required; reject frontend success; callback replay/amount/currency/duplicate charge cases; fulfillment once; remaining-period/rounding policy; social publication scoped support; ready before first trial expiry |
| 11 | D3 — M13 Investments, office APIs, advanced M10 promotion | Verified developer/investment capabilities; units/revisions/progress; opportunities/interest/disclaimer; review/export; separate office route permissions; paid placement | No fund collection/wallet; last approved progress remains while review pending; decreasing progress confirmation; interested-person access restricted to INSIDE; office cannot read seeker requests or other offices; multi-employee office accounts excluded |
| 12 | Production hardening and measured release acceptance | TLS/cookies/secrets/runtime DB grants; S3/CDN; Redis queues/locks; worker retry/timeout/failed monitoring; backups/restore; load profile/health/readiness/alerting/runbooks | p95/99.5% measured under agreed workload/window; concurrency on MySQL 8.4; restart/retry/failover and restore drills. Run relevant gates incrementally before D1/D2/D3 release, not only after D3 |

M14/M16/M17 infrastructure contracts are introduced early when first needed. Business owners emit durable identifiable events from their first implemented action, even though full dashboards/campaigns arrive later. Do not wait until stage 9 to capture genuine-request/first-offer events.

## Per-module completion ledger

| Module | First business slice and later extensions | Current state |
| --- | --- | --- |
| M01 Identity | D1 customer/staff auth; D3 capability paths | Shell only; full module pending review |
| M02 AccessControl | D1 staff grants/policies; D3 independent office permissions | Planned |
| M03 Organizations | D1 office verification; D3 developer/investment linked capabilities | Planned |
| M04 Catalog | D1 managed bilingual references/typed dynamic attributes | Planned |
| M05 Listings | D1 revisions/availability/archive/office-credit features; D2 owner paid featuring | D1 implemented (stage 5): wizard drafts, revisions, 3–20 watermarked images, owner 3-active and office package quotas, terms consent, archive, 30/7-day availability cycle with office hide and owner contact tasks, package-driven visibility, credit featuring with pre-start refund, price history, staff transfer to office, deletion archive. D2 owner paid featuring absent |
| M06 Search | D1 public safe database queries/favorites; D3 investment content/office surfaces | D1 implemented: public query/filter/sort (featured, then search-priority package, then requested order), favorites with hidden/archived state, office page, office contact with click metric, share links, INSIDE/office publisher presentation |
| M07 Moderation | D1 listing/office review; D3 projects/progress/opportunities | D1 implemented: new/edited queues with 15-minute claims and token-checked single decisions, diff view, review time, editable rejection reasons, reports (one per user/reason), duplicate candidates. Office queue served by Organizations. D3 absent |
| M08 PropertyRequests | D1 private requests/matching/offers | D1 implemented (stage 6); GAP-003 resolved as closure reason `merged` |
| M09 Brokerage | D1 versioned terms first, inquiries/deals/commissions later | D1 implemented: terms, inquiries with recontact, sequential stages, deals, manual due/collected commissions, monthly per-employee report, audited reveals |
| M10 Subscriptions | D1 manual/trial/credit rules; D2 online/social; D3 paid placements | D1 core implemented; D2 online/social and D3 placements pending |
| M11 Payments | D1 ensure legacy methods absent; D2 official gateways | Planned; gateway routes disabled |
| M12 Services | D1 service requests and support workflow | D1 implemented: managed catalog (4 services, optional price, no payment), requests, claim/assign, status history, notes, one notification per change, audited reveal |
| M13 Investments | D3 only; no money collection | Implemented behind the closed gate `inside.features.investments`: developer/company capability verification, projects with units and derived price range, reviewed progress timeline, opportunities with mandatory versioned disclaimer, interest registration without any payment path, review queues, publish-as-INSIDE, logged export/reveal |
| M14 Notifications | D1 provider boundary/in-app/push/jobs/campaigns; later phase event templates | D1 implemented: module-registered templates, deduplicated inbox, staff inbox and counters, preferences (marketing only), device tokens, queued push behind an unconfigured provider contract (GAP-008), campaigns with preview, schedule and send-time opt-out |
| M15 Content | Existing FR-ADM-15 rebuild/parity plus phase-specific entitlement reads | Banners implemented (placements, schedule, safe links, images); legacy parity unverified (GAP-013) |
| M16 Analytics | D1 event capture and real metrics; later payment/investment metrics | D1 implemented: idempotent event log, launch-clipped period metrics with comparison and targets, audited CSV export |
| M17 Audit | D1 immutable auth/admin/sensitive access; all later modules append events | Planned |
| M18 Settings | D1 typed config/launch/OTP/timeouts/FX history; later approved integrations | Planned |

Each slice must identify source acceptance clauses, dependencies, reviewed physical schema, actions/contracts, FormRequests/Resources/controllers, record policies, audit/events, executable unit/feature/integration/security/transition/failure tests, OpenAPI and actual trace links. Run required quality and existing-regression checks before marking complete. No push or deployment is part of this roadmap execution.

## First post-review work package

Before full Identity: inventory current rows/references without destructive commands; finalize additive UUID/session/package migration strategy; approve staff MFA recovery and operational defaults; publish privacy/terms content and deletion timing; select official OTP integration; bind clock/audit/provider contracts only when used. Then implement customer OTP and its abuse/replay/failure tests, followed by staff MFA/guard isolation and AccessControl policy tests. Do not expose administrative resources before MFA enforcement and negative authorization tests pass.
