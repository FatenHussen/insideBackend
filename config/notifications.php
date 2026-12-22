<?php

return [
    /**
     * Push delivery (FR-NTF, GAP-008).
     *
     * `unavailable` (default) sends nothing, so every push delivery is recorded
     * as skipped instead of pretending it reached a device. `fcm` sends through
     * Firebase Cloud Messaging HTTP v1 with a Google service account; it takes
     * effect only when the project ID is set and the credentials parse into a
     * usable key, otherwise the unavailable driver stays bound. Credentials
     * live only in .env or in a key file outside version control.
     *
     * Bound by Modules/Notifications/app/Providers/NotificationsServiceProvider.php.
     */
    'push' => [
        'driver' => env('PUSH_DRIVER', 'unavailable'),
        'fcm' => [
            'project_id' => env('FCM_PROJECT_ID'),
            // Path to the service-account JSON (absolute or relative to the project root), or that JSON base64-encoded.
            'credentials' => env('FCM_CREDENTIALS'),
            // Seconds per FCM or OAuth request; v1 sends one request per device token.
            'timeout' => 10,
            'connect_timeout' => 5,
        ],
    ],
];
