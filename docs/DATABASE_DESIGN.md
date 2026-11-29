# Database design baseline

**Baseline through Phase 02:** Phase 01 IAM remains additive. Phase 02 physically implements Catalog, D1 office Organizations verification/private documents, and historical exchange rates; the remaining full-domain ERD stays conceptual.

## Implemented Phase 02 slice

Catalog definitions/options map many-to-many to property types with required,
filterable, order and validation overrides on the mapping. Organizations belong
to one customer identity and own capability, versioned private-document and
versioned verification records. A decision is unique per request and checks the
profile snapshot under row locks. Exchange-rate records are immutable through
the API and effective-dated. See `DYNAMIC_ATTRIBUTES_DESIGN.md` and
`ORGANIZATION_VERIFICATION_FLOW.md`.

Sources: INS-SRS-001 v1.0 §3.6 logical entities, BR/FR acceptance rules, INS-UCS-002 and the engineering specification. The specification adds engineering entities such as immutable versions, decisions, locks and delivery records where the SRS logical model is intentionally compact. Names and physical column layouts become binding only with the owning module's migration review and tests.

## Implemented Phase 01 mapping

Logical User maps to UUID identity_users rather than rewriting the legacy integer users table. StaffUser and staff_sessions use UUID independently. Spatie roles/permissions and model morph IDs, Sanctum token IDs/tokenable morph IDs, audit actor/target IDs and the typed authentication-settings singleton are UUID. Pre-authentication audit actor/target IDs are nullable, not fabricated identities. Exact current physical columns are in DATA_DICTIONARY and the migration files.

Audit adds audit_logs and sensitive_access_logs with SQLite/MySQL/MariaDB UPDATE/DELETE rejection triggers; application models are also append-only. Authentication Settings uses the typed authentication_settings singleton rather than a general system_settings key-value bag. Historical audit references are deliberately polymorphic snapshots without cascading person FKs. Settings updated_by is a nullable staff UUID reference without a cascading deletion policy. Local project credentials belong only in ignored environment configuration, never docs/code.

Identity owns AuthenticationSettings as a consumer port; Settings implements it (Settings → Identity). Audit implements the Shared AuditRecorder contract without a dependency on concrete Identity models. The composition root binds both adapters. This preserves an acyclic code graph; staff route middleware is shared runtime composition rather than a reverse business-model import.

## Identity, authority and organizations

```mermaid
erDiagram
    users ||--o{ user_devices : registers
    users ||--o{ consent_records : accepts
    users ||--o{ account_deletion_requests : requests
    users ||--o{ organizations : owns_identity
    organizations ||--|| organization_profiles : describes
    organizations ||--o{ organization_capabilities : enables
    organization_types ||--o{ organization_capabilities : classifies
    organizations ||--o{ verification_documents : stores_privately
    organizations ||--o{ verification_requests : submits
    verification_requests ||--o{ verification_decisions : records
    staff_users ||--o{ verification_decisions : decides
    staff_users ||--o{ staff_role_assignments : receives
    roles ||--o{ staff_role_assignments : assigns
    roles ||--o{ role_permission_assignments : grants
    permissions ||--o{ role_permission_assignments : permits
    staff_users ||--o{ staff_permission_assignments : receives
    permissions ||--o{ staff_permission_assignments : permits
    staff_users ||--o{ staff_sessions : authenticates
    users ||--o{ personal_access_tokens : authenticates
    otp_challenges ||--o{ authentication_attempts : monitors
```

OTP challenges exist before a user exists and are keyed by protected normalized phone/device/IP context; no mandatory user FK is imposed. AuthenticationAttempt may describe customer or staff authentication and must not contain credentials. Direct-role/permission pivot labels above are conceptual names mapped to Spatie's actual configured tables at implementation.

One User is the personal authentication identity. An individual has both seeker and owner capabilities. One Organization can have developer and investment capabilities (BR-36/UC-30), with linked business-account/capability records and shared evidence where permitted. This implements the task's no-duplicate-personal-identity rule while preserving the source's two linked business accounts. It does **not** add excluded multi-employee office accounts or an unrestricted tenant system.

