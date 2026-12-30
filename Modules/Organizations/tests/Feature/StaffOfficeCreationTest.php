<?php

namespace Modules\Organizations\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Modules\AccessControl\Database\Seeders\AccessControlDatabaseSeeder;
use Modules\Catalog\Database\Seeders\GeographySeeder;
use Modules\Catalog\Infrastructure\Persistence\Models\Region;
use Modules\Identity\Infrastructure\Persistence\Models\StaffUser;
use Modules\Identity\Infrastructure\Persistence\Models\User;
use Modules\Organizations\Infrastructure\Persistence\Models\Organization;
use Tests\TestCase;

/**
 * Dashboard «إضافة مكتب عقاري»: the team registers a real estate office for
 * an existing customer account and verifies it at once, with the decision
 * recorded in the office's verification history.
 */
class StaffOfficeCreationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Storage::fake('public');
        $this->seed(GeographySeeder::class);
        $this->seed(AccessControlDatabaseSeeder::class);
    }

    public function test_admin_registers_a_verified_office_for_an_existing_customer(): void
    {
        $owner = User::factory()->create(['phone' => '+963944555666', 'requested_account_types' => ['individual']]);
        $staff = $this->signInAs('admin');

        $id = $this->post('/api/v1/admin/organizations', $this->office($owner) + [
            'logo' => UploadedFile::fake()->image('logo.png', 300, 300),
        ], ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonPath('data.organization.commercial_name', 'مكتب الياسمين العقاري')
            ->assertJsonPath('data.organization.verification_status', 'verified')
            ->assertJsonPath('data.organization.account_status', 'active')
            ->json('data.organization.id');

        $organization = Organization::query()->findOrFail($id);
        $this->assertSame($owner->id, $organization->owner_user_id);
        $this->assertNotNull($organization->verified_at);
        $this->assertSame(['+963944555666'], $organization->contact_numbers);
        $this->assertNotNull($organization->logo_path);
        $this->assertDatabaseHas('organization_capabilities', ['organization_id' => $id, 'type' => 'real_estate_office', 'status' => 'active']);
        $this->assertDatabaseHas('organization_verification_decisions', ['reviewer_id' => $staff->id, 'decision' => 'approved', 'reason' => 'راجعت السجل التجاري مع صاحب المكتب']);
        $this->assertDatabaseHas('audit_logs', ['event_type' => 'organization.created_by_staff', 'target_id' => $id]);
        $this->assertContains('office', $owner->refresh()->requested_account_types);

        // The office page shows the decision like any other verification.
        $this->getJson('/api/v1/admin/organizations/'.$id)->assertOk()
            ->assertJsonPath('data.verifications.0.status', 'approved')
            ->assertJsonPath('data.verifications.0.decision.decision', 'approved');

        // The owner finds the office in the app.
        $this->withoutToken();
        $this->app['auth']->forgetGuards();
        Sanctum::actingAs($owner, ['customer']);
        $this->getJson('/api/v1/mobile/organizations/me')->assertOk()->assertJsonPath('data.organization.id', $id);
    }

    public function test_an_owner_has_one_office_and_the_registration_number_is_unique(): void
    {
        $owner = User::factory()->create();
        $this->signInAs('admin');

        $this->postJson('/api/v1/admin/organizations', $this->office($owner, ['commercial_registration_number' => 'CR-778899']))->assertCreated();
        $this->postJson('/api/v1/admin/organizations', $this->office($owner))
            ->assertStatus(409)->assertJsonPath('error.code', 'ORGANIZATION_ALREADY_REGISTERED');
        $this->postJson('/api/v1/admin/organizations', $this->office(User::factory()->create(), ['commercial_registration_number' => 'CR-778899']))
            ->assertUnprocessable()->assertJsonValidationErrors(['commercial_registration_number'], 'error.details');
    }

    public function test_owner_note_and_office_fields_are_required_and_the_type_is_fixed(): void
    {
        $suspended = User::factory()->create(['status' => 'suspended']);
        $this->signInAs('admin');

        $this->postJson('/api/v1/admin/organizations', [])->assertUnprocessable()
            ->assertJsonValidationErrors(['owner_user_id', 'note'], 'error.details');
        $this->postJson('/api/v1/admin/organizations', $this->office($suspended))->assertUnprocessable()
            ->assertJsonValidationErrors(['owner_user_id'], 'error.details');
        $this->postJson('/api/v1/admin/organizations', $this->office(User::factory()->create(), ['type' => 'property_developer']))
            ->assertUnprocessable()->assertJsonValidationErrors(['type'], 'error.details');
        $this->postJson('/api/v1/admin/organizations', $this->office(User::factory()->create(), ['commercial_name' => null]))
            ->assertUnprocessable()->assertJsonValidationErrors(['commercial_name'], 'error.details');
    }

    public function test_only_holders_of_the_permission_register_offices(): void
    {
        $this->signInAs('reviewer');

        $this->postJson('/api/v1/admin/organizations', $this->office(User::factory()->create()))->assertForbidden();
        $this->assertSame(0, Organization::query()->count());
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function office(User $owner, array $overrides = []): array
    {
        return $overrides + [
            'owner_user_id' => $owner->id,
            'commercial_name' => 'مكتب الياسمين العقاري',
            'address' => 'دمشق، المزة، شارع الجلاء',
            'region_id' => Region::query()->where('code', 'damascus-mazzeh')->valueOrFail('id'),
            'note' => 'راجعت السجل التجاري مع صاحب المكتب',
        ];
    }

    private function signInAs(string $role): StaffUser
    {
        $staff = StaffUser::factory()->create(['mfa_confirmed_at' => now()]);
        $staff->assignRole($role);
        $this->withoutToken();
        $this->actingAsStaff($staff);

        return $staff;
    }
}
