<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Modules\Catalog\Database\Seeders\PropertyAttributeSeeder;
use Modules\Catalog\Database\Seeders\PropertyReferenceSeeder;

/**
 * Brings an installed catalog to the approved design: the استراحة، غرفة،
 * استوديو and شاليه types in the type grid (Figma 1:1875, 1:11142), the farm
 * and land details (1:11713), and «الإكساء» and «الوضع القانوني» as search
 * filters (1:1875). A database whose catalog was never seeded is left alone;
 * `db:seed` gives it the same data.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! DB::table('catalog_property_types')->exists()) {
            return;
        }

        (new PropertyReferenceSeeder)->run();
        (new PropertyAttributeSeeder)->run();

        $filters = DB::table('catalog_attribute_definitions')->whereIn('code', ['finishing', 'ownership_type'])->pluck('id');
        DB::table('catalog_property_type_attributes')->whereIn('attribute_definition_id', $filters)
            ->update(['is_filterable' => true, 'updated_at' => now()]);
    }

    /** Reference data stays: listings may already use the new types. */
    public function down(): void {}
};
