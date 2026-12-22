# Requirements traceability

Reviewed source baseline: INS-SRS-001 v1.0, INS-UCS-002 v1.0 and INS-ROL-101–107 v1.0 (November 2026), plus the engineering specification §21. See [REQUIREMENTS_GAPS.md](REQUIREMENTS_GAPS.md) for source paths, approval status and remaining issues.

**Implementation state (2026-12-22):** every D1 functional requirement is implemented and has executable test evidence. D2 social publication and package changes, and all of D3 investments, are built behind closed phase gates. D2 payments (checkout, gateway confirmation, receipts, account transactions, reconciliation) are built behind the closed `payments` gate, and D3 paid promotion (FR-OFC-09) additionally behind `paid_promotions`; real gateway drivers wait on provider documents, and the money arithmetic uses engineering defaults that still need business approval (GAP-011). See [Implementation status and executable evidence](#implementation-status-and-executable-evidence) for the per-requirement state. The exact routes are in `openapi.yaml`, which a test keeps in step with the router.

Module/entity/API/permission assignments are engineering mappings. FR→UC→phase is transcribed from SRS Appendix D. BR links are the union of the referenced UCs' explicit BR mappings in the UCS trace matrix; a dash means that source mapping supplies no BR. These links must be refined to acceptance-clause/test-method granularity during implementation.

## Foundation-local acceptance

FND identifiers are local engineering acceptance labels, not invented SRS IDs.

| Requirement ID | Business rule | Use case | Module | Database entity | API endpoint | Permission | Test case | Delivery phase |
| --- | --- | --- | --- | --- | --- | --- | --- | --- |
| FND-ENV | Preserve Laravel and current DB; compatible installed dependencies | N/A | Foundation | Existing tables unchanged | N/A | Local developer | Composer validation/platform checks; app boot | Foundation |
| FND-MOD | Nwidart ^13; explicit boundaries; 18-module registry; Identity shell | N/A | All registered; only Identity scaffolded | No business tables | No Identity endpoints | Local developer | Discovery/provider/autoload/generator verification | Foundation |
| FND-API | Consistent versioned success/error envelopes and request IDs | N/A | Shared | None | **GET /api/v1/health** | Public | Health/API convention feature tests | Foundation |
| FND-TEST | Root/module test discovery and isolated SQLite tests | N/A | Foundation; Identity shell | Test database isolated | N/A | Local developer | PHPUnit/static analysis/format checks | Foundation |
| FND-DOC | Requirements, gaps, conceptual ERD, DAG, release gates and OpenAPI | N/A | All planned | Conceptual model only | OpenAPI health contract | Local developer | Documentation vs route/test inventory review | Foundation |

## Implemented Foundation test links

These are actual executable tests inspected at the checkpoint. They prove the stated Foundation behavior only; none substitutes for the planned business TS scenarios below. Full command output/counts are recorded in FOUNDATION_REPORT and TEST_STRATEGY.

| Local requirement | Executable file / class | Methods |
| --- | --- | --- |
| FND-MOD | [FoundationArchitectureTest](../tests/Feature/FoundationArchitectureTest.php), Tests\Feature\FoundationArchitectureTest | test_registry_declares_all_eighteen_modules_with_unique_identifiers; test_planned_synchronous_dependencies_reference_registered_modules_and_have_no_cycles |
| FND-MOD | [FoundationArchitectureTest](../tests/Feature/FoundationArchitectureTest.php) | test_generator_plans_only_backend_files_without_writing_a_probe_module |
| FND-MOD, FND-TEST | [IdentityServiceProviderTest](../Modules/Identity/tests/Feature/Providers/IdentityServiceProviderTest.php), Modules\Identity\Tests\Feature\Providers\IdentityServiceProviderTest | test_enabled_identity_module_loads_its_providers_from_its_manifest |
| FND-API | [FoundationHealthTest](../tests/Feature/FoundationHealthTest.php), Tests\Feature\FoundationHealthTest | test_returns_public_liveness_contract_without_infrastructure_dependencies |
| FND-API | [FoundationHealthTest](../tests/Feature/FoundationHealthTest.php) | test_generates_a_request_id_when_header_is_missing; test_replaces_invalid_request_id_instead_of_reflecting_untrusted_text |
| FND-API | [FoundationApiErrorsTest](../tests/Feature/FoundationApiErrorsTest.php), Tests\Feature\FoundationApiErrorsTest | test_returns_404_json_for_unimplemented_routes_even_when_html_is_requested; test_returns_405_and_allow_header_for_unsupported_health_method |
| FND-API | [FoundationApiErrorsTest](../tests/Feature/FoundationApiErrorsTest.php) | test_returns_422_with_field_errors_for_validation_failure; test_returns_401_json_without_redirect_for_authentication_failure |
| FND-API | [FoundationApiErrorsTest](../tests/Feature/FoundationApiErrorsTest.php) | test_returns_consistent_error_codes_for_http_exceptions; test_returns_500_without_exception_details_even_in_debug_mode |
| FND-API | [FoundationCorsTest](../tests/Feature/FoundationCorsTest.php), Tests\Feature\FoundationCorsTest | test_allows_configured_dashboard_origin_and_exposes_correlation_header; test_does_not_allow_unconfigured_origin; test_allows_dashboard_preflight_for_request_id_header |
| FND-ENV, FND-TEST, FND-DOC | Composer/PHPUnit/Pint/Larastan and source/OpenAPI review | Command evidence in FOUNDATION_REPORT; no fabricated business acceptance test |

## Implementation status and executable evidence

State on main at 2026-12-22. "Executable evidence" names the test classes that exercise each requirement. It was compiled from the FR ids cited in each test file, expanding ranges such as `FR-SRCH-01..10`. Where tests exercise a requirement without citing its id, the classes were matched by their test methods. Where nothing is built, a test that only mentions the id is not counted. `INSIDE_FEATURE_*` gates return 404 until their phase opens (see DEPLOYMENT.md §9).

| Requirement | Phase | Status | Executable evidence |
| --- | --- | --- | --- |
| FR-AUTH-01 | D1 | Implemented | PublicListingSearchTest, PublicListingPresentationTest, PublicOfficeAndContactTest, PublicCatalogDiscoveryTest (all unauthenticated) |
| FR-AUTH-02 | D1 | Implemented | CustomerIdentityTest |
| FR-AUTH-03 | D1 | Implemented | CustomerIdentityTest (cooldown, hourly limit, lockout), AuthenticationSettingsTest (configurable limits) |
| FR-AUTH-04 | D1; developer/company selection D3 (UC-02) | Implemented | CustomerIdentityTest (requested account types), OfficeOnboardingTest |
| FR-AUTH-05 | D1 | Implemented | CustomerPhoneChangeTest |
| FR-AUTH-06 | D1 | Implemented | Bilingual name/title/label fields asserted in PublicCatalogDiscoveryTest, BannerPresentationTest, NotificationCenterTest; right-to-left layout is client-side |
| FR-AUTH-07 | D1 | Implemented | AccountDeletionIntegrationTest, RequestIntegrationsTest, StaffCustomerAdministrationTest |
| FR-AUTH-08 | D1 | Implemented | CustomerLegalDocumentsTest |
| FR-AUTH-09 | D1 | Implemented | StaffAuthenticationTest, StaffAdministrationTest |
| FR-SRCH-01 | D1 | Implemented | PublicListingSearchTest |
| FR-SRCH-02 | D1 | Implemented | PublicListingSearchTest |
| FR-SRCH-03 | D1 | Implemented | PublicListingSearchTest |
| FR-SRCH-04 | D1 | Implemented | PublicListingSearchTest |
| FR-SRCH-05 | D1 | Implemented | PublicOfficeAndContactTest |
| FR-SRCH-06 | D1 | Implemented | InquiryFollowUpTest, SeekerInquiryTest |
| FR-SRCH-07 | D1 | Implemented | PublicOfficeAndContactTest |
| FR-SRCH-08 | D1 | Implemented | PublicListingSearchTest, PublicOfficeAndContactTest |
| FR-SRCH-09 | D1 | Implemented | ReportsAndDuplicatesTest |
| FR-SRCH-10 | D1 | Implemented | PublicOfficeAndContactTest, PublicOfficeDirectoryTest |
| FR-REQ-01 | D1 | Implemented | SeekerRequestTest |
| FR-REQ-02 | D1 | Implemented | SeekerRequestTest |
| FR-REQ-03 | D1 | Implemented | SeekerRequestTest |
| FR-REQ-04 | D1 | Implemented | RequestMatchingTest |
| FR-REQ-05 | D1 | Implemented | RequestOffersTest |
| FR-REQ-06 | D1 | Implemented | ContinuationAndDigestTest |
| FR-LST-01 | D1 | Implemented | ListingPublicationWorkflowTest, MyListingsTest |
| FR-LST-02 | D1 | Implemented | ListingPublicationWorkflowTest, PublicOfficeAndContactTest |
| FR-LST-03 | D1 | Implemented | MyListingsTest, OfficeListingTest, PublicOfficeAndContactTest |
| FR-LST-04 | D1 | Implemented | ListingPublicationWorkflowTest, MyListingsTest, ReportsAndDuplicatesTest |
| FR-LST-05 | D1 | Implemented | ListingPublicationWorkflowTest, MyListingsTest |
| FR-LST-06 | D1 | Implemented | ListingPublicationWorkflowTest, MyListingsTest, OfficeListingTest |
| FR-LST-07 | D1 | Implemented | ListingPublicationWorkflowTest, MyListingsTest |
| FR-LST-08 | D1 | Implemented | ListingPublicationWorkflowTest, MyListingsTest, OfficeListingTest |
| FR-LST-09 | D1 office credits; D2 owner paid feature (FR text) | Implemented (D1); paid featuring built behind the closed gate `payments` | ListingFeaturingOverviewTest, OfficeListingTest, FeaturingPaymentAndAdministrationTest |
| FR-LST-10 | D1 | Implemented | ReportsAndDuplicatesTest |
| FR-OFC-01 | D1 | Implemented | OrganizationVerificationTest, OfficeOnboardingTest, StaffOrganizationAdministrationTest |
| FR-OFC-02 | D1 | Implemented | TrialAndEntitlementTest |
| FR-OFC-03 | D1 | Implemented | ListingFeaturingOverviewTest, PackagePresentationTest, TrialAndEntitlementTest |
| FR-OFC-04 | D1 | Implemented | LifecycleCommandTest, TrialAndEntitlementTest |
| FR-OFC-05 | D1 | Implemented | LifecycleCommandTest, OfficeListingTest, TrialAndEntitlementTest, VerifiedBadgeEntitlementTest |
| FR-OFC-06 | D1 | Implemented | VerifiedBadgeEntitlementTest |
| FR-OFC-07 | D2 | Built; closed gate `payments`. Real gateway drivers need the provider documents (GAP-011, GAP-012) | PackagePaymentTest |
| FR-OFC-08 | D2 | Built; closed gate `social_publication` | SocialPublicationTest |
| FR-OFC-09 | D3 | Built; closed gates `payments` and `paid_promotions`. Home and top-of-search placement with the «مروّج» tag, price shown before payment, nearest free slot offered when a placement is full. Real gateway drivers need the provider documents (GAP-011, GAP-012) | PromotionPaymentTest |
| FR-OFC-10 | D3 | No separate API needed: the web portal uses the mobile endpoints and phone sign-in; allow its origin in CORS | OfficeWebPortalAccessTest |
| FR-INV-01 | D3 | Built; closed gate `investments` | CapabilityVerificationTest |
| FR-INV-02 | D3 | Built; closed gate `investments` | ProjectPublicationTest |
| FR-INV-03 | D3 | Built; closed gate `investments` | ProjectPublicationTest |
| FR-INV-04 | D3 | Built; closed gate `investments` | OpportunityInterestTest |
| FR-INV-05 | D3 | Built; closed gate `investments` | OpportunityInterestTest |
| FR-INV-06 | D3 | Built; closed gate `investments` | OpportunityInterestTest |
| FR-SRV-01 | D1 | Implemented | ServiceCatalogAdministrationTest, ServiceRequestCustomerTest |
| FR-SRV-02 | D1 | Implemented | ServiceRequestCustomerTest |
| FR-ADM-01 | D1 | Implemented | ListingPublicationWorkflowTest, ReviewQueueLifecycleTest |
| FR-ADM-02 | D1 | Implemented | RequestInboxTest, RequestOffersTest |
| FR-ADM-03 | D1 | Implemented, including the commission ledger (instalments, corrections, one reversal per collection) and optional inquiry auto-assignment (off by default) | BrokerageReportTest, InquiryFollowUpTest, CommissionLedgerTest, InquiryAutoAssignmentTest |
| FR-ADM-04 | D1 | Implemented | CatalogManagementTest, ExchangeRateTest |
| FR-ADM-05 | D1 | Implemented | PackageAdministrationTest, PackagePresentationTest |
| FR-ADM-06 | D1 | Implemented | ManualActivationAndDiscountTest |
| FR-ADM-07 | D1 | Implemented | ManualActivationAndDiscountTest, ManualPromotionTest |
| FR-ADM-08 | D1 | Implemented | DashboardAccessTest, ServiceRequestAdministrationTest |
| FR-ADM-09 | D1 | Implemented | NotificationCenterTest, RequestIntegrationsTest |
| FR-ADM-10 | D1 | Implemented | MetricsDashboardTest |
| FR-ADM-11 | D1 | Implemented | BrokerageTermsTest |
| FR-ADM-12 | D1 | Implemented | AuditExportLimitsTest, StaffCustomerAdministrationTest, StaffInvitationTest |
| FR-ADM-13 | D2 | Social publication queue built (closed gate `social_publication`); payments, receipts, account transactions, export and reconciliation built (closed gate `payments`). Real gateway drivers need the provider documents (GAP-011, GAP-012) | SocialPublicationTest, FeaturingPaymentAndAdministrationTest |
| FR-ADM-14 | D3 | Built; closed gate `investments` | OpportunityInterestTest, ProjectPublicationTest |
| FR-ADM-15 | Existing | Implemented (banners, customer administration, campaigns); parity with the legacy system unverified (GAP-013) | BannerTest, StaffCustomerAdministrationTest |
| FR-PAY-01 | D2 | Built; closed gate `payments`. Real gateway drivers need the provider documents (GAP-011, GAP-012) | PackagePaymentTest, FeaturingPaymentAndAdministrationTest |
| FR-PAY-02 | D2 | Built; closed gate `payments`. Real gateway drivers need the provider documents (GAP-011, GAP-012); Paymera is disabled by default (`PAYMENT_PAYMERA_ENABLED`) | PackagePaymentTest |
| FR-PAY-03 | D2 | Built; closed gate `payments`. Real gateway drivers need the provider documents (GAP-011, GAP-012). Paid promotion (D3) is separate | PackagePaymentTest, FeaturingPaymentAndAdministrationTest |
| FR-PAY-04 | D2 | Built; closed gate `payments`. Real gateway drivers need the provider documents (GAP-011, GAP-012) | PackagePaymentTest, FeaturingPaymentAndAdministrationTest |
| FR-PAY-05 | D1 | Satisfied: no Syriatel Cash, MTN Cash or Fatora code, route or payment method | LegacyPaymentMethodsAbsentTest |
| FR-NTF-01 | D1 | Implemented | SeekerRequestTest, RequestOffersTest, ContinuationAndDigestTest, RequestInboxTest, NotificationCenterTest |
| FR-NTF-02 | D1 | Implemented | ListingPublicationWorkflowTest, MyListingsTest, NotificationActionsTest |
| FR-NTF-03 | D1 | Implemented | LifecycleCommandTest |
| FR-NTF-04 | D1 | Implemented | ServiceRequestAdministrationTest |
| FR-NTF-05 | D1 | Implemented | NotificationCenterTest |
| FR-NTF-06 | D1 | Implemented | NotificationCenterTest |

## Functional requirements (79 source identifiers)

The endpoint, permission and test-case columns below are the original engineering mapping and source scenarios (TS-xx). The current state and real test classes are in the section above.

| Requirement ID | Business rule | Use case | Module | Database entity | API endpoint (planned) | Permission (planned) | Test case (source scenario; planned) | Delivery phase (source) |
| --- | --- | --- | --- | --- | --- | --- | --- | --- |
| FR-AUTH-01 | BR-29 | UC-06 | M01 Identity; M06 Search | None for anonymous read | /api/v1/public/* | Public | TS-06-01 | D1 |
| FR-AUTH-02 | BR-33 | UC-01 | M01 Identity | User, OtpChallenge, StaffUser, ConsentRecord | /api/v1/mobile/auth/*; /api/v1/admin/auth/* | Own identity; staff session + MFA | TS-01-01 | D1 |
| FR-AUTH-03 | BR-33 | UC-01 | M01 Identity | User, OtpChallenge, StaffUser, ConsentRecord | /api/v1/mobile/auth/*; /api/v1/admin/auth/* | Own identity; staff session + MFA | TS-01-01 | D1 |
| FR-AUTH-04 | BR-13, BR-16, BR-36 | UC-02، UC-21 | M01 Identity | User, OtpChallenge, StaffUser, ConsentRecord | /api/v1/mobile/auth/*; /api/v1/admin/auth/* | Own identity; staff session + MFA | TS-02-01، TS-21-01 | D1; developer/company selection D3 (UC-02) |
| FR-AUTH-05 | BR-33 | UC-03 | M01 Identity | User, OtpChallenge, StaffUser, ConsentRecord | /api/v1/mobile/auth/*; /api/v1/admin/auth/* | Own identity; staff session + MFA | TS-03-01 | D1 |
| FR-AUTH-06 | BR-33 | UC-03 | M01 Identity; M04 Catalog; M15 Content | User preferred language; localized references | Profile/catalog/content read paths | Own preference; catalog/content manage | TS-03-01 | D1 |
| FR-AUTH-07 | — | UC-04 | M01 Identity; consuming domains | AccountDeletionRequest and anonymized references | /api/v1/mobile/account | Own account + explicit confirmation/OTP | TS-04-01 | D1 |
| FR-AUTH-08 | BR-33 | UC-01 | M01 Identity; M15 Content | ConsentRecord; approved policy publication | Public privacy/terms; consent on registration | Public read; own consent | TS-01-01 | D1 |
| FR-AUTH-09 | BR-34 | UC-48 | M01 Identity | User, OtpChallenge, StaffUser, ConsentRecord | /api/v1/mobile/auth/*; /api/v1/admin/auth/* | Own identity; staff session + MFA | TS-48-01 | D1 |
| FR-SRCH-01 | BR-26, BR-27, BR-29 | UC-06، UC-34 | M06 Search | Eligible listing read model, Favorite | /api/v1/public/listings; /api/v1/mobile/favorites | Public eligible data; own favorites | TS-06-01، TS-34-01 | D1 |
| FR-SRCH-02 | BR-29 | UC-06، UC-40 | M06 Search | Eligible listing read model, Favorite | /api/v1/public/listings; /api/v1/mobile/favorites | Public eligible data; own favorites | TS-06-01، TS-40-01 | D1 |
| FR-SRCH-03 | BR-29 | UC-06 | M06 Search | Eligible listing read model, Favorite | /api/v1/public/listings; /api/v1/mobile/favorites | Public eligible data; own favorites | TS-06-01 | D1 |
| FR-SRCH-04 | BR-03 | UC-07 | M06 Search | Eligible listing read model, Favorite | /api/v1/public/listings; /api/v1/mobile/favorites | Public eligible data; own favorites | TS-07-01 | D1 |
| FR-SRCH-05 | — | UC-08 | M06 Search; M16 Analytics | Public office contact; contact-click event | Public office listing contact action | Public office number only | TS-08-01 | D1 |
| FR-SRCH-06 | BR-03, BR-04 | UC-09 | M09 Brokerage | Inquiry, FollowUpAssignment | /api/v1/mobile/inquiries | Authenticated seeker; assigned follow-up | TS-09-01 | D1 |
| FR-SRCH-07 | — | UC-10 | M06 Search | Eligible listing read model, Favorite | /api/v1/public/listings; /api/v1/mobile/favorites | Public eligible data; own favorites | TS-10-01 | D1 |
| FR-SRCH-08 | — | UC-10 | M06 Search | Eligible listing read model, Favorite | /api/v1/public/listings; /api/v1/mobile/favorites | Public eligible data; own favorites | TS-10-01 | D1 |
| FR-SRCH-09 | BR-03, BR-23 | UC-11، UC-35 | M07 Moderation | ListingReport | /api/v1/mobile/listing-reports | Authenticated reporter; unique report policy | TS-11-01، TS-35-01 | D1 |
| FR-SRCH-10 | BR-16 | UC-25 | M03 Organizations; M06 Search | OrganizationProfile + eligible listings | /api/v1/public/offices/{slug} | Public safe fields only | TS-25-01 | D1 |
| FR-REQ-01 | BR-06, BR-07, BR-09, BR-38 | UC-12، UC-37 | M08 PropertyRequests | PropertyRequest, RequestCriteria, RequestMatch, PropertyOffer | /api/v1/mobile/requests; /api/v1/admin/requests | Own request; requests.* + assignment | TS-12-01، TS-37-01 | D1 |
| FR-REQ-02 | BR-06, BR-07, BR-09 | UC-12 | M08 PropertyRequests | PropertyRequest, RequestCriteria, RequestMatch, PropertyOffer | /api/v1/mobile/requests; /api/v1/admin/requests | Own request; requests.* + assignment | TS-12-01 | D1 |
| FR-REQ-03 | BR-09 | UC-13 | M08 PropertyRequests | PropertyRequest, RequestCriteria, RequestMatch, PropertyOffer | /api/v1/mobile/requests; /api/v1/admin/requests | Own request; requests.* + assignment | TS-13-01 | D1 |
| FR-REQ-04 | BR-32 | UC-14، UC-53 | M08 PropertyRequests | PropertyRequest, RequestCriteria, RequestMatch, PropertyOffer | /api/v1/mobile/requests; /api/v1/admin/requests | Own request; requests.* + assignment | TS-14-01، TS-53-01 | D1 |
| FR-REQ-05 | BR-07, BR-32 | UC-14، UC-38 | M08 PropertyRequests | PropertyRequest, RequestCriteria, RequestMatch, PropertyOffer | /api/v1/mobile/requests; /api/v1/admin/requests | Own request; requests.* + assignment | TS-14-01، TS-38-01 | D1 |
| FR-REQ-06 | BR-10 | UC-15 | M08 PropertyRequests | PropertyRequest, RequestCriteria, RequestMatch, PropertyOffer | /api/v1/mobile/requests; /api/v1/admin/requests | Own request; requests.* + assignment | TS-15-01 | D1 |
| FR-LST-01 | BR-01, BR-02, BR-03, BR-23, BR-24, BR-25 | UC-17 | M05 Listings; M07 Moderation | Listing, ListingRevision, ListingImage, AvailabilityCheck | /api/v1/mobile/listings; /api/v1/admin/reviews | Own listing; listings.* + state/entitlement | TS-17-01 | D1 |
| FR-LST-02 | BR-01, BR-02, BR-03, BR-23, BR-24, BR-25 | UC-07، UC-17 | M05 Listings; M07 Moderation | Listing, ListingRevision, ListingImage, AvailabilityCheck | /api/v1/mobile/listings; /api/v1/admin/reviews | Own listing; listings.* + state/entitlement | TS-07-01، TS-17-01 | D1 |
| FR-LST-03 | BR-12, BR-23, BR-25 | UC-23 | M05 Listings; M07 Moderation | Listing, ListingRevision, ListingImage, AvailabilityCheck | /api/v1/mobile/listings; /api/v1/admin/reviews | Own listing; listings.* + state/entitlement | TS-23-01 | D1 |
| FR-LST-04 | BR-03, BR-12, BR-22, BR-23, BR-25 | UC-18، UC-23، UC-35 | M05 Listings; M07 Moderation | Listing, ListingRevision, ListingImage, AvailabilityCheck | /api/v1/mobile/listings; /api/v1/admin/reviews | Own listing; listings.* + state/entitlement | TS-18-01، TS-23-01، TS-35-01 | D1 |
| FR-LST-05 | BR-22, BR-23 | UC-18 | M05 Listings; M07 Moderation | Listing, ListingRevision, ListingImage, AvailabilityCheck | /api/v1/mobile/listings; /api/v1/admin/reviews | Own listing; listings.* + state/entitlement | TS-18-01 | D1 |
| FR-LST-06 | BR-19, BR-20, BR-21, BR-22 | UC-19 | M05 Listings; M07 Moderation | Listing, ListingRevision, ListingImage, AvailabilityCheck | /api/v1/mobile/listings; /api/v1/admin/reviews | Own listing; listings.* + state/entitlement | TS-19-01 | D1 |
| FR-LST-07 | BR-22, BR-23 | UC-18 | M05 Listings; M07 Moderation | Listing, ListingRevision, ListingImage, AvailabilityCheck | /api/v1/mobile/listings; /api/v1/admin/reviews | Own listing; listings.* + state/entitlement | TS-18-01 | D1 |
| FR-LST-08 | BR-01, BR-02, BR-03, BR-23, BR-24, BR-25 | UC-05، UC-17 | M05 Listings; M07 Moderation | Listing, ListingRevision, ListingImage, AvailabilityCheck | /api/v1/mobile/listings; /api/v1/admin/reviews | Own listing; listings.* + state/entitlement | TS-05-01، TS-17-01 | D1 |
| FR-LST-09 | BR-31 | UC-20، UC-24 | M05 Listings; M07 Moderation | Listing, ListingRevision, ListingImage, AvailabilityCheck | /api/v1/mobile/listings; /api/v1/admin/reviews | Own listing; listings.* + state/entitlement | TS-20-01، TS-24-01 | D1 office credits; D2 owner paid feature (FR text) |
| FR-LST-10 | BR-03, BR-23 | UC-35، UC-54 | M05 Listings; M07 Moderation | Listing, ListingRevision, ListingImage, AvailabilityCheck | /api/v1/mobile/listings; /api/v1/admin/reviews | Own listing; listings.* + state/entitlement | TS-35-01، TS-54-01 | D1 |
| FR-OFC-01 | BR-13, BR-16, BR-24, BR-34 | UC-05، UC-21، UC-36 | M03 Organizations; M07 Moderation | Organization, VerificationDocument, VerificationRequest | Mobile office enrollment; admin verification | Own enrollment; organizations.verify + private document audit | TS-05-01، TS-21-01، TS-36-01 | D1 |
| FR-OFC-02 | BR-12, BR-13, BR-14 | UC-22 | M03 Organizations; M10 Subscriptions | Organization, Subscription, PackageVersion | /api/v1/mobile/organizations; /api/v1/admin/subscriptions | Organization owner; organizations.verify/packages.manage | TS-22-01 | D1 |
| FR-OFC-03 | BR-16 | UC-24، UC-25 | M03 Organizations; M10 Subscriptions | Organization, Subscription, PackageVersion | /api/v1/mobile/organizations; /api/v1/admin/subscriptions | Organization owner; organizations.verify/packages.manage | TS-24-01، TS-25-01 | D1 |
| FR-OFC-04 | BR-15, BR-35 | UC-55 | M03 Organizations; M10 Subscriptions | Organization, Subscription, PackageVersion | /api/v1/mobile/organizations; /api/v1/admin/subscriptions | Organization owner; organizations.verify/packages.manage | TS-55-01 | D1 |
| FR-OFC-05 | BR-15, BR-35 | UC-55 | M03 Organizations; M10 Subscriptions | Organization, Subscription, PackageVersion | /api/v1/mobile/organizations; /api/v1/admin/subscriptions | Organization owner; organizations.verify/packages.manage | TS-55-01 | D1 |
| FR-OFC-06 | BR-16, BR-34 | UC-25، UC-36 | M03 Organizations; M10 Subscriptions | VerificationDecision + package entitlement | Public office/listing resources | Public calculated badge; no private evidence | TS-25-01، TS-36-01 | D1 |
| FR-OFC-07 | BR-11, BR-17, BR-30, BR-31 | UC-26 | M10 Subscriptions; M11 Payments | Subscription, Payment, Receipt | Mobile subscription checkout | Organization owner; verified provider | TS-26-01 | D2 |
| FR-OFC-08 | BR-37 | UC-27، UC-50 | M10 Subscriptions | SocialPublicationRequest, FeatureUsage | Mobile social publication selection; admin queue | Own quota; social_publications.manage | TS-27-01، TS-50-01 | D2 |
| FR-OFC-09 | BR-31 | UC-28 | M10 Subscriptions; M11 Payments | Promotion, Payment | Mobile paid promotion checkout | Organization owner + verified payment | TS-28-01 | D3 |
| FR-OFC-10 | — | UC-29 | M03 Organizations; M05 Listings; M10 Subscriptions | Existing organization-owned entities | /api/v1/office/* | Independent office permission and ownership scope | TS-29-01 | D3 |
| FR-INV-01 | BR-16, BR-34, BR-36 | UC-30، UC-36 | M13 Investments; M03 Organizations | DevelopmentProject, ProjectUnit, InvestmentOpportunity, InvestmentInterest | /api/v1/public/projects; /api/v1/mobile/interests; /api/v1/admin/investments | Public approved content; owner/reviewer; restricted interest export | TS-30-01، TS-36-01 | D3 |
| FR-INV-02 | BR-26, BR-27, BR-34 | UC-31، UC-51 | M13 Investments; M03 Organizations | DevelopmentProject, ProjectUnit, InvestmentOpportunity, InvestmentInterest | /api/v1/public/projects; /api/v1/mobile/interests; /api/v1/admin/investments | Public approved content; owner/reviewer; restricted interest export | TS-31-01، TS-51-01 | D3 |
| FR-INV-03 | BR-27, BR-34 | UC-32، UC-51 | M13 Investments; M03 Organizations | DevelopmentProject, ProjectUnit, InvestmentOpportunity, InvestmentInterest | /api/v1/public/projects; /api/v1/mobile/interests; /api/v1/admin/investments | Public approved content; owner/reviewer; restricted interest export | TS-32-01، TS-51-01 | D3 |
| FR-INV-04 | BR-26, BR-27, BR-34 | UC-33، UC-51 | M13 Investments; M03 Organizations | DevelopmentProject, ProjectUnit, InvestmentOpportunity, InvestmentInterest | /api/v1/public/projects; /api/v1/mobile/interests; /api/v1/admin/investments | Public approved content; owner/reviewer; restricted interest export | TS-33-01، TS-51-01 | D3 |
| FR-INV-05 | BR-26, BR-27 | UC-34 | M13 Investments; M03 Organizations | DevelopmentProject, ProjectUnit, InvestmentOpportunity, InvestmentInterest | /api/v1/public/projects; /api/v1/mobile/interests; /api/v1/admin/investments | Public approved content; owner/reviewer; restricted interest export | TS-34-01 | D3 |
| FR-INV-06 | BR-26, BR-27 | UC-31، UC-33، UC-34 | M13 Investments; M03 Organizations | DevelopmentProject, ProjectUnit, InvestmentOpportunity, InvestmentInterest | /api/v1/public/projects; /api/v1/mobile/interests; /api/v1/admin/investments | Public approved content; owner/reviewer; restricted interest export | TS-31-01، TS-33-01، TS-34-01 | D3 |
| FR-SRV-01 | BR-28 | UC-16 | M12 Services | ServiceRequest, ServiceAssignment, ServiceStatusHistory | /api/v1/mobile/service-requests; /api/v1/admin/service-requests | Own request; assigned support | TS-16-01 | D1 |
| FR-SRV-02 | BR-28 | UC-16، UC-44 | M12 Services | ServiceRequest, ServiceAssignment, ServiceStatusHistory | /api/v1/mobile/service-requests; /api/v1/admin/service-requests | Own request; assigned support | TS-16-01، TS-44-01 | D1 |
| FR-ADM-01 | BR-03, BR-23 | UC-35 | M07 Moderation | ReviewTask, ReviewLock, ReviewDecision | /api/v1/admin/reviews | listings.review/approve/reject | TS-35-01 | D1 |
| FR-ADM-02 | BR-06, BR-07, BR-38 | UC-37، UC-38 | M08 PropertyRequests | PropertyRequest, RequestAssignment, RequestTimeline | /api/v1/admin/requests | requests.*; offers.send; assignment | TS-37-01، TS-38-01 | D1 |
| FR-ADM-03 | BR-03, BR-04, BR-05, BR-34 | UC-09، UC-39 | M09 Brokerage | Inquiry, Deal, Commission, CommissionCollection | /api/v1/admin/inquiries; deals; commissions | Assigned follow-up/admin; deals.create/commissions.collect | TS-09-01، TS-39-01 | D1 |
| FR-ADM-04 | — | UC-40 | M04 Catalog; M18 Settings | AttributeDefinition, AttributeOption, geography, ExchangeRate | /api/v1/admin/catalog; exchange-rates | catalog.manage; exchange_rates.manage | TS-40-01 | D1 |
| FR-ADM-05 | BR-11, BR-12, BR-13 | UC-41 | M10 Subscriptions | Package, PackageVersion, TrialEligibility | /api/v1/admin/packages | packages.manage; trials.manage | TS-41-01 | D1 |
| FR-ADM-06 | BR-11, BR-17, BR-30, BR-31 | UC-26، UC-42 | M10 Subscriptions | SpecialDiscount | /api/v1/admin/discounts | discounts.create; office-specific visibility | TS-26-01، TS-42-01 | D1 |
| FR-ADM-07 | — | UC-43 | M10 Subscriptions | Subscription, Promotion, SubscriptionEvent | Admin manual activation/promotion commands | subscriptions.activate_manually; promotions.activate_manually | TS-43-01 | D1 |
| FR-ADM-08 | BR-28 | UC-44 | M12 Services | ServiceRequest, ServiceAssignment, ServiceNote | /api/v1/admin/service-requests | service_requests.*; assigned support | TS-44-01 | D1 |
| FR-ADM-09 | BR-33 | UC-45 | M14 Notifications | NotificationCampaign, CampaignRecipient, NotificationDelivery | /api/v1/admin/campaigns | campaigns.manage/send | TS-45-01 | D1 |
| FR-ADM-10 | BR-38 | UC-46 | M16 Analytics | AnalyticsEvent, DailyAggregate, MetricSnapshot | /api/v1/admin/metrics; reports | analytics.view/export | TS-46-01 | D1 |
| FR-ADM-11 | BR-01, BR-02, BR-03, BR-23, BR-24, BR-25 | UC-17، UC-47 | M09 Brokerage | BrokerageTermsVersion, BrokerageConsent | Admin terms versions; owner consent | brokerage_terms.manage; own immutable consent | TS-17-01، TS-47-01 | D1 |
| FR-ADM-12 | BR-16, BR-34 | UC-36، UC-48 | M02 AccessControl; M17 Audit; M01 Identity | StaffUser, Role, Permission, AuditLog, SensitiveAccessLog | Admin staff/permissions/audit; separate sensitive reveal | staff.*; permissions.manage; audit.*; sensitive_data.reveal | TS-36-01، TS-48-01 | D1 |
| FR-ADM-13 | BR-31, BR-37 | UC-49، UC-50 | M11 Payments; M10 Subscriptions | Payment, Receipt, AccountTransaction, SocialPublicationRequest | Admin payments/reconciliation; social publication queue | payments.*; social_publications.manage | TS-49-01، TS-50-01 | D2 |
| FR-ADM-14 | BR-26, BR-27, BR-34 | UC-33، UC-51 | M13 Investments; M07 Moderation | DevelopmentProject, InvestmentOpportunity, InvestmentInterest | Admin investments/review; authorized interest export | investments.review/publish_inside; investment_interests.export | TS-33-01، TS-51-01 | D3 |
| FR-ADM-15 | — | UC-52 | M15 Content; M01 Identity; M14 Notifications | Banner, ContentPublication, User, NotificationCampaign | Admin content/customer support/campaigns | content.manage; customers.*; campaigns.* | TS-52-01 | Existing |
| FR-PAY-01 | BR-11, BR-17, BR-30, BR-31 | UC-26 | M11 Payments; M10 Subscriptions | Payment, PaymentWebhookEvent, Receipt, ExchangeRateSnapshot | /api/v1/mobile/payments; provider callbacks; /api/v1/admin/payments | Payment owner; verified provider; payments.* | TS-26-01 | D2 |
| FR-PAY-02 | BR-11, BR-17, BR-30, BR-31 | UC-26 | M11 Payments; M10 Subscriptions | Payment, PaymentWebhookEvent, Receipt, ExchangeRateSnapshot | /api/v1/mobile/payments; provider callbacks; /api/v1/admin/payments | Payment owner; verified provider; payments.* | TS-26-01 | D2 |
| FR-PAY-03 | BR-31 | UC-20، UC-28 | M11 Payments; M10 Subscriptions | Payment, PaymentWebhookEvent, Receipt, ExchangeRateSnapshot | /api/v1/mobile/payments; provider callbacks; /api/v1/admin/payments | Payment owner; verified provider; payments.* | TS-20-01، TS-28-01 | D2 |
| FR-PAY-04 | BR-11, BR-17, BR-30, BR-31 | UC-20، UC-26، UC-49 | M11 Payments; M10 Subscriptions | Payment, PaymentWebhookEvent, Receipt, ExchangeRateSnapshot | /api/v1/mobile/payments; provider callbacks; /api/v1/admin/payments | Payment owner; verified provider; payments.* | TS-20-01، TS-26-01، TS-49-01 | D2 |
| FR-PAY-05 | — | — | M11 Payments (scope restriction) | None in Foundation | No legacy payment routes | Legacy methods unavailable | فحص | D1 |
| FR-NTF-01 | BR-32 | UC-14، UC-53 | M14 Notifications | Notification, DeviceToken, NotificationDelivery | /api/v1/mobile/notifications; /api/v1/admin/notifications | Own inbox; campaigns.* for authorized dispatch | TS-14-01، TS-53-01 | D1 |
| FR-NTF-02 | BR-19, BR-20, BR-21, BR-22 | UC-19 | M14 Notifications | Notification, DeviceToken, NotificationDelivery | /api/v1/mobile/notifications; /api/v1/admin/notifications | Own inbox; campaigns.* for authorized dispatch | TS-19-01 | D1 |
| FR-NTF-03 | BR-12, BR-13, BR-14 | UC-22 | M14 Notifications | Notification, DeviceToken, NotificationDelivery | /api/v1/mobile/notifications; /api/v1/admin/notifications | Own inbox; campaigns.* for authorized dispatch | TS-22-01 | D1 |
| FR-NTF-04 | BR-28 | UC-16 | M14 Notifications | Notification, DeviceToken, NotificationDelivery | /api/v1/mobile/notifications; /api/v1/admin/notifications | Own inbox; campaigns.* for authorized dispatch | TS-16-01 | D1 |
| FR-NTF-05 | — | — | M14 Notifications | Notification, DeviceToken, NotificationDelivery | /api/v1/mobile/notifications; /api/v1/admin/notifications | Own inbox; campaigns.* for authorized dispatch | فحص | D1 |
| FR-NTF-06 | BR-33 | UC-03 | M14 Notifications | Notification, DeviceToken, NotificationDelivery | /api/v1/mobile/notifications; /api/v1/admin/notifications | Own inbox; campaigns.* for authorized dispatch | TS-03-01 | D1 |

## Nonfunctional requirements

All business/security/production acceptance here remains planned. Foundation tests establish only their narrow exercised behavior.

| Requirement ID | Business rule / acceptance | Use case | Module | Database entity | API endpoint | Permission | Test case (planned) | Delivery phase |
| --- | --- | --- | --- | --- | --- | --- | --- | --- |
| NFR-PERF-01 | Compressed thumbnail/medium/full images, lazy loading | UC-07,17,23 | Listings; media | ListingImage | Public image resources; authorized upload | Public derivatives; own upload | Image validation/derivative tests; weak-network client acceptance | Applicable release |
| NFR-PERF-02 | API p95 ≤1.5s normal operation | Cross-cutting | All | Actual query paths | All | Endpoint policy | Production-like measured load profile; GAP-015 | Applicable release |
| NFR-PERF-03 | Pagination and lazy images | UC-06 | Search | Eligible read queries | Public listings | Public safe data | Pagination/query-count tests | D1 |
| NFR-PERF-04 | Cached home ≤3s on 3G | UC-06 | Search; Content | Cache/read models | Public home data | Public safe data | API/cache tests plus client network acceptance | D1 |
| NFR-USE-01 | INSIDE visual identity | UI use cases | Client responsibility; backend safe contracts | None | API data support only | As endpoint | Client design acceptance; no backend implementation claim | Source release scope |
| NFR-USE-02 | Seven D1 screens; remaining redesign D2 | UI use cases | Client responsibility | None | Versioned API support | As endpoint | Client screen acceptance | D1/D2 as source |
| NFR-USE-03 | RTL/LTR by language | UC-03 | Client; Identity/Catalog localization data | Language/reference translations | Profile/catalog | Own preference/admin catalog | Locale data tests plus UI acceptance | Applicable release |
| NFR-PLT-01 | Android/direct APK/web | Client distribution | Client responsibility | None | Native tokens/public APIs | As endpoint | Client/device acceptance | Source release scope |
| NFR-PLT-02 | iOS when Apple account ready | Client distribution | Client responsibility | None | Native tokens/public APIs | As endpoint | iOS acceptance | D1 or D2 per source |
| NFR-PLT-03 | Modern desktop admin/office browser | UC-29,48 | Identity; office consumers | Sessions | Admin; office D3 | Staff MFA; office policy | Browser/CORS/CSRF acceptance | Admin D1; office D3 |
| NFR-SEC-01 | TLS all communication | Cross-cutting | Infrastructure | None | All deployed APIs/storage links | As endpoint | TLS deployment checks | Before production |
| NFR-SEC-02 | RBAC UI/API | UC-48 | AccessControl | Roles/permissions | Admin/office | Granular + record policy | Horizontal/vertical escalation tests | D1; office D3 |
| NFR-SEC-03 | No private phone/documents in mobile APIs; private temporary files | UC-07,36 | Identity; Organizations; Listings | PII/private evidence | Public/mobile safe resources; admin evidence | Separate staff evidence/reveal grants | API leakage and expired/private URL tests | D1; D3 kinds |
| NFR-SEC-04 | OTP phone/device/IP rate limits | UC-01 | Identity | OtpChallenge, AuthenticationAttempt | Mobile auth | Anonymous challenge throttled | Atomic phone/IP/device rate-limit tests | D1 |
| NFR-SEC-05 | Staff MFA; one-way passwords | UC-48 | Identity; AccessControl | StaffUser, session | Admin auth/protected APIs | Staff session + MFA | Password-only/MFA bypass/guard-isolation tests | D1 |
| NFR-SEC-06 | Immutable action/access logs ≥1 year | UC-48 | Audit | AuditLog, SensitiveAccessLog | Admin audit/reveal | audit.*; sensitive_data.reveal | Update/delete denial; redaction; retention controls | D1 |
| NFR-PRV-01 | Public privacy policy; irreversible in-app account deletion | UC-01,04 | Identity; consuming modules | ConsentRecord, AccountDeletionRequest | Public policy; own deletion | Own identity + OTP | Device/token revocation, close/archive/anonymize tests | D1 |
| NFR-PRV-02 | Default phone masking; authorized reveal logged | UC-38,39,44 | Audit; Identity; consumers | SensitiveAccessLog | Separate admin sensitive reveal | sensitive_data.reveal + record policy | Reviewer/sales denial; authorized access audit | D1 |
| NFR-REL-01 | Daily DB/images backup; periodic restore | Cross-cutting | Operations | DB/private/public media | No business API | Restricted operators | Restore drills with verified retention | Before production |
| NFR-REL-02 | ≥99.5% monthly availability | Cross-cutting | Operations | None | Health/production probes | Probe configuration | Monitoring evidence over defined window | Production measurement |
| NFR-REL-03 | Idempotent recurring tasks; no duplicate notifications | UC-15,19,53–55 | Jobs; Notifications; owners | Unique task/delivery keys | Scheduled jobs | Worker identity/domain policy | Job retries, concurrent workers, deduplication | D1 onward |
| NFR-MNT-01 | Dynamic catalog/packages/FX/disclaimers | UC-40,41,47 | Catalog; Subscriptions; Settings; Investments | Typed reference/version records | Admin configuration | Owner-specific manage permissions | Type validation/history/cache invalidation | D1; D3 disclaimer |
| NFR-MNT-02 | Modular separation; future cities/providers | Cross-cutting | All | Explicit ownership | Owner API contracts | As endpoint | Dependency/DAG checks; provider contract tests | Foundation onward |
| NFR-SCL-01 | Growth without redesign; storage/CDN | Cross-cutting | Infrastructure; Search; Listings | Indexed query/media records | Query/upload resources | As endpoint | Load/queue/storage tests; no unmeasured SLA claim | Applicable release |
| NFR-OBS-01 | Genuine acceptance, subscriptions, publication, inquiries, deals, review/first-offer/trial events from launch | UC-37–39,46,53–55 | Analytics; event owners | AnalyticsEvent, DailyAggregate | Authorized metrics | analytics.view/export | Unique business-event replay and KPI classification | D1 onward |

Every functional requirement now names its executable test classes in [Implementation status and executable evidence](#implementation-status-and-executable-evidence), and CI runs them on SQLite and MySQL 8.4 for each change. Nonfunctional requirements that can only be measured under production load remain open: performance (NFR-PERF-02), availability (NFR-REL-02) and restore drills (NFR-REL-01). See GAP-015 and DEPLOYMENT.md §7–§8. The basic TS-xx-01 scenarios above are not a complete regression suite, and a module is never complete just because its package or shell exists.
