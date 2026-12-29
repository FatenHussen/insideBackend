<?php

namespace Modules\Catalog\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\AccessControl\Database\Seeders\AccessControlDatabaseSeeder;
use Modules\Audit\Infrastructure\Persistence\Models\AuditLog;
use Modules\Identity\Infrastructure\Persistence\Models\StaffUser;
use Tests\TestCase;

class CatalogManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(AccessControlDatabaseSeeder::class);
        // These cases manage the catalog from empty; the geography that a
        // migration seeds into every database is removed first.
        DB::table('catalog_neighborhoods')->delete();
        // Leaves first: a region still referenced as a parent goes in a later pass.
        for ($pass = 0; $pass < 5 && DB::table('catalog_regions')->exists(); $pass++) {
            DB::table('catalog_regions')
                ->whereNotIn('id', DB::table('catalog_regions')->whereNotNull('parent_id')->select('parent_id'))
                ->delete();
        }
    }

    public function test_admin_manages_catalog_and_public_api_only_returns_active_items(): void
    {
        $this->signInAdmin();
        $active = $this->postJson('/api/v1/admin/catalog/regions', ['code' => 'damascus', 'name_ar' => 'دمشق', 'name_en' => 'Damascus', 'kind' => 'region'])->assertCreated()->json('data.item.id');
        $this->postJson('/api/v1/admin/catalog/regions', ['code' => 'hidden', 'name_ar' => 'مخفي', 'name_en' => 'Hidden', 'kind' => 'region', 'is_active' => false])->assertCreated();

        $this->getJson('/api/v1/public/catalog/regions')->assertOk()->assertJsonCount(1, 'data.items')->assertJsonPath('data.items.0.id', $active);
        $this->patchJson('/api/v1/admin/catalog/regions/'.$active, ['is_active' => false])->assertOk();
        $this->getJson('/api/v1/public/catalog/regions')->assertJsonCount(0, 'data.items');
        $this->assertDatabaseHas('audit_logs', ['event_type' => 'catalog.updated', 'target_id' => $active]);
    }

    public function test_duplicate_neighborhood_within_region_is_rejected_by_database_constraint(): void
    {
        $this->signInAdmin();
        $region = $this->postJson('/api/v1/admin/catalog/regions', ['code' => 'damascus', 'name_ar' => 'دمشق', 'name_en' => 'Damascus', 'kind' => 'region'])->json('data.item.id');
        $payload = ['region_id' => $region, 'code' => 'mazzeh', 'name_ar' => 'المزة', 'name_en' => 'Mazzeh'];
        $this->postJson('/api/v1/admin/catalog/neighborhoods', $payload)->assertCreated();
        $this->postJson('/api/v1/admin/catalog/neighborhoods', $payload + ['code' => 'mazzeh-2'])->assertUnprocessable();
        $this->assertDatabaseCount('catalog_neighborhoods', 1);
    }

    public function test_dynamic_schema_exposes_mapping_and_prevents_value_type_corruption(): void
    {
        $this->signInAdmin();
        $type = $this->postJson('/api/v1/admin/catalog/property-types', ['code' => 'apartment', 'name_ar' => 'شقة', 'name_en' => 'Apartment'])->json('data.item.id');
        $attribute = $this->postJson('/api/v1/admin/catalog/attributes', ['code' => 'area', 'label_ar' => 'المساحة', 'label_en' => 'Area', 'value_type' => 'numeric', 'unit' => 'm2'])->json('data.item.id');
        $this->putJson('/api/v1/admin/catalog/property-types/'.$type.'/attributes', ['attribute_definition_id' => $attribute, 'is_required' => true, 'is_filterable' => true, 'display_order' => 1])->assertOk();
        $this->putJson('/api/v1/admin/catalog/property-types/'.$type.'/attributes', ['attribute_definition_id' => $attribute, 'is_required' => false, 'is_filterable' => true, 'display_order' => 2])->assertOk();
        $remapped = AuditLog::query()->where('event_type', 'catalog.attribute_mapping_changed')->get()->firstWhere('metadata.created', false);
        $this->assertInstanceOf(AuditLog::class, $remapped);
        $this->assertTrue($remapped->before_values['is_required']);
        $this->assertFalse($remapped->after_values['is_required']);
        $this->assertSame(2, $remapped->after_values['display_order']);
        $this->assertSame('Area', AuditLog::query()->where('event_type', 'catalog.created')->where('target_id', $attribute)->firstOrFail()->after_values['label_en']);

        $this->getJson('/api/v1/public/catalog/property-types/'.$type.'/attributes')->assertOk()->assertJsonPath('data.attributes.0.code', 'area')->assertJsonPath('data.attributes.0.pivot.is_filterable', true);
        $this->patchJson('/api/v1/admin/catalog/attributes/'.$attribute, ['value_type' => 'text'])->assertUnprocessable();
        $this->postJson('/api/v1/admin/catalog/attribute-options', ['attribute_definition_id' => $attribute, 'code' => 'invalid', 'label_ar' => 'خاطئ', 'label_en' => 'Invalid'])->assertUnprocessable();
        $this->putJson('/api/v1/admin/catalog/property-types/'.$type.'/attributes', ['attribute_definition_id' => $attribute, 'is_required' => true, 'is_filterable' => true, 'display_order' => 1, 'validation_overrides' => ['text_max_length' => 50]])->assertUnprocessable();
    }

    public function test_a_region_cannot_move_under_itself_or_its_own_sub_region(): void
    {
        $this->signInAdmin();
        $governorate = (string) Str::uuid();
        DB::table('catalog_regions')->insert(['id' => $governorate, 'code' => 'damascus-gov', 'name_ar' => 'دمشق', 'name_en' => 'Damascus',
            'kind' => 'governorate', 'display_order' => 0, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $area = $this->postJson('/api/v1/admin/catalog/regions', ['code' => 'mazzeh', 'name_ar' => 'المزة', 'name_en' => 'Mazzeh', 'kind' => 'region', 'parent_id' => $governorate])->assertCreated()->json('data.item.id');
        $district = $this->postJson('/api/v1/admin/catalog/regions', ['code' => 'mazzeh-west', 'name_ar' => 'المزة الغربية', 'name_en' => 'West Mazzeh', 'kind' => 'district', 'parent_id' => $area])->assertCreated()->json('data.item.id');

        $this->patchJson('/api/v1/admin/catalog/regions/'.$area, ['parent_id' => $area])
            ->assertUnprocessable()->assertJsonValidationErrors(['parent_id'], 'error.details');
        $this->patchJson('/api/v1/admin/catalog/regions/'.$area, ['parent_id' => $district])
            ->assertUnprocessable()->assertJsonValidationErrors(['parent_id'], 'error.details');
        $this->patchJson('/api/v1/admin/catalog/regions/'.$governorate, ['parent_id' => $area])
            ->assertUnprocessable()->assertJsonValidationErrors(['parent_id'], 'error.details');
        $this->assertDatabaseHas('catalog_regions', ['id' => $area, 'parent_id' => $governorate]);

        // Moving a sub-region to another valid parent still works.
        $this->patchJson('/api/v1/admin/catalog/regions/'.$district, ['parent_id' => $governorate])->assertOk()->assertJsonPath('data.item.parent_id', $governorate);
    }

    public function test_attribute_definitions_refuse_a_display_order_and_staff_read_every_mapping(): void
    {
        $this->signInAdmin();
        $attribute = ['code' => 'area', 'label_ar' => 'المساحة', 'label_en' => 'Area', 'value_type' => 'numeric'];
        $this->postJson('/api/v1/admin/catalog/attributes', $attribute + ['display_order' => 3])
            ->assertUnprocessable()->assertJsonValidationErrors(['display_order'], 'error.details');
        $area = $this->postJson('/api/v1/admin/catalog/attributes', $attribute)->assertCreated()->json('data.item.id');
        $this->patchJson('/api/v1/admin/catalog/attributes/'.$area, ['display_order' => 1])->assertUnprocessable();

        $finish = $this->postJson('/api/v1/admin/catalog/attributes', ['code' => 'finish', 'label_ar' => 'الإكساء', 'label_en' => 'Finish', 'value_type' => 'select', 'is_active' => false])->assertCreated()->json('data.item.id');
        $this->postJson('/api/v1/admin/catalog/attribute-options', ['attribute_definition_id' => $finish, 'code' => 'deluxe', 'label_ar' => 'ديلوكس', 'label_en' => 'Deluxe', 'is_active' => false])->assertCreated();
        $type = $this->postJson('/api/v1/admin/catalog/property-types', ['code' => 'apartment', 'name_ar' => 'شقة', 'name_en' => 'Apartment', 'is_active' => false])->json('data.item.id');
        $this->putJson('/api/v1/admin/catalog/property-types/'.$type.'/attributes', ['attribute_definition_id' => $area, 'is_required' => true, 'is_filterable' => true, 'display_order' => 2])->assertOk();
        $this->putJson('/api/v1/admin/catalog/property-types/'.$type.'/attributes', ['attribute_definition_id' => $finish, 'is_required' => false, 'is_filterable' => false, 'display_order' => 1])->assertOk();

        // The public form hides an inactive type; the staff read shows every mapping.
        $this->getJson('/api/v1/public/catalog/property-types/'.$type.'/attributes')->assertNotFound();
        $this->getJson('/api/v1/admin/catalog/property-types/'.$type.'/attributes')->assertOk()
            ->assertJsonCount(2, 'data.attributes')
            ->assertJsonPath('data.attributes.0.code', 'finish')
            ->assertJsonPath('data.attributes.0.is_active', false)
            ->assertJsonPath('data.attributes.0.options.0.code', 'deluxe')
            ->assertJsonPath('data.attributes.1.code', 'area')
            ->assertJsonPath('data.attributes.1.pivot.is_required', true);
    }

    /**
     * Attribute definitions carry no display order (their mapping to a
     * property type does), so the admin list is ordered by code instead.
     */
    public function test_admin_lists_attribute_definitions_ordered_by_code(): void
    {
        $this->signInAdmin();
        $this->postJson('/api/v1/admin/catalog/attributes', ['code' => 'rooms', 'label_ar' => 'الغرف', 'label_en' => 'Rooms', 'value_type' => 'numeric'])->assertCreated();
        $this->postJson('/api/v1/admin/catalog/attributes', ['code' => 'area', 'label_ar' => 'المساحة', 'label_en' => 'Area', 'value_type' => 'numeric', 'unit' => 'm2'])->assertCreated();

        $this->getJson('/api/v1/admin/catalog/attributes')->assertOk()
            ->assertJsonPath('data.items.total', 2)
            ->assertJsonPath('data.items.data.0.code', 'area')
            ->assertJsonPath('data.items.data.1.code', 'rooms');
    }

    public function test_staff_list_filters_by_search_state_and_parent(): void
    {
        $this->signInAdmin();
        $damascus = $this->postJson('/api/v1/admin/catalog/regions', ['code' => 'damascus', 'name_ar' => 'دمشق', 'name_en' => 'Damascus', 'kind' => 'region'])->json('data.item.id');
        $aleppo = $this->postJson('/api/v1/admin/catalog/regions', ['code' => 'aleppo', 'name_ar' => 'حلب', 'name_en' => 'Aleppo', 'kind' => 'city', 'is_active' => false])->json('data.item.id');
        $this->postJson('/api/v1/admin/catalog/neighborhoods', ['region_id' => $damascus, 'code' => 'mazzeh', 'name_ar' => 'المزة', 'name_en' => 'Mazzeh'])->assertCreated();
        $this->postJson('/api/v1/admin/catalog/neighborhoods', ['region_id' => $aleppo, 'code' => 'aziziyeh', 'name_ar' => 'العزيزية', 'name_en' => 'Aziziyeh'])->assertCreated();

        $this->getJson('/api/v1/admin/catalog/regions?search=dam')->assertOk()
            ->assertJsonPath('data.items.total', 1)->assertJsonPath('data.items.data.0.id', $damascus);
        $this->getJson('/api/v1/admin/catalog/regions?search='.urlencode('حلب'))->assertJsonPath('data.items.data.0.id', $aleppo);
        $this->getJson('/api/v1/admin/catalog/regions?is_active=0')->assertJsonPath('data.items.total', 1)->assertJsonPath('data.items.data.0.id', $aleppo);
        $this->getJson('/api/v1/admin/catalog/regions?kind=city')->assertJsonPath('data.items.total', 1)->assertJsonPath('data.items.data.0.id', $aleppo);
        $this->getJson('/api/v1/admin/catalog/neighborhoods?region_id='.$aleppo)
            ->assertJsonPath('data.items.total', 1)->assertJsonPath('data.items.data.0.code', 'aziziyeh');
        $this->getJson('/api/v1/admin/catalog/regions?search=%25')->assertUnprocessable();
        $this->getJson('/api/v1/admin/catalog/regions?search=%25%25')->assertOk()->assertJsonPath('data.items.total', 0);
        $this->getJson('/api/v1/admin/catalog/regions?kind=planet')->assertUnprocessable()->assertJsonValidationErrors('kind', 'error.details');
    }

    public function test_unauthorized_staff_cannot_change_catalog(): void
    {
        $staff = StaffUser::factory()->create(['mfa_confirmed_at' => now()]);
        $this->actingAsStaff($staff);

        $this->postJson('/api/v1/admin/catalog/regions', [])->assertForbidden();
    }

    private function signInAdmin(): void
    {
        $staff = StaffUser::factory()->create(['mfa_confirmed_at' => now()]);
        $staff->assignRole('admin');
        $this->actingAsStaff($staff);

    }
}
