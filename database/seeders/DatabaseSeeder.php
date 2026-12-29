<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\AccessControl\Database\Seeders\AccessControlDatabaseSeeder;
use Modules\Catalog\Database\Seeders\GeographySeeder;
use Modules\Catalog\Database\Seeders\PropertyAttributeSeeder;
use Modules\Catalog\Database\Seeders\PropertyReferenceSeeder;
use Modules\Content\Database\Seeders\AppScreenImageSeeder;
use Modules\Investments\Database\Seeders\InvestmentDisclaimerSeeder;
use Modules\Organizations\Database\Seeders\CapabilityDocumentRequirementSeeder;
use Modules\Services\Database\Seeders\ServicesDatabaseSeeder;
use Modules\Settings\Database\Seeders\AuthenticationConfigurationSeeder;

/**
 * Operational configuration and reference data only. Every seeder here is
 * idempotent and contains no business content: no staff accounts, offices,
 * listings or subscriptions are created.
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            AuthenticationConfigurationSeeder::class,
            AccessControlDatabaseSeeder::class,
            // Staff accounts from the server .env only; nothing is created when unset.
            StaffAccountSeeder::class,
            GeographySeeder::class,
            PropertyReferenceSeeder::class,
            PropertyAttributeSeeder::class,
            ServicesDatabaseSeeder::class,
            // The approved splash and welcome backdrops, only while none is uploaded.
            AppScreenImageSeeder::class,
            // D3 reference data; inert while the investments gate is closed.
            CapabilityDocumentRequirementSeeder::class,
            InvestmentDisclaimerSeeder::class,
        ]);
    }
}
