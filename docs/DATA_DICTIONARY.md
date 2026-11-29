# Data dictionary

Status: the full-domain tables below are the **conceptual baseline**; Phase 01 and Phase 02 physical deltas specify implemented tables. Sources are INS-SRS-001 §3.6, INS-UCS-002 and the engineering specifications.

## Phase 02 physical delta

| Physical table(s) | Key/fields | Integrity and scope |
| --- | --- | --- |
| catalog_regions; catalog_neighborhoods | UUID, stable code, bilingual names, hierarchy/region FK, order, active | Restricted deletion; unique neighborhood names within region |
| catalog_property_types; catalog_property_purposes | UUID, unique stable code, bilingual labels, order, active | Dynamic records; no invented final seed list |
| catalog_attribute_definitions; catalog_attribute_options | UUID, code/labels, typed bounds/unit/value type; definition-scoped options | numeric/text/select/boolean; type cannot change after mapping |
| catalog_property_type_attributes | UUID, type/definition unique pair, required/filterable/order/overrides | Reuses definitions and drives dynamic forms/filters |
| organizations; organization_capabilities | UUID owner FK, encrypted official registration + unique normalized hash, public profile, versions/states; capability type/state | One customer identity; D1 office active only after verification; D3 capability-ready |
| organization_documents; organization_document_requirements | Private path/disk, MIME/size/SHA-256, replacement/version metadata; configurable requirements | No public evidence URL; restrictive references and authorized access log |
| organization_verification_requests; organization_verification_decisions | Submission/profile/document snapshot, lock/status/times; one versioned reviewer decision | SQL locking and unique decision prevent conflicting review |
| exchange_rates | ISO pair, decimal(20,10), effective_at, actor/reason | Append-only API and unique pair/effective timestamp; no float/default fake rate |

## Phase 01 physical delta

| Physical table(s) | Key/fields | Integrity and scope |
| --- | --- | --- |
| identity_users | UUID PK; unique E.164 phone; display_name; optional email/profile_image_path; preferred_language; status; requested_account_types JSON; marketing_opt_in; phone_verified_at; timestamps | Preserves legacy integer users; one customer identity supports individual seeker+owner and requested organization capabilities without granting publication |
| staff_users | UUID PK; unique username/optional unique email; full_name; hashed password; status; encrypted mfa_secret; confirmed_at/last TOTP step; protected recovery hashes; MFA failure/lock fields; auth_version/login/password-change timestamps | Separate guard/identity; no public registration; secrets hidden |
| staff_sessions; staff_auth_throttles | String session PK; nullable UUID staff user FK; IP/user agent/payload/last activity; hashed throttle scope/failure/lock state | Independent staff cookie/session store; MFA and auth_version rechecked; legacy customer sessions do not authenticate staff |
| personal_access_tokens; user_devices | UUID token PK + UUID tokenable morph; token hash/abilities/expiry; UUID device PK + customer UUID FK + unique user/device_identifier + nullable token FK/revocation timestamps | Sanctum bearer tokens only for customer provider; plaintext token not persisted |
| otp_phone_states; authentication_rate_locks | Hashed phone/scope keys; phone cumulative failure/last sent/lock expiry; stable lock rows | New challenge/resend cannot reset phone lock or bypass atomic multi-scope rate checking |
| otp_challenges; otp_request_events | UUID challenge/event PK; protected phone/code/device/purpose/owner/expiry/consume/invalidate/delivery context; indexed hashed phone/device/IP request events | Code HMAC uses protected server secret; no cleartext OTP storage/API/log; official delivery adapter deferred |
| consent_records; account_deletion_requests; identity_outbox_events | UUID PKs/customer reference; exact document version/accept time; deletion status/pending integration list/confirmed time; durable event payload/occurred/dispatched time | Deletion remains awaiting integrations when future listing/request/financial operations are absent; no false complete-erasure claim |
| roles; permissions; model_has_roles; model_has_permissions; role_has_permissions | UUID role/permission PKs and FKs; staff guard; UUID model morph; unique name/guard; composite pivot keys | Native Spatie configuration/custom UUID models; active permission registry separate from future planned operations |
| access_control_security_locks | Stable UUID singleton; version counter | Serializes critical administrative changes/last-admin invariant |
| audit_logs | UUID PK; event_type varchar120; nullable actor/target type and UUID; nullable UUID request_id; metadata/before_values/after_values JSON; UTC occurred_at timestamp(6) | Indexed event/time/actor/target/request; append-only model and DB triggers; recursively sanitized |
| sensitive_access_logs | UUID PK; actor/target types and UUIDs; field varchar120; purpose varchar500; nullable request UUID; metadata JSON; UTC occurred_at timestamp(6) | Append-only storage foundation; no fake sensitive reveal endpoint |
| authentication_settings | Stable UUID singleton; 12 explicit unsigned integer settings + supported_languages JSON; nullable UUID updated_by; timestamps | Typed/bounded, cached/invalidation, security change audit. Fixed six-digit OTP; no credentials/MFA-disable column. Full defaults/ranges in AUTHENTICATION_SETTINGS |

