<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Organizations\Database\Seeders\CapabilityDocumentRequirementSeeder;

/**
 * Developer and investment-company onboarding is on the approved account
 * screens, so their document lists must exist even before a seeder run.
 */
return new class extends Migration
{
    public function up(): void
    {
        $now = now();
        foreach (CapabilityDocumentRequirementSeeder::requirements() as [$type, $code, $nameAr, $nameEn, $isRequired]) {
            $exists = DB::table('organization_document_requirements')
                ->where('organization_type', $type)
                ->where('code', $code)
                ->exists();
            if ($exists) {
                continue;
            }
            DB::table('organization_document_requirements')->insert([
                'id' => (string) Str::uuid(),
                'organization_type' => $type,
                'code' => $code,
                'name_ar' => $nameAr,
                'name_en' => $nameEn,
                'is_required' => $isRequired,
                'is_active' => true,
                'display_order' => 0,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        // Requirement rows stay; capability documents may already reference them.
    }
};
