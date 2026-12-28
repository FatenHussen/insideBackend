<?php

namespace Modules\Catalog\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Catalog\Database\Seeders\GeographySeeder;
use Modules\Catalog\Infrastructure\Persistence\Models\Region;
use Tests\TestCase;

class GeographySeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeder_loads_every_governorate_and_official_district_without_duplicates(): void
    {
        $this->seed(GeographySeeder::class);
        $this->seed(GeographySeeder::class);

        $this->assertSame(14, Region::query()->where('kind', 'governorate')->count());
        $this->assertDatabaseHas('catalog_regions', ['code' => 'damascus-kafr-souseh', 'name_ar' => 'كفرسوسة']);
        $this->assertDatabaseHas('catalog_regions', ['code' => 'damascus-dummar', 'name_ar' => 'مشروع دمر']);
        $this->assertDatabaseHas('catalog_regions', ['code' => 'damascus-jobar', 'name_ar' => 'جوبر']);
        $this->assertDatabaseHas('catalog_regions', ['code' => 'aleppo-atarib', 'name_ar' => 'الأتارب']);
        $this->assertDatabaseHas('catalog_regions', ['code' => 'homs-mukharram', 'name_ar' => 'المخرم']);
        $this->assertDatabaseHas('catalog_regions', ['code' => 'rural-damascus-qutayfah', 'name_ar' => 'القطيفة']);
        $this->assertDatabaseHas('catalog_regions', ['code' => 'hasakah-shaddadah', 'name_ar' => 'الشدادي']);
        $this->assertDatabaseHas('catalog_regions', ['code' => 'tartus-sheikh-badr', 'name_ar' => 'الشيخ بدر']);

        $codes = Region::query()->pluck('code');
        $this->assertSame($codes->count(), $codes->unique()->count());
        $this->assertGreaterThan(200, Region::query()->where('kind', 'region')->count());

        foreach (Region::query()->where('kind', 'governorate')->get() as $governorate) {
            $names = Region::query()->where('parent_id', $governorate->id)->pluck('name_ar');
            $this->assertSame($names->count(), $names->unique()->count(), $governorate->code.' has duplicate region names');
            $this->assertGreaterThan(2, $names->count(), $governorate->code.' is missing regions');
        }
    }

    public function test_rerunning_the_seeder_keeps_a_deliberate_deactivation(): void
    {
        $this->seed(GeographySeeder::class);
        Region::query()->where('code', 'damascus-qaboun')->update(['is_active' => false]);
        $this->seed(GeographySeeder::class);

        $this->assertDatabaseHas('catalog_regions', ['code' => 'damascus-qaboun', 'is_active' => false]);
    }
}
