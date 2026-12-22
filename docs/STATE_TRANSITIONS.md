# State transitions and invariants

Foundation implements no business state machine. Sources reviewed: INS-SRS-001 v1.0 (FR acceptance text, logical state fields and Appendix A), INS-UCS-002 v1.0 main/alternative/exception paths, and INS-ROL-101–107. The rules below distinguish source behavior from implementation safeguards. Embedded state diagrams have not been certified as a complete executable graph; final enums and reversal authority require design review before business migrations.

## Identity and organizations

| Workflow | Evidence-backed transition or invariant | Required guard/effect before implementation |
| --- | --- | --- |
| OTP | Issued challenge becomes consumed once, expired by time, or temporarily locked after failures | Cryptographic randomness; protected storage; transaction/atomic consume; never return code; 5-minute expiry, 60-second resend, 5 failures/15-minute lock, hourly/daily/IP/device controls |
| Staff login | Password success does not grant administrative access before MFA | Pending-auth session cannot satisfy administrative policy; rotate session after authentication; CSRF and session revocation |
| Account suspension/deletion | User source labels: active/suspended/deleted; deletion is irreversible (FR-AUTH-07) | Deletion requires explicit confirmation + OTP; close open requests, archive listings, unregister push device; erase PII within policy period and anonymize financial records; no account restoration |
| Organization verification | draft/rejected/changes_requested → pending → verified/rejected/changes_requested; corrections create a higher submission version | Private evidence; profile/document snapshot; SQL row lock and one-decision constraint; actor/time/reason; office capability activates only on verified; no duplicate personal identity |

## Listings: three independent dimensions

Moderation, availability and publication visibility are separate fields/concepts. A single `status` cannot encode all three. Published revision identity is also separate from a pending revision.

```mermaid
flowchart LR
    New[New listing revision] --> Pending[Submitted for review]
    Pending --> Approved[Approved revision]
    Pending --> Rejected[Rejected with reason]
    Pending --> Changes[Changes requested]
    Approved --> Public[Published only when all eligibility rules pass]
    Public --> Edit[New revision submitted]
    Edit --> Keep[Current approved revision remains visible]
    Edit --> Pending
    Public --> Archived[Sold or rented: archived]
```

Diagram is a partial workflow from FR-LST-01/04/05/07 and UC-17/18/35. Rejected listings may be corrected and resubmitted; drafts can be resumed. Approval alone is insufficient if subscription, availability, archive, media or consent constraints fail.

| Trigger | Required result | Safety condition |
| --- | --- | --- |
| Create/publish owner listing | Free publication eligibility subject to current terms consent, review and ≤3 active listings | Lock the owner's quota scope in a transaction; FR-LST-08 defines active as pending-review plus published |
| Submit edit | Review a new revision; preserve the approved public revision | Immutable versions; optimistic/version guard; do not overwrite approved content |
| Approve current revision | Adopt approved content and record actor/time/decision | Expiring review lock; recheck task state, target version and eligibility inside transaction |
| Reject | Require reason; do not publish rejected content | Record immutable decision and review duration |
| Availability interval reached | Ask availability every 30 days | Idempotent scheduled task and notification key |
| Office fails to respond for 7 days | Hide listing until availability confirmation | Do not delete; confirmation still requires all other publication eligibility |
| Owner does not respond | Create team follow-up | Do not auto-hide solely for this reason |
| Subscription expires | Hide office listings | Preserve listings/revisions; do not conflate with moderation rejection |
| Subscription renewed | Restore eligible listings only | Re-evaluate all publication constraints rather than clearing every hide reason |
| Property sold/rented | Archive | Exclude from public search and matching |

## Moderation concurrency

A task has a time-limited claim/lock and a target version. One authorized reviewer may decide only while the lock remains valid. Reclaim after expiry must not allow the previous reviewer to commit a stale decision. The decision transaction checks current version/state and a unique final decision condition. Duplicate detection creates candidates, never automatic deletion. Organization/investment decisions call the owning module's contract; Moderation does not write arbitrary owner tables.

## Requests and offers

Sources: FR-REQ-01–06, FR-ADM-02, BR-06–10/32/38 and UC-12–15/37/38/53. Requests are private to INSIDE and limited to three open per seeker. Acceptance starts genuine-request counting and first-offer latency.

| Source transition | Trigger / effect |
| --- | --- |
| New → pending review | Seeker submits validated criteria; notify team |
| Pending review → searching for you | Authorized acceptance; director assignment; calculate matches; count accepted business event once |
| Pending review → rejected | Recorded reason; notify seeker; offer new-request action |
| Searching for you → offers received | Assigned employee sends one or more property offers with optional note |
| Offers received → viewing | Seeker responds want viewing; notify assigned employee |
| Offers received → offers received | Seeker responds unsuitable with optional reason; record response and notify employee |
| Accepted request → pending review | Basic criteria edited (UC-13); preserve timeline; define exact basic fields before action acceptance |
| Open → closed | Seeker selects found through INSIDE / found elsewhere / no longer searching; or follow-up completes closure |
| Duplicate → merged closure | Only same seeker; preserve original/target references and timeline. GAP-003: open-limit wording vs merged status needs explicit representation |
| 30 days since activity → continuation inquiry | Activity includes criterion edit, offer response or newly sent offer (FR-REQ-06) |
| Inquiry yes → reset activity clock | Continue searching |
| Inquiry no → closed | Reason no longer searching |
| Inquiry unanswered 7 days → no-response flag | UC-15 alternative 2; notify/mark for assigned employee; do not invent automatic closure |

