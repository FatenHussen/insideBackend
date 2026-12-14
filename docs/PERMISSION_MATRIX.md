# Permission catalog and role matrix

Source baseline: INS-SRS-001 v1.0 §3.9, FR-ADM-12, NFR-SEC-02/05, BR-34, INS-ROL-106/107 and INS-UCS-002, plus Phase 01 specification §§13–14. The Phase 01 catalog below is implemented. Unrelated business grants remain planned.

## Active permissions

The executable allow-list is `Modules/AccessControl/app/Application/PermissionCatalog.php`. Only these permissions are seeded, with guard `staff` and UUID Role/Permission/model pivots. The idempotent seeder creates the five source roles, grants the whole active catalog to `admin`, and grants the other four roles the subset INS-ROL-106 §2.3 assigns them where the owning endpoint exists.

| Permission | Operation | Default role |
| --- | --- | --- |
| staff.view | Staff list/search/detail | admin |
| staff.create | Create an account without roles | admin |
| staff.update | Edit username/full name/optional email | admin |
| staff.suspend / staff.reactivate | Explicit account status action with reason | admin |
| staff.roles.assign | Replace another staff member's roles with reason | admin |
| staff.sessions.revoke | Revoke another staff member's sessions with reason | admin |
| staff.mfa.reset | Reset another staff member's MFA through audited procedure | admin |
| roles.view | Role list/detail | admin |
| roles.manage | Create/rename/delete eligible custom roles | admin |
| permissions.view | List active catalog and UUID identifiers | admin |
| permissions.assign | Assign active permissions to an eligible role, including at role creation; also requires roles.manage | admin |
| customers.view | Customer list/search/detail with masked phone (FR-ADM-15 AC-2) | admin, support |
| customers.suspend / customers.reactivate | Suspend (ends every mobile session) / reactivate with reason; a deletion is never reactivated | admin, support |
| sensitive_data.reveal | Reveal a seeker/owner phone, logged before release; the customer path also requires customers.view | admin, support, follow_up (assigned records only; inert until M08/M09) |
| audit.view | Read-only sanitized action log and access log | admin |
| audit.export | CSV export of the action/access log; each export is itself audited | admin |
| settings.view / settings.manage | Read/update validated authentication settings | admin |
| catalog.view / catalog.manage | Read/manage dynamic geography, types, purposes and attributes | admin |
| organizations.view | Office list/page with evidence metadata and verification history | admin, reviewer, support, sales |
| organizations.review | Verification queue and request detail | admin, reviewer |
| organizations.approve / organizations.reject | Commit version-checked verification decisions | admin, reviewer |
| organizations.documents.view | Read private evidence with immutable access log | admin, reviewer |
| organizations.manage | Suspend/reactivate an office account with reason | admin |
| exchange_rates.view / exchange_rates.manage | Read/append effective-dated rates | admin |
| brokerage_terms.view / .manage / .publish | Read, draft and publish brokerage terms versions | admin |
| packages.view / packages.manage | Read / create and version packages | admin; view also support, sales |
| subscriptions.view / subscriptions.activate_manually | Read subscriptions / manual activation with package, duration and reason | admin; view also support, sales |
| discounts.view / discounts.create | Read / create and revoke office-specific discounts | admin, sales |
| promotions.view / promotions.activate_manually | Read / create and cancel manual office promotions (FR-ADM-07 AC-2) | admin |

There is no role-name bypass in Gate. Spatie permissions and resource policies authorize operations. Only the protected recovery-anchor invariant refers to the admin role. D1 `listings.*`, `listing_reports.manage`, `rejection_reasons.manage`, `requests.*`, `offers.send`, `inquiries.*`, `deals.create`, `commissions.record/collect`, `brokerage_reports.view`, `service_requests.*`, `service_catalog.manage`, `campaigns.*`, `content.*` and `analytics.*` are active and seeded per the role matrix below (record scope: follow-up and support act only on records assigned to them unless they hold the matching `*.view_all`). `payments.*`, `social_publications.manage` and `investments.*` stay unseeded until D2/D3.
### Engineering protections

