<?php

return [
    'privacy_policy_version' => env('IDENTITY_PRIVACY_POLICY_VERSION'),
    'privacy_policy_url' => env('IDENTITY_PRIVACY_POLICY_URL'),
    'terms_version' => env('IDENTITY_TERMS_VERSION'),
    'terms_url' => env('IDENTITY_TERMS_URL'),
    'otp_secret' => env('IDENTITY_OTP_SECRET'),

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
