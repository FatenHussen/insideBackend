# Phase 01 initial HTTP contract

Defined before controller implementation; final schemas appear in openapi.yaml. Use existing success/error envelopes and request IDs.

| Method/path under /api/v1 | Request | Response |
| --- | --- | --- |
| POST mobile/auth/register/otp/request | phone, device_id UUID; phone must be new | 202 challenge_id, expires_in, resend_after; 409 PHONE_ALREADY_REGISTERED |
| POST mobile/auth/register/otp/verify | challenge_id, code, device_id, accepted_privacy_version, accepted_terms_version; optional display_name | 200 token shown once, user, is_new_user=true |
| POST mobile/auth/login/otp/request | phone, device_id UUID; phone must already be registered | 202 challenge_id, expires_in, resend_after; 404 PHONE_NOT_REGISTERED |
| POST mobile/auth/login/otp/verify | challenge_id, code six-digit string, device_id | 200 token shown once, user, is_new_user=false |
| POST mobile/auth/otp/request | phone, device_id UUID | Legacy unified OTP: 202 challenge_id, expires_in, resend_after; never code |
| POST mobile/auth/otp/verify | challenge_id, code six-digit string, device_id; display_name and accepted_privacy_version/accepted_terms_version for new account | Legacy unified OTP: 200 token shown once, user, is_new_user |
| GET mobile/auth/me; GET mobile/profile | Customer bearer | 200 own profile: `phone` (full E.164, owner only) and `phone_masked` |
| POST mobile/auth/logout | Customer bearer | 200 revoke current token/device |
| GET mobile/auth/devices | Customer bearer | Own devices only |
| DELETE mobile/auth/devices/{id} | Owned UUID | 200 revoke device tokens; other owner404 |
| PATCH mobile/profile | display_name, optional email, preferred_language, marketing_opt_in, requested_account_types; optional multipart profile_image | 200 own safe fields; security/phone fields prohibited |
| GET mobile/profile/image | Customer bearer | Authorized own image only |
| POST mobile/profile/phone/request-change | phone, device_id | 202 purpose/customer-bound challenge |
| POST mobile/profile/phone/confirm-change | challenge_id, code, device_id | 200 verified phone changed |
| POST mobile/account/deletion/request | confirmation=true, device_id | 202 identity-bound deletion challenge |
| POST mobile/account/deletion/confirm | confirmation=true, challenge_id, code, device_id | 202 irreversible local deactivation/revocation, integration_status=pending |
| GET public/legal-documents | None | Published configured privacy/terms URL+version, or503 when unavailable |

OTP invalid/expired/replayed/binding errors422; cooldown/limits/lockout429+Retry-After; missing SMS/legal publication503; inactive identity403. No arbitrary token expiry (FR-AUTH02 acceptance6). Approved legal versions/URLs must be configured before registration; test fixtures supply versions without inventing a production legal policy. Corporate account type requests do not grant verification or publication rights; actual organization workflows remain deferred.

Staff cookies use web middleware and official /sanctum/csrf-cookie plus X-XSRF-TOKEN for mutations. Password login creates pending context only. Staff login/enrollment/confirm/verify/me/logout/password, staff administration, roles/permissions, audit read and typed settings follow the supplied Phase01 registry; final fields and permissions are merged into OpenAPI from owning implementations. No customer token grants staff access.