- Every staff/role authority mutation writes the persistent `access_control_security_locks` mutex row inside a transaction. This serializes final authority and last-admin checks using freshly loaded identities.
- Callers cannot change their own role assignments or a role they hold. Administrative status/session/MFA actions operate on another staff record. Own logout/password change use Identity.
- Target effective permissions and proposed role permissions must be subsets of the actor's effective permissions. No caller grants a permission they do not hold. Requests prohibit privilege mass assignment.
- Built-in role names cannot be renamed/deleted; admin role permissions cannot be edited by API. At least one active admin with critical administration permissions remains. Suspension, demotion and MFA reset protect this recovery anchor.
- Role/permission changes, username/email changes, status changes, administrative revocation and MFA reset increment the affected staff `auth_version` and remove stored sessions. Pending MFA contexts are version-bound too.
- Bootstrap requires hidden interactive credentials and refuses creation when an active admin already exists. The first admin still completes MFA. No real account is seeded.
- Role deletion requires zero staff assignments. Permission keys form a reviewed catalog; the API does not create arbitrary strings. Assignments require reasons and invalidate permission caches.

These are security engineering decisions for least privilege/recoverability. SQLite alone does not certify concurrent SQL locking.

## Single dashboard, permission-driven navigation

Every staff member signs in to the same dashboard. There is no per-role
dashboard and no role-name branching in the client: an administrator creates a
role, grants it any subset of the active catalog, and the dashboard that role
sees follows from those grants alone.

`Modules/AccessControl/app/Application/DashboardCatalog.php` is the declarative
map from dashboard section to the permissions that unlock it. Each section
declares the permissions that reveal it and, per action, the permissions that
enable it. `GET /api/v1/admin/dashboard/capabilities` projects that map through
the signed-in staff member's effective permissions and returns the sections to
render, each action's enabled flag, and the actor's roles and permissions. A
section appears when the actor holds at least one of its view permissions; an
action is enabled only when the actor holds every permission it requires, so
`roles.manage` alone exposes role creation while permission assignment stays
disabled until `permissions.assign` is granted too.

`GET /api/v1/admin/dashboard/overview` returns overview counters. Each counter
is gated by the permission governing reads of the underlying records and is
omitted entirely when that grant is missing, so an absent counter is never
confused with a real zero and no count discloses the size of a collection the
actor may not read. Both endpoints require an authenticated, MFA-complete staff
session and send `Cache-Control: no-store`.

The capability response is a rendering contract, not an authorization decision.
Every endpoint still enforces its own permission and resource policy, so a
client that ignores the contract gains nothing.

Role administration supports the create-role-with-permissions flow directly:
`POST /api/v1/admin/roles` accepts an optional `permission_ids`, requires both
`roles.manage` and `permissions.assign` when it is present, restricts the set to
the active catalog, refuses any permission the actor does not itself hold, and
writes both `role.created` and `role.permissions_changed` audit records. A
rename prohibits `permission_ids` so an authority change can never be smuggled
through an edit. `GET /api/v1/admin/permissions` additionally returns the
catalog grouped by owning module for the role editor's permission picker, and
the role list reports `is_built_in` and `staff_count` so the client can disable
rename/delete on built-in roles and on roles that still have assignments.

## Source role matrix

A check is an allowed role in SRS §3.9, subject to record-level policy, assignment, MFA and phase gates. A dash means denied. Dedicated role files INS-ROL-108–110 remain missing; the SRS/UCS provide the requested fallback.