Actual applied migrations and database-server evidence are reported separately. Root users/password_reset_tokens/sessions remain legacy bootstrap tables; no inferred email-to-phone migration is performed.

## Current database boundary

Existing Laravel migrations define integer users (name, unique email, password, timestamps), password reset tokens, sessions with nullable integer user_id, cache/cache locks, jobs/job batches/failed jobs. Existing SQLite records remain intact. These are bootstrap facilities, not a completed phone-identity model. The precise applied migration/row inventory belongs in the Foundation execution report.

## Common field conventions

| Field concept | Proposed representation | Invariant / sensitivity |
| --- | --- | --- |
| Domain id / *_id | Application-generated UUID with matching referenced physical type | Immutable; no random organization_id on unrelated data |
| Public number/slug | Separately generated unique string | Never substitute a sensitive phone number; UUID secrecy is not authorization |
| created_at/updated_at; event timestamps | UTC datetime with suitable precision | Immutable business events keep occurred_at and recorded_at where needed |
| Monetary amount | Proposed DECIMAL(20,4), serialized as decimal string, paired with CHAR(3) ISO currency | Exact arithmetic; final precision/rounding approved before billing; no float |
| Exchange rate | Proposed DECIMAL(24,8), positive, currency pair plus effective_from | Preserve historical record; snapshot actual charged rate |
| Area/score/percentage | Bounded decimal/integer appropriate to field | Nonnegative area; percentage 0–100; do not use monetary precision as a universal type |
| Phone | Canonical E.164 (+963 default UI country), unique according to identity policy | Personal phone is private; public office contact is a distinct approved field |
| Locale | Supported ar/en value at launch | Preferred locale per user; localized names from managed data |
| Secret/hash | One-way hash for password/OTP/token material; encrypted-at-rest recoverable MFA secret | Never public/serialized/audited/logged; rotate/revoke per policy |
| Private file reference | Storage disk/key, detected media metadata, upload actor/time | No permanent public URL; authorization plus temporary URL and access log |
| Version/state | Immutable version identifier; independent state dimensions | Server-controlled transitions with actor/time/reason and concurrency guard |

## Domain entity coverage

The fields below name the essential business data; they are not instructions to generate every table now. ERD relationships and deletion/index rules are in [DATABASE_DESIGN.md](DATABASE_DESIGN.md).

