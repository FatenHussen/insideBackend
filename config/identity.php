<?php

return [
    'privacy_policy_version' => env('IDENTITY_PRIVACY_POLICY_VERSION'),
    'privacy_policy_url' => env('IDENTITY_PRIVACY_POLICY_URL'),
    'terms_version' => env('IDENTITY_TERMS_VERSION'),
    'terms_url' => env('IDENTITY_TERMS_URL'),
    'otp_secret' => env('IDENTITY_OTP_SECRET'),

    /**
     * UC-48: hours an emailed staff invitation link stays valid. A staff
     * member created without a password sets it through this link; after
     * expiry an administrator resends the invitation.
     */
    'staff_invitation_ttl_hours' => (int) env('STAFF_INVITATION_TTL_HOURS', 72),

    /**
     * Staff accounts created by StaffAccountSeeder (`php artisan db:seed`).
     *
     * Credentials come only from the server's .env, never from code. An entry
     * is created when both its email and password are set; an existing
     * account with the same email or username is left untouched, so a re-run
     * never resets a password. The administrator is created only while no
     * active administrator exists. Remove the passwords from .env after the
     * first seed. Every account must still enroll MFA on first sign-in.
     *
     * Implemented by database/seeders/StaffAccountSeeder.php.
     */
    'seed_staff' => [
        'admin' => [
            'email' => env('INSIDE_SEED_ADMIN_EMAIL'),
            'password' => env('INSIDE_SEED_ADMIN_PASSWORD'),
            'username' => env('INSIDE_SEED_ADMIN_USERNAME'),
            'full_name' => env('INSIDE_SEED_ADMIN_NAME', 'INSIDE Administrator'),
        ],
        'reviewer' => [
            'email' => env('INSIDE_SEED_REVIEWER_EMAIL'),
            'password' => env('INSIDE_SEED_REVIEWER_PASSWORD'),
            'username' => env('INSIDE_SEED_REVIEWER_USERNAME'),
            'full_name' => env('INSIDE_SEED_REVIEWER_NAME', 'Reviewer'),
        ],
        'follow_up' => [
            'email' => env('INSIDE_SEED_FOLLOW_UP_EMAIL'),
            'password' => env('INSIDE_SEED_FOLLOW_UP_PASSWORD'),
            'username' => env('INSIDE_SEED_FOLLOW_UP_USERNAME'),
            'full_name' => env('INSIDE_SEED_FOLLOW_UP_NAME', 'Follow-up'),
        ],
        'support' => [
            'email' => env('INSIDE_SEED_SUPPORT_EMAIL'),
            'password' => env('INSIDE_SEED_SUPPORT_PASSWORD'),
            'username' => env('INSIDE_SEED_SUPPORT_USERNAME'),
            'full_name' => env('INSIDE_SEED_SUPPORT_NAME', 'Support'),
        ],
        'sales' => [
            'email' => env('INSIDE_SEED_SALES_EMAIL'),
            'password' => env('INSIDE_SEED_SALES_PASSWORD'),
            'username' => env('INSIDE_SEED_SALES_USERNAME'),
            'full_name' => env('INSIDE_SEED_SALES_NAME', 'Sales'),
        ],
    ],

    /**
     * Temporary bootstrap OTP while the SMS gateway is not connected.
     * A six-digit value (for example 000000) is used for every phone and no
     * SMS is sent. Ignored in production even if the env var is set.
     */
    'fixed_otp_code' => env('INSIDE_FIXED_OTP_CODE'),

    /**
     * Days a deleted account's phone stays reserved before the same number
     * may register again. Default 30 is an engineering placeholder pending
     * the published retention policy (GAP-014).
     */
    'deleted_phone_reuse_days' => (int) env('INSIDE_DELETED_PHONE_REUSE_DAYS', 30),

    /**
     * Days after a confirmed deletion before the profile's name, email,
     * picture and home region are erased (the `privacy_policy.retention`
     * step). Default 30 follows the phone cooling period until the published
     * retention policy says otherwise (GAP-014).
     */
    'deleted_profile_retention_days' => (int) env('INSIDE_DELETED_PROFILE_RETENTION_DAYS', 30),

    /**
     * Demo customer accounts for the app team and store review. Off by default.
     *
     * While enabled, the phones below get no SMS: their login code is the
     * fixed six-digit `code`, and every other phone keeps the normal SMS path.
     * Rate limits and lockouts still apply. The accounts and their sample
     * content come from database/seeders/DemoAccountSeeder.php, which never
     * runs in production.
     */
    'demo_accounts' => [
        'enabled' => (bool) env('INSIDE_DEMO_ACCOUNTS_ENABLED', false),
        'code' => env('INSIDE_DEMO_OTP_CODE'),
        'phones' => [
            'seeker' => env('INSIDE_DEMO_SEEKER_PHONE'),
            'owner' => env('INSIDE_DEMO_OWNER_PHONE'),
            'office' => env('INSIDE_DEMO_OFFICE_PHONE'),
            'developer' => env('INSIDE_DEMO_DEVELOPER_PHONE'),
            'investment_company' => env('INSIDE_DEMO_COMPANY_PHONE'),
        ],
    ],

    /**
     * OTP SMS delivery (FR-AUTH, FR-NTF-06 AC-2: SMS carries login codes only).
     *
     * `unavailable` (default) refuses to send, so the OTP endpoint answers 503
     * instead of pretending a code was delivered. `http` sends through the
     * operator gateway (Syriatel or MTN Syria bulk SMS) described entirely by
     * the values below. No endpoint or parameter name is assumed: copy each one
     * from the operator's signed API document. Credentials live only in .env.
     */
    'sms' => [
        'driver' => env('SMS_DRIVER', 'unavailable'),
        'message' => env('SMS_OTP_MESSAGE', 'رمز الدخول إلى INSIDE: :code — لا تشاركه مع أحد.'),
        'http' => [
            'url' => env('SMS_HTTP_URL'),
            // GET sends parameters in the query string; POST sends them as `form` or `json`.
            'method' => env('SMS_HTTP_METHOD', 'GET'),
            'post_format' => env('SMS_HTTP_POST_FORMAT', 'form'),
            'username_param' => env('SMS_HTTP_USERNAME_PARAM'),
            'username' => env('SMS_HTTP_USERNAME'),
            'password_param' => env('SMS_HTTP_PASSWORD_PARAM'),
            'password' => env('SMS_HTTP_PASSWORD'),
            'sender_param' => env('SMS_HTTP_SENDER_PARAM'),
            'sender' => env('SMS_HTTP_SENDER'),
            'to_param' => env('SMS_HTTP_TO_PARAM'),
            'message_param' => env('SMS_HTTP_MESSAGE_PARAM'),
            // e164 (+963944123456), international (963944123456) or local (0944123456).
            'phone_format' => env('SMS_HTTP_PHONE_FORMAT', 'international'),
            // Fixed extra parameters as a query string, e.g. "unicode=1&job_name=otp".
            'extra_params' => env('SMS_HTTP_EXTRA_PARAMS'),
            // Text the gateway's success body must contain; empty means any 2xx is success.
            'success_contains' => env('SMS_HTTP_SUCCESS_CONTAINS'),
            'timeout' => (int) env('SMS_HTTP_TIMEOUT', 10),
        ],
    ],
];
