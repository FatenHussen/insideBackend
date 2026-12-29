<?php

namespace Modules\Catalog\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\AccessControl\Database\Seeders\AccessControlDatabaseSeeder;
use Modules\Catalog\Database\Seeders\GeographySeeder;
use Modules\Catalog\Database\Seeders\PropertyAttributeSeeder;
use Modules\Catalog\Database\Seeders\PropertyReferenceSeeder;
use Modules\Catalog\Infrastructure\Persistence\Models\AttributeDefinition;
use Modules\Catalog\Infrastructure\Persistence\Models\PropertyType;
use Modules\Catalog\Infrastructure\Persistence\Models\Region;
use Modules\Identity\Infrastructure\Persistence\Models\StaffUser;
use Tests\TestCase;

/**
 * The area picker's catalog filters, and the presentation metadata that
 * groups dynamic attributes on the listing page.
 */
class PublicCatalogDiscoveryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(GeographySeeder::class);
        $this->seed(PropertyReferenceSeeder::class);
    }

    public function test_regions_filter_by_governorate_kind_and_name(): void
    {
        $damascus = Region::query()->where('code', 'damascus')->firstOrFail();
        Region::query()->where('code', 'damascus-qaboun')->update(['is_active' => false]);

        $areas = $this->getJson('/api/v1/public/catalog/regions?parent_id='.$damascus->id)->assertOk()->json('data.items');
        $this->assertCount(Region::query()->where('parent_id', $damascus->id)->where('is_active', true)->count(), $areas);
        $this->assertSame([$damascus->id], array_values(array_unique(array_column($areas, 'parent_id'))));
        $this->assertNotContains('damascus-qaboun', array_column($areas, 'code'));

        $governorates = $this->getJson('/api/v1/public/catalog/regions?kind=governorate')->assertOk()->json('data.items');
        $this->assertCount(14, $governorates);
        $this->assertSame(['governorate'], array_values(array_unique(array_column($governorates, 'kind'))));

        $this->getJson('/api/v1/public/catalog/regions?q='.urlencode('المزة'))->assertOk()
            ->assertJsonCount(1, 'data.items')->assertJsonPath('data.items.0.code', 'damascus-mazzeh');
        $this->getJson('/api/v1/public/catalog/regions?q=mazz&parent_id='.$damascus->id)->assertOk()
            ->assertJsonCount(1, 'data.items')->assertJsonPath('data.items.0.name_en', 'Mazzeh');
        // A LIKE wildcard is a literal character, not "match everything".
        $this->getJson('/api/v1/public/catalog/regions?q='.urlencode('%%'))->assertOk()->assertJsonCount(0, 'data.items');
        // Unfiltered and empty-filter reads keep returning the whole active list.
        $this->getJson('/api/v1/public/catalog/regions?parent_id=')->assertOk()->assertJsonCount(Region::query()->where('is_active', true)->count(), 'data.items');
    }

    public function test_region_and_neighborhood_filters_are_validated(): void
    {
        $this->getJson('/api/v1/public/catalog/regions?parent_id=not-a-uuid')->assertUnprocessable();
        $this->getJson('/api/v1/public/catalog/regions?kind=planet')->assertUnprocessable();
        $this->getJson('/api/v1/public/catalog/regions?q=a')->assertUnprocessable();
        $this->getJson('/api/v1/public/catalog/regions?q='.str_repeat('a', 101))->assertUnprocessable();
        $this->getJson('/api/v1/public/catalog/neighborhoods?q=a')->assertUnprocessable();
        $this->getJson('/api/v1/public/catalog/neighborhoods?region_id=nope')->assertUnprocessable();
    }

    public function test_neighborhoods_filter_by_region_and_name(): void
    {
        $mazzeh = Region::query()->where('code', 'damascus-mazzeh')->firstOrFail();
        $malki = Region::query()->where('code', 'damascus-malki')->firstOrFail();
        $this->signInAdmin();
        foreach ([[$mazzeh, 'mazzeh-villas', 'فيلات غربية', 'Western Villas'], [$mazzeh, 'mazzeh-86', 'مزة 86', 'Mazzeh 86'], [$malki, 'malki-park', 'حديقة المالكي', 'Malki Park']] as [$region, $code, $ar, $en]) {
            $this->postJson('/api/v1/admin/catalog/neighborhoods', ['region_id' => $region->id, 'code' => $code, 'name_ar' => $ar, 'name_en' => $en])->assertCreated();
        }

        $this->getJson('/api/v1/public/catalog/neighborhoods?region_id='.$mazzeh->id)->assertOk()->assertJsonCount(2, 'data.items');
        $this->getJson('/api/v1/public/catalog/neighborhoods?region_id='.$mazzeh->id.'&q=villas')->assertOk()
            ->assertJsonCount(1, 'data.items')->assertJsonPath('data.items.0.code', 'mazzeh-villas');
        $this->getJson('/api/v1/public/catalog/neighborhoods?q='.urlencode('حديقة'))->assertOk()
            ->assertJsonCount(1, 'data.items')->assertJsonPath('data.items.0.code', 'malki-park');
    }

    public function test_admin_sets_presentation_fields_and_both_schemas_expose_them(): void
    {
        $this->signInAdmin();
        $type = PropertyType::query()->where('code', 'apartment')->firstOrFail();

        $created = $this->postJson('/api/v1/admin/catalog/attributes', ['code' => 'has_garden', 'label_ar' => 'حديقة', 'label_en' => 'Garden', 'value_type' => 'boolean'])
            ->assertCreated()
            ->assertJsonPath('data.item.display_group', 'specification')
            ->assertJsonPath('data.item.icon_key', null)
            ->json('data.item.id');

        $this->patchJson('/api/v1/admin/catalog/attributes/'.$created, ['display_group' => 'facility', 'icon_key' => 'garden.tree-1'])->assertOk()
            ->assertJsonPath('data.item.display_group', 'facility')
            ->assertJsonPath('data.item.icon_key', 'garden.tree-1');
        $this->postJson('/api/v1/admin/catalog/attributes', ['code' => 'has_lift', 'label_ar' => 'مصعد', 'label_en' => 'Lift', 'value_type' => 'boolean', 'display_group' => 'feature', 'icon_key' => 'lift'])
            ->assertCreated()->assertJsonPath('data.item.display_group', 'feature');

        $this->patchJson('/api/v1/admin/catalog/attributes/'.$created, ['display_group' => 'amenity'])->assertUnprocessable();
        $this->patchJson('/api/v1/admin/catalog/attributes/'.$created, ['icon_key' => 'Bad Icon!'])->assertUnprocessable();
        $this->patchJson('/api/v1/admin/catalog/attributes/'.$created, ['icon_key' => str_repeat('a', 61)])->assertUnprocessable();

        $this->getJson('/api/v1/admin/catalog/attributes')->assertOk()
            ->assertJsonPath('data.items.data.0.code', 'has_garden')
            ->assertJsonPath('data.items.data.0.display_group', 'facility');

        $this->putJson('/api/v1/admin/catalog/property-types/'.$type->id.'/attributes', ['attribute_definition_id' => $created, 'is_required' => false, 'is_filterable' => false, 'display_order' => 1])->assertOk();
        $this->getJson('/api/v1/public/catalog/property-types/'.$type->id.'/attributes')->assertOk()
            ->assertJsonPath('data.attributes.0.code', 'has_garden')
            ->assertJsonPath('data.attributes.0.display_group', 'facility')
            ->assertJsonPath('data.attributes.0.icon_key', 'garden.tree-1');
    }

    public function test_attribute_seeder_is_idempotent_and_maps_the_design_attributes(): void
    {
        $this->seed(PropertyAttributeSeeder::class);
        AttributeDefinition::query()->where('code', 'has_rooftop')->update(['is_active' => false]);
        $this->seed(PropertyAttributeSeeder::class);

        $this->assertDatabaseCount('catalog_attribute_definitions', 11);
        $this->assertDatabaseCount('catalog_attribute_options', 4 + 5 + 4);
        // A deliberate deactivation survives the re-run.
        $this->assertDatabaseHas('catalog_attribute_definitions', ['code' => 'has_rooftop', 'is_active' => false]);
        $this->assertDatabaseHas('catalog_attribute_definitions', ['code' => 'ac_units', 'value_type' => 'numeric', 'display_group' => 'facility', 'icon_key' => 'ac']);

        $apartment = PropertyType::query()->where('code', 'apartment')->firstOrFail();
        $shop = PropertyType::query()->where('code', 'shop')->firstOrFail();
        $land = PropertyType::query()->where('code', 'land')->firstOrFail();

        $schema = $this->getJson('/api/v1/public/catalog/property-types/'.$apartment->id.'/attributes')->assertOk();
        $codes = array_column($schema->json('data.attributes'), 'code');
        // Ten active definitions: the deactivated rooftop leaves the form.
        $this->assertCount(10, $codes);
        $this->assertContains('has_pool', $codes);
        $finishing = $schema->collect('data.attributes')->firstWhere('code', 'finishing');
        $this->assertSame(['super_deluxe', 'deluxe', 'standard', 'unfinished'], array_column($finishing['options'], 'code'));
        $this->assertSame('specification', $finishing['display_group']);

        $shopCodes = array_column($this->getJson('/api/v1/public/catalog/property-types/'.$shop->id.'/attributes')->json('data.attributes'), 'code');
        $this->assertNotContains('has_pool', $shopCodes);
        $this->assertContains('internet_4g', $shopCodes);
        // Land carries only its legal status (Figma 1:11713); a farm also its finishing.
        $this->getJson('/api/v1/public/catalog/property-types/'.$land->id.'/attributes')->assertOk()
            ->assertJsonCount(1, 'data.attributes')->assertJsonPath('data.attributes.0.code', 'ownership_type')
            ->assertJsonPath('data.attributes.0.label_ar', 'الوضع القانوني')
            ->assertJsonPath('data.attributes.0.pivot.is_filterable', true);
        $farm = PropertyType::query()->where('code', 'farm')->firstOrFail();
        $this->assertEqualsCanonicalizing(['finishing', 'ownership_type'],
            array_column($this->getJson('/api/v1/public/catalog/property-types/'.$farm->id.'/attributes')->json('data.attributes'), 'code'));
        $this->assertTrue((bool) DB::table('catalog_property_type_attributes')->where('property_type_id', $apartment->id)
            ->where('attribute_definition_id', AttributeDefinition::query()->where('code', 'finishing')->value('id'))->value('is_filterable'));
        $this->assertSame(1, DB::table('catalog_property_type_attributes')->where('property_type_id', $apartment->id)
            ->where('attribute_definition_id', AttributeDefinition::query()->where('code', 'finishing')->value('id'))->count());

        $house = PropertyType::query()->where('code', 'house')->firstOrFail();
        $houseCodes = array_column($this->getJson('/api/v1/public/catalog/property-types/'.$house->id.'/attributes')->json('data.attributes'), 'code');
        $this->assertSame($codes, $houseCodes);
    }

    /**
     * The design's types: a house (منزل) and an apartment (شقة) are distinct,
     * and the shop reads "محل". A re-run renames rather than duplicates and
     * keeps a deliberate deactivation.
     */
    public function test_property_reference_seeder_matches_the_design_types(): void
    {
        PropertyType::query()->where('code', 'warehouse')->update(['is_active' => false]);
        $apartmentId = PropertyType::query()->where('code', 'apartment')->value('id');
        $this->seed(PropertyReferenceSeeder::class);

        $this->assertDatabaseCount('catalog_property_types', 13);
        $this->assertDatabaseHas('catalog_property_types', ['id' => $apartmentId, 'code' => 'apartment', 'name_ar' => 'شقة', 'name_en' => 'Apartment']);
        $this->assertDatabaseHas('catalog_property_types', ['code' => 'house', 'name_ar' => 'منزل', 'name_en' => 'House', 'icon_key' => 'home']);
        $this->assertDatabaseHas('catalog_property_types', ['code' => 'shop', 'name_ar' => 'محل']);
        $this->assertDatabaseHas('catalog_property_types', ['code' => 'warehouse', 'name_ar' => 'مستودع', 'is_active' => false]);

        $this->assertSame(
            ['منزل', 'فيلا', 'مبنى', 'مزرعة', 'شقة', 'استراحة', 'محل', 'غرفة', 'مكتب', 'استوديو', 'شاليه', 'أرض'],
            array_column($this->getJson('/api/v1/public/catalog/property-types')->assertOk()->json('data.items'), 'name_ar'),
        );
    }

    private function signInAdmin(): void
    {
        $this->seed(AccessControlDatabaseSeeder::class);
        $staff = StaffUser::factory()->create(['mfa_confirmed_at' => now()]);
        $staff->assignRole('admin');
        $this->actingAsStaff($staff);
    }
}
