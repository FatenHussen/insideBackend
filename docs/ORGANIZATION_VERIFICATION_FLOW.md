# Organization verification flow

The customer identity remains the owner; conversion to an office creates no
second user. One organization can carry separate office, developer and
investment-company capabilities. Phase 02 activates only
`real_estate_office`; D3 capabilities remain inactive and have no endpoints.

```text
draft / rejected / changes_requested
  -> pending (snapshot profile_version + current document versions)
  -> verified | rejected | changes_requested
```

Submission requires a current commercial-registration/license document. Each
resubmission receives a monotonically increasing submission version. Decisions
lock the request and organization rows, require the request still be pending,
and recheck the profile version. A unique decision constraint prevents two
reviewers from committing conflicting outcomes. Rejection/change requests
require a reason and allow profile/document correction followed by resubmission.

Verified office capability is necessary but not sufficient for publication.
Listings and Subscriptions are not implemented. Public resources therefore
always return `verified_badge_eligible=false`; a future subscription entitlement
must be combined with verification before showing the badge.