FR-REQ-02 defines open as every state except closed/rejected; UC-37 merged closure must be reconciled before a single-enum implementation. Request-visible labels are pending review/searching for you/offers received/viewing/closed, with rejection reason separately visible (FR-REQ-03). An archived offered property is shown unavailable without response buttons (UC-14).

Create/open-limit checking must lock the seeker's limit scope; locking only already-existing requests fails for an empty set. Offer send/respond actions authorize the request owner/assigned employee and validate current request and listing eligibility. Hidden/archived listings are removed from matches. Daily match notification is deduplicated independently of matching retries.

## Brokerage

Evidence-backed inquiry stages are **New → Contacted → Viewing → Negotiation → Deal**, with **Closed Without Deal** available according to the approved use-case path. Skips/reopens are not assumed. A deal completion creates a due commission under the accepted version of terms; no fixed percentage is invented. Commission **Due → Collected** records offline value/date/employee and must not be repeated by a retry. Since 2026-12-22 the commission is a ledger, guarded by the separate `commissions.adjust` grant for corrections and reversals (CommissionLedgerTest). Collection may arrive in instalments up to the due amount. The due amount may be corrected with a reason, but never below what has been collected. Each collection can be reversed once, with a reason. Every change is audited, and nothing is collected electronically (BR-05).

Brokerage terms versions are immutable after acceptance and cannot be deleted when referenced. New terms never rewrite historic consent.

## Subscriptions and payments

| Trigger | Evidence-backed behavior | Gate |
| --- | --- | --- |
| First eligible trial | One month, once per commercial registration, permitted packages only | BR-14: start at activation, or launch date for prelaunch offices; unique registration entitlement and transactional claim |
| Manual activation | Record package, duration and reason | Explicit permission and immutable package snapshot |
| Package edited | Existing subscription keeps previous conditions until renewal | Version/snapshot, never mutable historic pricing |
| Package disabled | Prevent new subscriptions only | Existing entitlements remain according to their snapshot |
| Upgrade requested | BR-30/UC-26 price difference for remaining period; immediate after verified payment | Exact rounding/discount interaction unresolved; do not assume unapproved arithmetic |
| Downgrade requested | Takes effect at next renewal | Record pending change; if new quota is exceeded ask office which listings remain visible (UC-26) |
| Expiry approaching | Notify seven days and one day before expiry | Unique subscription/notice period key |
| Expiry/renewal | Hide then restore eligible office listings without deleting | Idempotent lifecycle processing and owner-controlled listing eligibility |
| Verified provider payment (D2) | Can authorize a controlled subscription application action | Official signature/verification, exact amount/currency/FX snapshot, idempotency, unique provider reference |
| Frontend claims payment success | Does not activate subscription | Never a trusted state transition |

Payment/refund status graphs depend on official gateway protocols and approved policy. D2 remains disabled in Foundation.

## Other domains

- Services: new → contacted → scheduled → executed, with cancellation and reason under UC-16/44. A customer may cancel before execution. Every status change notifies the requester; support may claim a request and reveal the number only with an access record. Electronic service collection is excluded.
- Investments (D3): project/opportunity submitted → pending review → published or rejected. UC-31 requires at least one unit and derives min/max unit price. Pending progress updates leave the previous percentage visible (FR-INV-03); a decrease requires confirmation and reason (UC-32). UC-33 allows director publication as INSIDE after adoption; it is not an unauthenticated approval bypass. Interest reaches INSIDE; the investment company cannot directly inspect interested persons (INS-ROL-105). No wallet or fund-collection transition exists.
- Social publication (D2): new → scheduled → published with post URL and office notification (UC-27/50). Consume quota transactionally once; retries do not create duplicate requests.
- Campaign schedules/deliveries require marketing opt-out, authorized preview/send and idempotent recipient delivery. Provider delivery/open semantics require official integration documentation.
- Audit records have no application update/delete transitions. Export is a distinct authorized, audited operation with redaction.
- Settings changes require typed validation, permission and immutable change history; FX values are effective-dated records.

Every implemented state-changing action must add transaction, invalid-transition, unauthorized-transition, stale-version and retry tests before its traceability row can be accepted.

## Source acceptance scenario links

Identity: TS-01-01–08, TS-04-01–03, TS-48-01–02. Requests/offers: TS-12-01 onward, TS-13/14/15, TS-37/38/53. Listings/review: TS-17/18/19/23/35/54, especially TS-35-05 locked review read-only. Subscription/payment: TS-20/22/24/26/27/43/49/50/55. Services: TS-16/44. Investments: TS-30–34/51. These are documented source scenarios, not executed Foundation tests. Add executable method links at module acceptance.

