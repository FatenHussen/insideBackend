<?php

return [
    /**
     * Platform launch date (BR-14). An office that claims its free trial before
     * this moment has the trial scheduled to start on launch day instead of
     * immediately. Null or unset means no launch date has been approved yet, in
     * which case trials start at activation time; no default date is invented.
     */
    'launch_at' => env('INSIDE_LAUNCH_AT'),

    /**
     * INSIDE team contact for owner listings (FR-SRCH-06, FR-LST-02 AC-3).
     * No number is invented: unset values are returned as null and the app
     * hides the corresponding button.
     */
    'contact' => [
        'phone' => env('INSIDE_CONTACT_PHONE'),
        'whatsapp' => env('INSIDE_CONTACT_WHATSAPP'),
        /** The help screen's email tile (Figma 1:7327 shows support@inside.sy). */
        'email' => env('INSIDE_CONTACT_EMAIL'),
        /** «الفريق متاح من السبت للخميس، 9 الصبح لـ 6 المسا» under the contact tiles. */
        'hours_ar' => env('INSIDE_SUPPORT_HOURS_AR'),
        'hours_en' => env('INSIDE_SUPPORT_HOURS_EN'),
    ],

    /**
     * Public web origin used to build shareable listing/office links
     * (FR-SRCH-08). Deep linking into the installed app is configured by the
     * mobile app against the same host.
     */
    'share_base_url' => env('INSIDE_SHARE_BASE_URL', env('APP_URL')),

    /**
     * The mobile apps, for the website's download buttons and the files that
     * let /p/… and /offices/… links open the installed app
     * (/.well-known/assetlinks.json, /.well-known/apple-app-site-association).
     * Unset values hide the button or leave the file empty; nothing is made up.
     */
    'apps' => [
        'android_store_url' => env('INSIDE_ANDROID_STORE_URL'),
        'ios_store_url' => env('INSIDE_IOS_STORE_URL'),
        'android_package' => env('INSIDE_ANDROID_PACKAGE'),
        /** Comma-separated SHA-256 signing certificate fingerprints (AA:BB:…). */
        'android_sha256_fingerprints' => env('INSIDE_ANDROID_SHA256_FINGERPRINTS'),
        /** Comma-separated TEAMID.bundle.id values. */
        'ios_app_ids' => env('INSIDE_IOS_APP_IDS'),
    ],

    /**
     * Staff dashboard origin, used to build links sent to staff by email,
     * such as the UC-48 invitation (<dashboard_url>/accept-invitation?token=).
     * It must be one of CORS_ALLOWED_ORIGINS; the default is the local
     * dashboard dev server.
     */
    'dashboard_url' => env('INSIDE_DASHBOARD_URL', 'http://localhost:5173'),

    /**
     * Delivery-phase gates. D2/D3 capabilities are built but stay unreachable
     * (404) until the business opens the phase, so nothing ships ahead of its
     * SRS delivery boundary. Enable per environment only after the phase's
     * release gate in IMPLEMENTATION_ROADMAP is met.
     */
    'features' => [
        // D2 — FR-OFC-08 / FR-ADM-13: office social publication requests.
        'social_publication' => (bool) env('INSIDE_FEATURE_SOCIAL_PUBLICATION', false),
        // D2 — FR-PAY-01..04 / FR-OFC-07 / FR-LST-09 / FR-ADM-13: online payment, receipts and account transactions.
        'payments' => (bool) env('INSIDE_FEATURE_PAYMENTS', false),
        // D2 — BR-30/UC-26: package change quotes and downgrades scheduled for renewal.
        'subscription_changes' => (bool) env('INSIDE_FEATURE_SUBSCRIPTION_CHANGES', false),
        // D3 — FR-OFC-09 / UC-28: an office buys a promoted placement (needs payments open too).
        'paid_promotions' => (bool) env('INSIDE_FEATURE_PAID_PROMOTIONS', false),
        // D3 — FR-INV-01..06 / FR-ADM-14: developers, investment companies, projects and opportunities.
        'investments' => (bool) env('INSIDE_FEATURE_INVESTMENTS', false),
    ],

    /**
     * Design registry only. Runtime activation belongs to modules_statuses.json.
     * "requires" records planned synchronous code dependencies, not event flow.
     */
    'module_registry' => [
        'Identity' => [
            'id' => 'M01', 'status' => 'implemented-core', 'phases' => ['D1'], 'requires' => [],
        ],
        'AccessControl' => [
            'id' => 'M02', 'status' => 'implemented-core', 'phases' => ['D1'], 'requires' => ['Identity'],
        ],
        'Organizations' => [
            'id' => 'M03', 'status' => 'implemented-core', 'phases' => ['D1', 'D3'], 'requires' => ['Identity'],
        ],
        'Catalog' => [
            'id' => 'M04', 'status' => 'implemented-core', 'phases' => ['D1'], 'requires' => [],
        ],
        'Listings' => [
            'id' => 'M05', 'status' => 'implemented-core', 'phases' => ['D1', 'D2'],
            'requires' => ['Identity', 'Catalog', 'Organizations', 'Subscriptions', 'Brokerage'],
        ],
        'Search' => [
            'id' => 'M06', 'status' => 'implemented-core', 'phases' => ['D1', 'D3'],
            'requires' => ['Listings', 'Catalog', 'Organizations', 'Subscriptions'],
        ],
        'Moderation' => [
            'id' => 'M07', 'status' => 'implemented-core', 'phases' => ['D1', 'D3'],
            'requires' => ['AccessControl', 'Listings', 'Organizations'],
        ],
        'PropertyRequests' => [
            'id' => 'M08', 'status' => 'implemented-core', 'phases' => ['D1'],
            'requires' => ['Identity', 'Catalog', 'Search', 'AccessControl'],
        ],
        'Brokerage' => [
            'id' => 'M09', 'status' => 'implemented-core', 'phases' => ['D1'], 'requires' => ['Identity', 'AccessControl'],
        ],
        'Subscriptions' => [
            'id' => 'M10', 'status' => 'implemented-core', 'phases' => ['D1', 'D2', 'D3'],
            'requires' => ['Organizations', 'Settings'],
        ],
        'Payments' => [
            'id' => 'M11', 'status' => 'implemented-gated', 'phases' => ['D1', 'D2'],
            'requires' => ['Identity', 'Organizations', 'Subscriptions', 'Listings', 'Settings'],
        ],
        'Services' => [
            'id' => 'M12', 'status' => 'implemented-core', 'phases' => ['D1'], 'requires' => ['Identity', 'AccessControl'],
        ],
        'Investments' => [
            'id' => 'M13', 'status' => 'implemented-gated', 'phases' => ['D3'],
            'requires' => ['Identity', 'Organizations', 'Catalog'],
        ],
        'Notifications' => [
            'id' => 'M14', 'status' => 'implemented-core', 'phases' => ['D1'], 'requires' => ['Identity'],
        ],
        'Content' => [
            'id' => 'M15', 'status' => 'implemented-core', 'phases' => ['Existing', 'D3'], 'requires' => ['Subscriptions'],
        ],
        'Analytics' => [
            'id' => 'M16', 'status' => 'implemented-core', 'phases' => ['D1', 'D2', 'D3'], 'requires' => [],
        ],
        'Audit' => [
            'id' => 'M17', 'status' => 'implemented-core', 'phases' => ['D1'], 'requires' => ['Identity'],
        ],
        'Settings' => [
            'id' => 'M18', 'status' => 'implemented-core', 'phases' => ['D1', 'D2', 'D3'], 'requires' => ['Identity'],
        ],
    ],
];
