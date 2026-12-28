<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;
use Modules\Catalog\Database\Seeders\GeographySeeder;

/** Add the remaining Syrian regions to databases that were seeded earlier. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('catalog_regions')) {
            return;
        }

        (new GeographySeeder)->run();
    }

    public function down(): void
    {
        // Reference geography stays: listings and profiles may already point at these rows.
    }
};
