<?php

/**
 * Demo content seeding (database/seeders/DemoAccountSeeder.php).
 *
 * The demo accounts themselves are configured in `identity.demo_accounts`.
 * Production refuses the demo seed unless this switch is on; remove all demo
 * content before launch with `php artisan inside:demo-purge`.
 */
return [
    'allow_production_seed' => (bool) env('INSIDE_DEMO_SEED_ALLOW_PRODUCTION', false),
];