StaffUser is separate from User. Staff sessions have their own configured session store/table so UUID staff references cannot be confused with existing integer customer session references. The final session representation and any Sanctum stateful behavior must be tested before protected routes exist.

## Catalog, listings, review and public search

```mermaid
erDiagram
    cities ||--o{ districts : contains
    districts ||--o{ neighborhoods : contains
    property_types ||--o{ property_type_attributes : configures
    attribute_definitions ||--o{ property_type_attributes : defines
    attribute_definitions ||--o{ attribute_options : permits
    property_purposes ||--o{ listings : categorizes
    property_types ||--o{ listings : types
    neighborhoods ||--o{ listings : locates
    users ||--o{ listings : owns
    organizations |o--o{ listings : publishes_for_office
    listings ||--o{ listing_revisions : versions
    listing_revisions ||--o{ listing_images : freezes_media
    listing_revisions ||--o{ listing_attribute_values : freezes_values
    attribute_definitions ||--o{ listing_attribute_values : validates
    listings ||--o{ listing_status_histories : records
    listings ||--o{ availability_checks : asks
    listings ||--o{ price_histories : records
    listings ||--o{ featured_listings : features
    listings ||--o{ favorites : saved_by
    users ||--o{ favorites : saves
    listings ||--o{ listing_reports : reported
    users ||--o{ listing_reports : reports
    listings ||--o{ duplicate_candidates : compared
    review_tasks ||--o{ review_locks : claims
    review_tasks ||--o{ review_decisions : decides
    staff_users ||--o{ review_locks : holds
    staff_users ||--o{ review_decisions : decides
```

Listing keeps a current approved revision pointer and an independent pending revision, with separate moderation, availability and visibility fields/reasons. Reviewed media and attribute values belong to the revision to prevent an unreviewed image/value overwriting approved public content. Immutable price/status history records actor/time/source revision. The approved pointer FK is added after both tables exist and constrained to the same listing by the application/database design; do not resolve the FK creation order by removing integrity checks.

ReviewTask references a documented allowlisted target type/UUID/version (listing revision, organization verification, D3 investment revision/update). A polymorphic relation cannot enforce arbitrary cross-table FKs; the owning application contract must validate existence/version/state. Do not accept class names supplied by clients. DuplicateCandidate has two listing references with a canonical pair; no automatic delete. Public Search owns Favorite and queries eligible published owner data; it does not copy verification documents or personal numbers into a public projection.

The SRS logical district/area labels are mapped explicitly to City → District → Neighborhood here. Confirm import names against source geography data before physical migrations rather than silently changing user-facing terminology.

## Brokerage terms, subscriptions and payments

```mermaid
erDiagram
    brokerage_terms_versions ||--o{ brokerage_consents : accepts_version
    users ||--o{ brokerage_consents : consents
    listings |o--o{ brokerage_consents : evidence_for
    packages ||--o{ package_versions : versions
    package_versions ||--o{ package_features : freezes
    organizations ||--o{ subscriptions : subscribes
    package_versions ||--o{ subscriptions : snapshots
    subscriptions ||--o{ subscription_events : records
    organizations ||--o{ trial_eligibilities : claims
    subscriptions ||--o{ feature_usages : consumes
    organizations ||--o{ special_discounts : receives
    package_versions ||--o{ special_discounts : offers
    subscriptions ||--o{ promotions : entitles
    organizations ||--o{ social_publication_requests : selects
    listings ||--o{ social_publication_requests : publishes
    feature_usages ||--o| social_publication_requests : accounts_for
    users ||--o{ payments : pays
    payments ||--o{ payment_attempts : retries
    payment_attempts ||--o{ payment_gateway_transactions : verifies
    payments ||--o{ payment_webhook_events : deduplicates
    payments ||--o| receipts : receipts
    payments ||--|| exchange_rate_snapshots : freezes_rate
    organizations ||--o{ account_transactions : records
    payments |o--o{ account_transactions : references
```

Terms versions and accepted consent never mutate. Prior acceptance of the same current version is reusable as UC-17 permits; listing submission records the applicable acceptance reference. A new terms version is required on the owner's next publication, not retroactively applied to historic consent.