| SRS operation → proposed permission(s) | admin | reviewer | follow_up | support | sales | Phase |
| --- | --- | --- | --- | --- | --- | --- |
| Metrics/reports → analytics.view, analytics.export | ✓ | — | — | — | — | D1 |
| New/edited/duplicate/reported listing review → listings.review, listings.approve, listings.reject | ✓ | ✓ | — | — | — | D1 |
| Office/developer/company verification → organizations.verify | ✓ | ✓ | — | — | — | D1 office; D3 other kinds |
| Project/opportunity/update review → investments.review | ✓ | ✓ | — | — | — | D3 |
| Request acceptance/rejection/merge → requests.accept, requests.reject, requests.merge | ✓ | — | ✓ | — | — | D1 |
| Assign requests/inquiries → requests.assign, inquiries.assign | ✓ | — | — | — | — | D1 |
| Send offers/follow assigned requests → offers.send, requests.view | ✓ | — | ✓ | — | — | D1 |
| Follow inquiries/record deals/commissions → inquiries.update, deals.create, commissions.record | ✓ | — | ✓ | — | — | D1 |
| Mark offline commission collected → commissions.collect | ✓ | — | ✓ | — | — | D1 |
| Reveal seeker/owner number with log → sensitive_data.reveal | ✓ | — | ✓ | ✓ | — | D1 |
| View private organization evidence with log → verification_documents.view | ✓ | ✓ | — | — | — | D1/D3 kind gate |
| Additional service requests/status → service_requests.view, service_requests.assign, service_requests.update | ✓ | — | — | ✓ | — | D1 |
| Social publication requests → social_publications.manage | ✓ | — | — | ✓ | — | D2 |
| Customer support/suspension/reactivation → customers.view, customers.suspend, customers.reactivate | ✓ | — | — | ✓ | — | Existing support under UC-52; D1 identity integration |
| Special discounts → discounts.create | ✓ | — | — | — | ✓ | D1 |
| Offices/packages read → organizations.view, subscriptions.view | ✓ | — | — | ✓ | ✓ | D1 |
| Packages/trials administration → packages.manage, trials.manage | ✓ | — | — | — | — | D1 |
| Manual activation/promotion → subscriptions.activate_manually, promotions.activate_manually | ✓ | — | — | — | — | D1 |
| Types/attributes/geography/FX → catalog.manage, exchange_rates.manage | ✓ | — | — | — | — | D1 |
| Brokerage terms/version history → brokerage_terms.manage | ✓ | — | — | — | — | D1 |
| Targeted notifications/mass messages/banners → campaigns.manage, campaigns.send, content.manage | ✓ | — | — | — | — | D1 campaign; existing content |
| Payments/receipts/account transactions → payments.view, payments.reconcile, payments.export | ✓ | — | — | — | — | D2 |
| Publish as INSIDE/export investment interest → investments.publish_inside, investment_interests.export | ✓ | — | — | — | — | D3 |
| Staff account/role management → staff.*, roles.view/manage, permissions.view/assign | ✓ | — | — | — | — | D1; explicit active subset above |
| Action/access logs → audit.view, audit.export | ✓ | — | — | — | — | D1 |
| Operational settings → settings.manage | ✓ | — | — | — | — | D1; mapped from administrator scope |

The split into individual permission names is an engineering design; the SRS operation/role grants are the evidence. Suggested permission names from the engineering specification (staff.*, listings.*, requests.*, offers.send, deals.create, commissions.collect, packages.manage, discounts.create, sensitive_data.reveal, audit.view, settings.manage) are retained where applicable.

Reading permission does not imply editing permission. A reviewer may inspect verification evidence but cannot reveal seeker/owner numbers. Sales can read office/package context and create private discounts but cannot read seeker requests. Company publishers cannot directly inspect interested persons (INS-ROL-105 §2.2).

## Record and guard constraints

