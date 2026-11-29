<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\AccessControl\Database\Seeders\AccessControlDatabaseSeeder;
use Modules\Settings\Database\Seeders\AuthenticationConfigurationSeeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            AuthenticationConfigurationSeeder::class,
            AccessControlDatabaseSeeder::class,
        ]);
    }
}
