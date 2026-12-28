<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Modules\AccessControl\Database\Seeders\AccessControlDatabaseSeeder;
use Modules\Catalog\Database\Seeders\GeographySeeder;
use Modules\Identity\Infrastructure\Persistence\Models\StaffUser;
use Modules\Identity\Infrastructure\Persistence\Models\User;
use Tests\TestCase;

/**
 * Catalog records, exchange rates and the verification decision are returned
 * in closed, documented shapes rather than as raw database rows
 * (DASHBOARD_API appendix C item 5).
 */
class AdminRecordShapeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(AccessControlDatabaseSeeder::class);
    }

    public function test_catalog_records_have_a_fixed_field_set_everywhere(): void
    {
        $this->seed(GeographySeeder::class);
        $this->actingAsStaff($this->admin());

        $created = $this->postJson('/api/v1/admin/catalog/attributes', [
            'code' => 'has_lift', 'label_ar' => 'مصعد', 'label_en' => 'Lift', 'value_type' => 'boolean',
        ])->assertCreated()->json('data.item');
        $this->assertSame([
            'id', 'code', 'label_ar', 'label_en', 'value_type', 'display_group', 'icon_key', 'unit',
            'numeric_min', 'numeric_max', 'text_min_length', 'text_max_length', 'is_active', 'created_at', 'updated_at',
        ], array_keys($created));
        // Database defaults are reflected in the response.
        $this->assertSame('specification', $created['display_group']);
        $this->assertTrue($created['is_active']);

        $region = $this->getJson('/api/v1/admin/catalog/regions')->assertOk()->json('data.items.data.0');
        $this->assertSame(['id', 'parent_id', 'code', 'name_ar', 'name_en', 'kind', 'display_order', 'is_active', 'created_at', 'updated_at'], array_keys($region));

        $this->patchJson('/api/v1/admin/catalog/attributes/'.$created['id'], ['label_en' => 'Elevator'])->assertOk()
            ->assertJsonPath('data.item.label_en', 'Elevator');

        $public = $this->getJson('/api/v1/public/catalog/regions?kind=governorate')->assertOk()->json('data.items.0');
        $this->assertSame(array_keys($region), array_keys($public));
    }

    public function test_exchange_rates_have_a_fixed_field_set(): void
    {
        $this->actingAsStaff($this->admin());

        $rate = $this->postJson('/api/v1/admin/settings/exchange-rates', [
            'base_currency' => 'usd', 'quote_currency' => 'syp', 'rate' => '13000.5', 'effective_at' => '2026-12-01T00:00:00Z', 'reason' => 'Central bank bulletin',
        ])->assertCreated()->json('data.exchange_rate');

        $expected = ['id', 'base_currency', 'quote_currency', 'rate', 'effective_at', 'created_by', 'reason', 'created_at', 'updated_at'];
        $this->assertSame($expected, array_keys($rate));
        $this->assertSame('13000.5000000000', $rate['rate']);
        $this->assertSame($expected, array_keys($this->getJson('/api/v1/admin/settings/exchange-rates')->assertOk()->json('data.items.data.0')));
    }

    public function test_verification_decision_returns_the_staff_verification_shape(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        $this->seed(GeographySeeder::class);
        $regionId = (string) \Illuminate\Support\Facades\DB::table('catalog_regions')->where('code', 'damascus-malki')->value('id');
        $owner = User::factory()->create();
        Sanctum::actingAs($owner, ['customer']);
        $organizationId = $this->postJson('/api/v1/mobile/organizations', [
            'commercial_name' => 'Inside Office', 'commercial_registration_number' => 'CR 777', 'address' => 'Damascus', 'region_id' => $regionId, 'contact_numbers' => ['+963944123456'],
        ])->assertCreated()->json('data.organization.id');
        $this->postJson('/api/v1/mobile/organizations/'.$organizationId.'/documents', [
            'document_type' => 'commercial_registration', 'document' => UploadedFile::fake()->create('license.pdf', 120, 'application/pdf'),
        ])->assertCreated();
        $this->postJson('/api/v1/mobile/organizations/'.$organizationId.'/documents', [
            'document_type' => 'activity_proof', 'document' => UploadedFile::fake()->create('activity.pdf', 60, 'application/pdf'),
        ])->assertCreated();
        $this->postJson('/api/v1/mobile/organizations/'.$organizationId.'/documents', [
            'document_type' => 'company_notice', 'document' => UploadedFile::fake()->create('notice.pdf', 40, 'application/pdf'),
        ])->assertCreated();
        $verificationId = $this->postJson('/api/v1/mobile/organizations/'.$organizationId.'/submit-verification')->assertAccepted()->json('data.verification.id');

        $reviewer = StaffUser::factory()->create(['mfa_confirmed_at' => now()]);
        $reviewer->assignRole('reviewer');
        $this->actingAsStaff($reviewer);

        $this->postJson('/api/v1/admin/organizations/verifications/'.$verificationId.'/decision', ['decision' => 'rejected', 'reason' => 'Document is not readable'])
            ->assertOk()
            ->assertJsonPath('data.verification.id', $verificationId)
            ->assertJsonPath('data.verification.status', 'rejected')
            ->assertJsonPath('data.verification.decision.decision', 'rejected')
            ->assertJsonPath('data.verification.decision.reason', 'Document is not readable')
            ->assertJsonPath('data.verification.decision.reviewer_id', $reviewer->id)
            ->assertJsonMissingPath('data.verification.locked_by');
    }

    private function admin(): StaffUser
    {
        $staff = StaffUser::factory()->create(['mfa_confirmed_at' => now()]);
        $staff->assignRole('admin');

        return $staff;
    }
}