TrialEligibility has a canonical commercial-registration unique constraint independent of changing User IDs. Activation before launch starts at launch; otherwise activation time (BR-14). Subscription references an immutable PackageVersion/snapshot. Promotion can also be manual under FR-ADM-07 without a subscription; its entitlement/source reference is nullable according to the approved source. Its target is an allowlisted office/listing UUID, not a generic tenant key.

Payments are D2. Provider callbacks are durable deduplicated evidence; a payment's trusted verification emits an idempotent application event consumed by Subscriptions. A frontend redirect is never trusted. Enforce unique provider transaction references per provider, unique local idempotency scope, a single successful fulfillment/receipt per payment, and frozen expected/charged amounts and currencies. No investment wallet, trading ledger, commission collection gateway or additional-service checkout is modeled.

## Requests, offers, inquiries, deals and services

```mermaid
erDiagram
    users ||--o{ property_requests : seeks
    property_requests ||--|| request_criteria : defines
    property_requests ||--o{ request_assignments : assigns
    staff_users ||--o{ request_assignments : receives
    property_requests ||--o{ request_matches : matches
    listings ||--o{ request_matches : eligible
    property_requests ||--o{ property_offers : receives
    property_offers ||--|{ offer_items : contains
    listings ||--o{ offer_items : offered
    offer_items ||--o{ offer_responses : responds
    property_requests ||--o{ request_timelines : records
    property_requests ||--o{ internal_notes : annotates
    users ||--o{ inquiries : asks
    listings ||--o{ inquiries : concerns
    inquiries ||--o{ follow_up_assignments : assigns
    staff_users ||--o{ follow_up_assignments : receives
    inquiries ||--o{ follow_up_activities : contacts_or_views
    inquiries ||--o| deals : completes
    deals ||--o{ commissions : owes
    commissions ||--o{ commission_collections : collects_offline
    services ||--o{ service_requests : requests
    users ||--o{ service_requests : orders
    listings |o--o{ service_requests : contextualizes
    service_requests ||--o{ service_assignments : assigns
    staff_users ||--o{ service_assignments : supports
    service_requests ||--o{ service_status_histories : records
    service_requests ||--o{ service_notes : annotates
```

Offer grouping (batch with individual items/responses) supports UC-38 sending several properties while preserving UC-14 per-property response. The SRS compact Offer is mapped to OfferItem; this is an engineering normalization, not a new business workflow. RequestMatch uniqueness is request/listing; it only references eligible approved publication. Merge records retain source/target request references for the same seeker and a closure/history event; GAP-003 must resolve open-state representation.

Inquiry recontacts for the same seeker/listing attach FollowUpActivity rather than duplicate inquiries (UC-09 alternative). Commission amounts come from approved terms/deal input, never a guessed percentage. Repeated collection is prevented by a transactional idempotency key. Partial/multiple commission collections and deal cardinality need commercial review; the diagram's collection history does not authorize a new partial-payment feature.

## Investments (D3 only)

```mermaid
erDiagram
    organizations |o--o{ development_projects : develops
    development_projects ||--|{ project_units : contains
    development_projects ||--o{ project_revisions : versions
    development_projects ||--o{ project_progress_updates : updates
    organizations |o--o{ investment_opportunities : publishes
    investment_opportunities ||--o{ investment_interests : receives
    users ||--o{ investment_interests : registers
    investment_disclaimer_versions ||--o{ investment_interests : acknowledges
```

Nullable organization publisher is allowed only for authorized INSIDE publication with a staff actor. Media/revision content is frozen by reviewed project/opportunity revision. Min/max project price derives from its units. Progress changes retain the previously accepted value until approval; a decrease requires confirmation/reason. InvestmentInterest optionally records expected amount as an expression of interest, never deposited/collected funds. The company cannot directly access interested-person details (INS-ROL-105).

## Notifications, content, analytics, audit and settings