| Module | Proposed entities | Essential fields / ownership / invariants |
| --- | --- | --- |
| M01 Identity | User; StaffUser; OtpChallenge; UserDevice; AuthenticationAttempt; ConsentRecord; AccountDeletionRequest | User: phone/name/optional email/language/account capabilities/status/marketing preference. Staff: username/password hash/MFA state/status. OTP: phone context/code hash/expiry/attempts/lock/consumed_at/device/IP. Devices/tokens owned by one authenticated identity. Consent: exact document version/time. Deletion: OTP-confirmed request, closure/anonymization progress, irreversible completion. |
| M02 AccessControl | Role; Permission; model role/permission and role permission pivots | Name + guard uniqueness; staff UUID model morph key; assignment actor/time audited. Guard isolates staff from customers. Map to actual Spatie schema instead of parallel handmade RBAC tables. |
| M03 Organizations | Organization; OrganizationType; OrganizationCapability; OrganizationProfile; VerificationDocument; VerificationRequest; VerificationDecision | Owner User UUID; canonical unique commercial registration; allowed capability(s); public name/logo/address/office contact/bio/slug; private evidence key/type; immutable review decision actor/reason/time. Developer+investment share personal identity; multi-employee office scope excluded. |
| M04 Catalog | City; District; Neighborhood; PropertyPurpose; PropertyType; AttributeDefinition; AttributeOption; PropertyTypeAttribute | Bilingual names, ordering, active state; geography parents; number/text/option/boolean type; validation bounds/options, required/filterable flags per property type. Referenced definitions are disabled rather than destructively deleted. |
| M05 Listings | Listing; ListingRevision; ListingImage; ListingAttributeValue; ListingStatusHistory; AvailabilityCheck; PriceHistory; FeaturedListing | Owner/optional office, public number, approved/pending revision; purpose/type/location/price/currency/area and indexed common filters; separate moderation/availability/visibility; revision version/content; private originals/public approved watermarked derivatives/pHash/order; typed attributes; availability asked/answered/outcome; feature source/start/end. |
| M06 Search | Favorite; eligible published read queries/projections | Unique user/listing pair; published safe fields only; featured/package-priority/recency ordering. No personal-number or verification-document data in public index. |
| M07 Moderation | ReviewTask; ReviewDecision; ReviewLock; DuplicateCandidate; ListingReport | Allowlisted target type/UUID/version; submitted time; claimant/token/lease expiry; decision/reason/actor/time/duration; canonical listing pair + similarity evidence; report user/listing/reason unique. Rejected revisions may be corrected/resubmitted. |
| M08 PropertyRequests | PropertyRequest; RequestCriteria; RequestAssignment; RequestMatch; PropertyOffer; OfferItem; OfferResponse; RequestTimeline; InternalNote | Seeker/public number/status/basic criteria/version/last activity/accepted_at/closure reason; target geography/budget/currency/rent duration; active assignee; unique request/listing score/new/notified; batch sender/time + per-property note/response. Merge source/target same seeker and retained history; resolve merged closure vs open limit (GAP-003). |
| M09 Brokerage | Inquiry; FollowUpAssignment; FollowUpActivity; Deal; Commission; CommissionCollection; BrokerageTermsVersion; BrokerageConsent | Seeker/listing/channel/stage; repeated contact activity; assignee/history; exact deal amount/currency/closed time; approved commission amount/due or collected; offline collection actor/date/idempotency; immutable terms text/version/effective date and owner consent time/source listing. |
| M10 Subscriptions | Package; PackageVersion; PackageFeature; Subscription; SubscriptionEvent; TrialEligibility; SpecialDiscount; FeatureUsage; Promotion; SocialPublicationRequest | Versioned name/listing limit/feature credits/priority/badge/social quota/USD price/duration/trial enabled; office subscription kind(start/end/pending downgrade)/snapshot; unique canonical trial registration; office-only percentage/amount discount + expiry/use bound; transactional feature ledger; office/listing promotion placement/source/period; monthly social quota and new/scheduled/published/post URL. |
| M11 Payments | Payment; PaymentAttempt; PaymentGatewayTransaction; PaymentWebhookEvent; Receipt; AccountTransaction; ExchangeRateSnapshot | Payer/purpose/expected USD/charged currency+amount/frozen FX/idempotency; provider reference/status/verified evidence; unique event key and payload hash with secrets removed; single receipt number/date; office accounting reference. D2; no investment/service/commission collection. |
| M12 Services | Service; ServiceRequest; ServiceAssignment; ServiceStatusHistory; ServiceNote | Managed service definition; requester/optional listing/geography/note/preferred contact time; assigned support; new/contacted/scheduled/executed/cancelled state and reason/history. No electronic checkout. |
| M13 Investments | DevelopmentProject; ProjectUnit; ProjectRevision; ProjectProgressUpdate; InvestmentOpportunity; InvestmentInterest; InvestmentDisclaimerVersion | Verified capability or authorized INSIDE publisher; project name/location/media/units/progress/delivery/payment description; each unit details/area/exact price; derived min/max; immutable reviewed updates; opportunity kind/cost/minimum participation/dates/expected return/completion; interest user/optional expected amount/disclaimer acknowledgement version/time. D3; descriptive amounts are not collected funds. |
| M14 Notifications | Notification; NotificationTemplate; NotificationPreference; DeviceToken; NotificationCampaign; CampaignRecipient; NotificationDelivery | Allowlisted recipient identity/guard; business event key/template/localized content/read time; preference; platform/device push token; audience/preview/send schedule; unique campaign recipient; channel/provider/status/attempt/delivered/opened/deduplication key. SMS belongs only to Identity OTP. |
| M15 Content | Banner; BannerPlacement; BannerTranslation; ContentPublication | Validated image/link/placement/localized text/start/end/visibility; approved safe destination URLs; entitlement reference when applicable. Classified existing; legacy parity not certified from skeleton. |
| M16 Analytics | AnalyticsEvent; MetricSnapshot; DailyAggregate; ReportExport | Unique owner business event ID; occurred date/type/non-PII dimensions; accepted request/registered/verified/trial/paid-office distinct measures; period/comparison; requested-by/export scope/private file/expiry/access audit. No synthetic production metrics. |
| M17 Audit | AuditLog; SensitiveAccessLog; SecurityEvent | Actor type/UUID; action/target/time/redacted before+after/request ID/reason; sensitive field/document access purpose/outcome; security context without secrets. Append-only and ≥1-year retention; database and infrastructure protection required. |
| M18 Settings | SystemSetting; SettingChange; ExchangeRate; FeatureConfiguration | Typed schema/value/validation/owner; immutable actor/before+after/time/reason; currency pair/rate/effective_from/history; approved feature configuration. No integration secrets in general Dashboard settings. |