1. Staff uses a separate session guard, password plus mandatory MFA and CSRF protection. Mobile Sanctum tokens never satisfy administrative authentication.
2. Spatie roles/permissions use the staff guard consistently. UUID staff morph identifiers must be proven before package migrations.
3. Every protected action needs a granular permission and resource eligibility: assignment for follow-up/support resources, correct ownership/organization where relevant, current state and allowed authority.
4. UC-38 uses assigned requests; UC-39 uses assigned inquiries. UC-44 allows support to assign a service request to themselves. Assignment override and cross-record exceptions require explicit documented authority, not a role-name shortcut.
5. Scope queries before pagination and loading. Do not authorize by filtering an already-loaded collection.
6. Sensitive reveal is a separate request. Check both reveal permission and access to the target record; log actor, target, reason/request ID and timestamp without secrets.
7. Staff/permission mutations and revocation emit audit records. INS-ROL-106 explicitly forbids even administrators modifying/deleting audit/access logs or deleting accepted brokerage terms.
8. Customer ownership uses policies; seeker and owner are capabilities of the same individual account. Office multi-employee accounts remain out of scope (SRS Appendix C).
9. D2/D3 permissions grant no access before their delivery gate; installing a package or declaring an identifier does not activate the corresponding module.

## Acceptance tests required in AccessControl

- Same-role cross-record access, unassigned inquiry/request access and unauthorized assignment changes.
- Cross-organization listing/subscription access and office access to private seeker requests.
- Mobile-token-to-admin attempts; password-only staff session before MFA.
- Reviewer/sales phone reveal denial; authorized reveal with an immutable access record; masked default responses.
- Revoked permission/session denial and attempts to grant privileges outside approved authority.
- Administrator audit mutation denial; retained historic terms consent.
- Sensitive exports require their own grant and access audit.

Phase 01 tests in `Modules/AccessControl/tests/Feature/StaffAdministrationTest.php` cover IAM CRUD, unauthorized/vertical/horizontal privilege changes, pending/customer/suspended guard denial, revocation, last-admin protection, MFA reset, safe resources, bound search, UUID pivots, idempotent seeds and noninteractive bootstrap denial. Assignment and organization policies of other business modules remain planned.

## Permission coverage of all modules

| Module | Catalog identifiers | Activation |
| --- | --- | --- |
| M01 Identity | customers.view/suspend/reactivate, sensitive_data.reveal; customer self-service uses ownership | Active: staff customer administration and logged phone reveal |
| M02 AccessControl | Explicit staff.*, roles.*, permissions.* above | Active Phase 01 |
| M03 Organizations | organizations.view/review/approve/reject/documents.view/manage | Active D1 office kind; developer/company kinds D3 |
| M04 Catalog | catalog.view/manage | Active D1 |
| M05 Listings | listings.view/review/approve/reject | Planned D1 |
| M06 Search | Public read; customer favorites use ownership | Planned D1/D3 |
| M07 Moderation | listings.review/approve/reject, organizations.verify, investments.review | Planned D1/D3 |
| M08 PropertyRequests | requests.view/accept/reject/merge/assign, offers.send | Planned D1, assigned records |
| M09 Brokerage | brokerage_terms.view/manage/publish active; inquiries.update/assign, deals.create, commissions.record/collect planned | Terms active D1; inquiry/deal workflows planned |
| M10 Subscriptions | packages.view/manage, subscriptions.view/activate_manually, discounts.view/create, promotions.view/activate_manually active; social_publications.manage planned | Active D1 core and manual office promotion; listing promotion waits for M05; D2 social |
| M11 Payments | payments.view/reconcile/export | Planned D2 |
| M12 Services | service_requests.view/assign/update | Planned D1, assigned records |
| M13 Investments | investments.review/publish_inside, investment_interests.export | Planned D3 |
| M14 Notifications | campaigns.manage/send | Planned D1 |
| M15 Content | content.manage | Planned; legacy evidence unavailable |
| M16 Analytics | analytics.view/export | Planned D1 |
| M17 Audit | audit.view (action and access logs), audit.export | Active |
| M18 Settings | settings.view/manage | Active typed authentication subset |
