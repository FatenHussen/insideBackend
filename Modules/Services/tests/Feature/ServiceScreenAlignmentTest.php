<?php

namespace Modules\Services\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Services\Database\Seeders\ServicesDatabaseSeeder;
use Tests\TestCase;

/**
 * Existing installs take the wording and prices of the approved services
 * screen (Figma 1:6440) only where the first seed's values are still there.
 */
class ServiceScreenAlignmentTest extends TestCase
{
    use RefreshDatabase;

    public function test_first_seed_values_follow_the_screen_and_dashboard_edits_stay(): void
    {
        $this->seed(ServicesDatabaseSeeder::class);
        DB::table('service_types')->update(['price_amount' => null, 'price_currency' => null]);
        DB::table('service_types')->where('code', 'social_media_marketing')->update([
            'name_ar' => 'تسويق العقار على السوشال ميديا', 'description_ar' => 'ترويج عقارك عبر حسابات التواصل الاجتماعي.',
        ]);
        DB::table('service_types')->where('code', 'inspection')->update(['description_ar' => 'نص كتبته الإدارة.']);
        DB::table('service_types')->where('code', 'professional_photography')->update(['price_amount' => '40.0000', 'price_currency' => 'USD']);

        $migration = require base_path('Modules/Services/database/migrations/2026_12_29_112306_align_service_types_with_the_services_screen.php');
        $migration->up();

        $this->assertDatabaseHas('service_types', ['code' => 'social_media_marketing', 'name_ar' => 'تسويق السوشال', 'description_ar' => 'نشر عقارك على حسابات Inside مع تصميم منشور احترافي.', 'price_amount' => null]);
        $this->assertDatabaseHas('service_types', ['code' => 'inspection', 'description_ar' => 'نص كتبته الإدارة.', 'price_amount' => '25.0000', 'price_currency' => 'USD']);
        $this->assertDatabaseHas('service_types', ['code' => 'legal_consultation', 'price_amount' => null]);
        $this->assertDatabaseHas('service_types', ['code' => 'professional_photography', 'price_amount' => '40.0000']);
    }
}