## Key uniqueness and lifecycle rules

| Record | Candidate constraint / review obligation |
| --- | --- |
| User | Unique canonical phone; approved treatment after deletion/re-registration |
| StaffUser | Unique normalized username; guard-specific authenticated identity |
| Organization/TrialEligibility | Canonical commercial registration uniqueness and one trial claim, preserved across personal account changes |
| ListingRevision/PackageVersion/TermsVersion | Unique owner/version; immutable accepted historic content |
| ListingImage | Revision/order uniqueness; 3–20 valid processed images at submission/publication |
| Favorite/RequestMatch | Unique user/listing or request/listing pair |
| ListingReport | Unique user/listing/reason (FR-SRCH-09) |
| DuplicateCandidate | Canonical unordered listing pair, detection-version policy |
| ReviewTask/ReviewLock/Decision | Target/version uniqueness appropriate to repeated review rounds; one valid lease/final outcome; protect old claimant commits |
| FeatureUsage/Discount redemption | Unique business idempotency key; count/reserve and use in one transaction |
| Payment/provider event/Receipt | Unique scoped idempotency, provider transaction/event reference, payment receipt/fulfillment |
| NotificationDelivery | Unique event/campaign + recipient + channel + intended occurrence |
| AnalyticsEvent | Unique owner event key; repeated processing never increments genuine request twice |
| ExchangeRate | Effective-dated currency-pair history; overlapping/retroactive policy approved before billing |

Physical migration acceptance must add exact data type, length/scale, nullability, default, FK, index, encryption classification, retention and deletion behavior for every actual column. The conceptual dictionary does not substitute for those module-level migration reviews.