```mermaid
erDiagram
    users ||--o{ notification_preferences : configures
    users ||--o{ device_tokens : receives_on
    notification_templates ||--o{ notifications : renders
    notification_campaigns ||--o{ campaign_recipients : targets
    campaign_recipients ||--o{ notification_deliveries : delivers
    notifications ||--o{ notification_deliveries : sends
    banner_placements ||--o{ banners : places
    banners ||--o{ banner_translations : localizes
    banners ||--o{ content_publications : schedules
    analytics_events ||--o{ daily_aggregates : contributes
    daily_aggregates ||--o{ metric_snapshots : summarizes
    staff_users ||--o{ report_exports : requests
    staff_users |o--o{ audit_logs : actor
    staff_users ||--o{ sensitive_access_logs : reveals
    staff_users |o--o{ security_events : actor
    system_settings ||--o{ setting_changes : versions
    staff_users ||--o{ setting_changes : changes
    staff_users ||--o{ exchange_rates : sets
```

Notification recipients are allowlisted User/StaffUser identities with UUIDs and a guard/type discriminator; the user-only edges show the mobile side, not permission for tokens to cross guards. NotificationDelivery is unique by business event/campaign, recipient, channel and intended occurrence. Marketing preference is enforced both at selection and dispatch; SMS is only OTP, not a campaign channel.

Analytics aggregation edges are lineage, not mandatory many-to-many event foreign keys. Event IDs/owner business keys deduplicate accepted events. Audit/security actors can be absent for unauthenticated events; targets and actors use allowlisted types and retained snapshots after anonymization, never secrets. SystemSetting values have an approved typed schema; FeatureConfiguration is a separate typed operational record (not an unrestricted value bag). ExchangeRate has historical effective dates and is snapshotted by Payments.

## Physical design rules before business migrations

- Domain identifiers use UUID, generated by the application. Foreign references use the same storage/collation/length consistently. UTC timestamps are the persistence convention. Determine UUID v4/v7 storage choice with target MySQL tests; do not mix incompatible string/binary layouts.
- Existing integer users/sessions remain unchanged in Foundation. Inventory rows and external references first, add UUIDs/backfill with verification, stage FK and provider cutover, then retire old columns only in a separately reviewed migration. Do not edit already-applied migrations, migrate:fresh or db:wipe.
- Sanctum tokenable morph keys and Spatie model morph IDs must support domain UUIDs. Session user_id, role/permission PKs and package-specific token IDs are separate compatibility decisions; use installed vendor APIs and test actual migrations rather than asserting every package-internal key must be UUID.
- SRS monetary fields are decimal plus ISO currency. Proposed physical money/rate precision and rounding are in DATA_DICTIONARY; confirm billing policy before D2. Never float.
- Enforce canonical phone, registration, slug/public number and business idempotency uniqueness. Review whether uniqueness survives account anonymization according to privacy/trial-abuse policy.
- Normalized typed attribute values (number/text/boolean/option) support indexed filters. Immutable revision payload JSON preserves historic content, not unbounded unindexed search. Core filter/sort dimensions retain indexed query columns/read projections. Benchmark against actual SRS filters before finalizing EAV/JSON design.
- Candidate query indexes: eligible listing dimensions + type/location/publication time; feature/priority/time ordering; typed attribute definition/value; request seeker/open status; assignment/stage; availability due time; subscription expiry; review target/version/lock expiry; delivery due/status; audit actor/target/time. Measure actual query plans on MySQL 8.4 rather than creating every possible composite index.
- Cross-module FKs protect stable entity references where deletion/ownership policy is explicit; services exchange application contracts/events, not direct writes. Polymorphic references need an allowlist and owner existence/version check because SQL cannot enforce a universal FK.
- Restrict deletion of accepted terms/package versions, payment/receipt evidence, deals/commissions and audit. Deactivate referenced catalog attributes rather than deleting (UC-40). Archive listings; anonymize financial identity on deletion. Disposable derivative media/device/delivery retention follows an approved matrix, not an assumed global cascade.
- Lock a stable parent/quota row before counting/reserving owner/office listings, open requests, trial claims or credits; an empty set cannot be locked safely as the only guard. Recheck state/version inside the transaction. Unique constraints provide a second defense. Redis is not a substitute for SQL transactions.
- Audit logs are append-only through the application and production database grants; separate migration/runtime/retention roles and protected backups/storage are required before production. No production security/retention certification is claimed at Foundation.

Before each owning module's migration, complete its physical column dictionary, indexes, delete policy, cross-module contract and SQLite/MySQL migration tests. The full conceptual design above is deliberately reviewed before the first business table, rather than building all tables in Foundation.
