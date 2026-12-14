<?php

namespace Modules\Services\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\AccessControl\Database\Seeders\AccessControlDatabaseSeeder;
use Modules\Catalog\Database\Seeders\GeographySeeder;
use Modules\Catalog\Database\Seeders\PropertyReferenceSeeder;
use Modules\Identity\Infrastructure\Persistence\Models\User;
use Modules\Services\Database\Seeders\ServicesDatabaseSeeder;
use Tests\TestCase;

/**
 * FR-SRV-01 AC-3 and the managed service catalog (service_catalog.manage).
 */
class ServiceCatalogAdministrationTest extends TestCase
{
    use RefreshDatabase;
    use ServiceTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(AccessControlDatabaseSeeder::class);
        $this->seed(GeographySeeder::class);
        $this->seed(PropertyReferenceSeeder::class);
        $this->seed(ServicesDatabaseSeeder::class);
    }

    public function test_admin_creates_prices_and_hides_the_price_of_a_service(): void
    {
        $admin = $this->signInAs('admin');

        $id = $this->postJson('/api/v1/admin/service-types', [
            'code' => 'valuation', 'name_ar' => 'تقييم عقاري', 'name_en' => 'Property valuation',
            'price_amount' => '75.5', 'price_currency' => 'USD', 'display_order' => 50,
        ])->assertCreated()
            ->assertJsonPath('data.service_type.price.amount', '75.5000')
            ->assertJsonPath('data.service_type.price.currency', 'USD')
            ->json('data.service_type.id');
        $this->assertDatabaseHas('audit_logs', ['event_type' => 'service_type.created', 'actor_id' => $admin->id, 'target_id' => $id]);

        $this->patchJson('/api/v1/admin/service-types/'.$id, ['name_en' => 'Valuation'])->assertOk()
            ->assertJsonPath('data.service_type.price.amount', '75.5000');
        $this->patchJson('/api/v1/admin/service-types/'.$id, ['price_amount' => null])->assertOk()
            ->assertJsonPath('data.service_type.price', null);
        $this->assertDatabaseHas('service_types', ['id' => $id, 'price_amount' => null, 'price_currency' => null]);
        $this->assertDatabaseHas('audit_logs', ['event_type' => 'service_type.updated', 'target_id' => $id]);

        $this->getJson('/api/v1/admin/service-types')->assertOk()->assertJsonCount(5, 'data.items');
    }

    public function test_catalog_validation(): void
    {
        $this->signInAs('admin');

        $this->postJson('/api/v1/admin/service-types', [
            'code' => 'inspection', 'name_ar' => 'x', 'price_amount' => '-1',
        ])->assertUnprocessable()->assertJsonValidationErrors(['code', 'name_ar', 'name_en', 'price_amount', 'price_currency'], 'error.details');
        $this->postJson('/api/v1/admin/service-types', [
            'code' => 'valid_code', 'name_ar' => 'خدمة', 'name_en' => 'Service', 'price_currency' => 'usd',
        ])->assertUnprocessable()->assertJsonValidationErrors(['price_currency', 'price_amount'], 'error.details');
    }

    public function test_a_used_service_type_cannot_be_deleted_but_can_be_deactivated(): void
    {
        $this->submitRequest(User::factory()->create());
        $this->signInAs('admin');
        $used = $this->serviceType();
        $unused = $this->serviceType('legal_consultation');

        $this->deleteJson('/api/v1/admin/service-types/'.$used->id)->assertStatus(409)
            ->assertJsonPath('error.code', 'SERVICE_TYPE_IN_USE');
        $this->patchJson('/api/v1/admin/service-types/'.$used->id, ['is_active' => false])->assertOk()
            ->assertJsonPath('data.service_type.is_active', false);
        $this->deleteJson('/api/v1/admin/service-types/'.$unused->id)->assertOk();

        $this->assertDatabaseMissing('service_types', ['id' => $unused->id]);
        $this->assertDatabaseHas('audit_logs', ['event_type' => 'service_type.deleted', 'target_id' => $unused->id]);
    }

    public function test_support_reads_the_catalog_but_cannot_manage_it(): void
    {
        $this->signInAs('support');

        $this->getJson('/api/v1/admin/service-types')->assertOk()->assertJsonCount(4, 'data.items');
        $this->postJson('/api/v1/admin/service-types', ['code' => 'x_service', 'name_ar' => 'خدمة', 'name_en' => 'Service'])->assertForbidden();
        $this->patchJson('/api/v1/admin/service-types/'.$this->serviceType()->id, ['is_active' => false])->assertForbidden();
        $this->deleteJson('/api/v1/admin/service-types/'.$this->serviceType()->id)->assertForbidden();
    }
}
