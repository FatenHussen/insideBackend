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
            'id' => 'M05', 'status' => 'implemented-partial', 'phases' => ['D1', 'D2'],
            'requires' => ['Identity', 'Catalog', 'Organizations', 'Subscriptions', 'Brokerage'],
        ],
        'Search' => [
            'id' => 'M06', 'status' => 'implemented-core', 'phases' => ['D1', 'D3'],
            'requires' => ['Listings', 'Catalog', 'Organizations', 'Subscriptions'],
        ],
        'Moderation' => [
            'id' => 'M07', 'status' => 'planned', 'phases' => ['D1', 'D3'],
            'requires' => ['AccessControl', 'Listings', 'Organizations'],
        ],
        'PropertyRequests' => [
            'id' => 'M08', 'status' => 'planned', 'phases' => ['D1'],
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
            'id' => 'M11', 'status' => 'planned', 'phases' => ['D1', 'D2'],
            'requires' => ['Subscriptions', 'Settings'],
        ],
        'Services' => [
            'id' => 'M12', 'status' => 'planned', 'phases' => ['D1'], 'requires' => ['Identity', 'AccessControl'],
        ],
        'Investments' => [
            'id' => 'M13', 'status' => 'planned', 'phases' => ['D3'],
            'requires' => ['Identity', 'Organizations', 'Catalog'],
        ],
        'Notifications' => [
            'id' => 'M14', 'status' => 'planned', 'phases' => ['D1'], 'requires' => ['Identity'],
        ],
        'Content' => [
            'id' => 'M15', 'status' => 'planned', 'phases' => ['Existing', 'D3'], 'requires' => ['Subscriptions'],
        ],
        'Analytics' => [
            'id' => 'M16', 'status' => 'planned', 'phases' => ['D1', 'D2', 'D3'], 'requires' => [],
        ],
        'Audit' => [
            'id' => 'M17', 'status' => 'implemented-core', 'phases' => ['D1'], 'requires' => ['Identity'],
        ],
        'Settings' => [
            'id' => 'M18', 'status' => 'implemented-core', 'phases' => ['D1', 'D2', 'D3'], 'requires' => ['Identity'],
        ],
    ],
];
