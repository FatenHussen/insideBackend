<?php

namespace Modules\Organizations\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Modules\AccessControl\Database\Seeders\AccessControlDatabaseSeeder;
use Modules\Identity\Infrastructure\Persistence\Models\StaffUser;
use Modules\Identity\Infrastructure\Persistence\Models\User;
use Modules\Organizations\Infrastructure\Persistence\Models\Organization;
use Tests\TestCase;

/**
 * Mobile office onboarding: name, area, address and optional logo first, with
 * the commercial registration number supplied before verification.
 */
class OfficeOnboardingTest extends TestCase
{
    use RefreshDatabase;

    private string $governorateId;

    private string $regionId;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Storage::fake('public');
        $this->seed(AccessControlDatabaseSeeder::class);
        $this->governorateId = $this->region(null, 'test-governorate', 'دمشق', 'Damascus', 'governorate');
        $this->regionId = $this->region($this->governorateId, 'test-malki', 'المالكي', 'Malki', 'region');
    }

    public function test_office_registers_with_name_and_address_only_and_contacts_default_to_the_owner_phone(): void
    {
        $owner = User::factory()->create(['phone' => '+963944123456', 'display_name' => null]);
        Sanctum::actingAs($owner, ['customer']);
        // Screens 07–09 ask for no personal name, so the office itself completes onboarding.
        $this->getJson('/api/v1/mobile/auth/me')->assertOk()
            ->assertJsonPath('data.user.profile_completed', false)
            ->assertJsonPath('data.user.has_organization', false);

        $response = $this->postJson('/api/v1/mobile/organizations', [
            'commercial_name' => 'Al Khair Office', 'address' => 'Malki, Main Street', 'region_id' => $this->regionId,
            'whatsapp_number' => '0944 765 432',
            'logo' => UploadedFile::fake()->image('logo.png'), 'cover' => UploadedFile::fake()->image('cover.jpg', 1200, 600),
        ])->assertCreated();
        $id = $response->json('data.organization.id');

        $response->assertJsonPath('data.organization.contact_numbers', ['+963944123456'])
            ->assertJsonPath('data.organization.whatsapp_number', '+963944765432')
            ->assertJsonPath('data.organization.region', [
                'id' => $this->regionId, 'name_ar' => 'المالكي', 'name_en' => 'Malki',
                'governorate' => ['id' => $this->governorateId, 'name_ar' => 'دمشق', 'name_en' => 'Damascus'],
            ])
            ->assertJsonPath('data.organization.logo_url', route('api.v1.mobile.organizations.logo', $id))
            ->assertJsonPath('data.organization.cover_url', route('api.v1.mobile.organizations.cover', $id))
            ->assertJsonPath('data.organization.has_commercial_registration_number', false)
            ->assertJsonPath('data.organization.commercial_registration_number', null)
            ->assertJsonPath('data.organization.verification_status', 'draft')
            ->assertJsonPath('data.organization.capabilities', [['type' => 'real_estate_office', 'status' => 'inactive']]);
        // The account type picked on the welcome screen follows the office, with no extra profile call.
        $this->assertSame(['individual', 'office'], $owner->refresh()->requested_account_types);

        $organization = Organization::query()->findOrFail($id);
        $this->assertNull($organization->getAttribute('commercial_registration_number'));
        $this->assertNull($organization->commercial_registration_hash);
        Storage::disk('public')->assertExists([(string) $organization->logo_path, (string) $organization->cover_path]);
        $this->getJson('/api/v1/mobile/organizations/me')->assertOk()
            ->assertJsonPath('data.organization.cover_url', route('api.v1.mobile.organizations.cover', $id));
        $this->getJson('/api/v1/mobile/auth/me')->assertOk()
            ->assertJsonPath('data.user.display_name', null)
            ->assertJsonPath('data.user.profile_completed', true)
            ->assertJsonPath('data.user.has_organization', true)
            ->assertJsonPath('data.user.organization_verified', false);
    }

    public function test_a_developer_registers_now_and_waits_for_capability_review(): void
    {
        $owner = User::factory()->create();
        Sanctum::actingAs($owner, ['customer']);
        $this->postJson('/api/v1/mobile/organizations', ['commercial_name' => 'Builder', 'address' => 'Damascus', 'region_id' => $this->regionId, 'type' => 'shop'])
            ->assertUnprocessable()->assertJsonValidationErrors(['type'], 'error.details');

        $id = $this->postJson('/api/v1/mobile/organizations', ['commercial_name' => 'Builder', 'address' => 'Damascus', 'region_id' => $this->regionId, 'type' => 'property_developer'])
            ->assertCreated()
            ->assertJsonPath('data.organization.capabilities', [['type' => 'property_developer', 'status' => 'inactive']])
            ->json('data.organization.id');
        $this->assertSame(['individual', 'developer'], $owner->refresh()->requested_account_types);
        $this->assertDatabaseMissing('organization_capabilities', ['organization_id' => $id, 'type' => 'real_estate_office']);

        // Office verification is not its path; capability review is, and it is not open yet (GAP-019).
        $this->getJson('/api/v1/mobile/organizations/'.$id.'/documents')->assertOk()->assertJsonPath('data.requirements', []);
        $this->postJson('/api/v1/mobile/organizations/'.$id.'/documents', ['document_type' => 'commercial_registration', 'document' => UploadedFile::fake()->create('license.pdf', 120, 'application/pdf')])
            ->assertConflict()
            ->assertJsonPath('error.code', 'ORGANIZATION_NOT_AN_OFFICE')
            ->assertJsonPath('error.details.capabilities', ['property_developer'])
            ->assertJsonPath('error.details.capability_review_open', false);
        $this->postJson('/api/v1/mobile/organizations/'.$id.'/submit-verification')->assertConflict()->assertJsonPath('error.code', 'ORGANIZATION_NOT_AN_OFFICE');
        $this->patchJson('/api/v1/mobile/organizations/'.$id, ['type' => 'real_estate_office'])
            ->assertUnprocessable()->assertJsonValidationErrors(['type'], 'error.details');

        Sanctum::actingAs(User::factory()->create(), ['customer']);
        $this->getJson('/api/v1/mobile/organizations/'.$id.'/documents')->assertNotFound();
    }

    public function test_offices_without_a_registration_number_do_not_collide(): void
    {
        foreach (['First Office', 'Second Office'] as $name) {
            Sanctum::actingAs(User::factory()->create(), ['customer']);
            $this->postJson('/api/v1/mobile/organizations', ['commercial_name' => $name, 'address' => 'Damascus', 'region_id' => $this->regionId])->assertCreated()
                ->assertJsonPath('data.organization.region.id', $this->regionId)
                ->assertJsonPath('data.organization.logo_url', null)
                ->assertJsonPath('data.organization.cover_url', null);
        }

        $this->assertSame(2, Organization::query()->whereNull('commercial_registration_hash')->count());
    }

    public function test_profile_inputs_are_validated(): void
    {
        $this->region($this->governorateId, 'test-closed', 'مغلقة', 'Closed', 'region', false);
        $inactiveRegionId = (string) DB::table('catalog_regions')->where('code', 'test-closed')->value('id');
        Sanctum::actingAs(User::factory()->create(), ['customer']);

        $this->postJson('/api/v1/mobile/organizations', ['commercial_name' => 'Office', 'address' => 'Damascus', 'region_id' => $inactiveRegionId])
            ->assertUnprocessable()->assertJsonValidationErrors(['region_id'], 'error.details');
        $this->postJson('/api/v1/mobile/organizations', ['commercial_name' => 'Office', 'address' => 'Damascus', 'region_id' => $this->regionId, 'whatsapp_number' => '12'])
            ->assertUnprocessable()->assertJsonValidationErrors(['whatsapp_number'], 'error.details');
        $this->postJson('/api/v1/mobile/organizations', ['commercial_name' => 'Office', 'address' => 'Damascus', 'region_id' => $this->regionId, 'cover' => UploadedFile::fake()->create('cover.pdf', 10, 'application/pdf')])
            ->assertUnprocessable()->assertJsonValidationErrors(['cover'], 'error.details');
        $this->postJson('/api/v1/mobile/organizations', ['commercial_name' => 'Office', 'region_id' => $this->regionId])
            ->assertUnprocessable()->assertJsonValidationErrors(['address'], 'error.details');
        $this->postJson('/api/v1/mobile/organizations', ['commercial_name' => 'Office', 'address' => 'Damascus'])
            ->assertUnprocessable()->assertJsonValidationErrors(['region_id'], 'error.details');
        // The wrong row of the contact list is the one reported.
        $this->postJson('/api/v1/mobile/organizations', ['commercial_name' => 'Office', 'address' => 'Damascus', 'region_id' => $this->regionId, 'contact_numbers' => ['+963944123456', '12']])
            ->assertUnprocessable()->assertJsonValidationErrors(['contact_numbers.1'], 'error.details');
        // «92 / 300 حرف» on the profile screen.
        $this->postJson('/api/v1/mobile/organizations', ['commercial_name' => 'Office', 'address' => 'Damascus', 'region_id' => $this->regionId, 'description' => str_repeat('ب', 301)])
            ->assertUnprocessable()->assertJsonValidationErrors(['description'], 'error.details');
        $this->postJson('/api/v1/mobile/organizations', ['commercial_name' => 'Office', 'address' => 'Damascus', 'region_id' => $this->regionId, 'working_hours' => str_repeat('9', 121)])
            ->assertUnprocessable()->assertJsonValidationErrors(['working_hours'], 'error.details');
        $this->assertDatabaseCount('organizations', 0);

        $this->postJson('/api/v1/mobile/organizations', [
            'commercial_name' => 'Office', 'address' => 'Damascus', 'region_id' => $this->regionId,
            'description' => str_repeat('ب', 300), 'working_hours' => ' السبت – الخميس · 9:00 – 18:00 ',
        ])->assertCreated()->assertJsonPath('data.organization.working_hours', 'السبت – الخميس · 9:00 – 18:00');
    }

    public function test_the_office_submits_without_a_registration_number_and_the_reviewer_records_it_on_approval(): void
    {
        Sanctum::actingAs(User::factory()->create(), ['customer']);
        $this->postJson('/api/v1/mobile/organizations', ['commercial_name' => 'Taken Office', 'address' => 'Damascus', 'region_id' => $this->regionId, 'commercial_registration_number' => 'CR 900'])->assertCreated();

        $owner = User::factory()->create();
        Sanctum::actingAs($owner, ['customer']);
        $id = $this->postJson('/api/v1/mobile/organizations', ['commercial_name' => 'Late Office', 'address' => 'Damascus', 'region_id' => $this->regionId])->assertCreated()->json('data.organization.id');
        $this->postJson('/api/v1/mobile/organizations/'.$id.'/documents', ['document_type' => 'tax_card', 'document' => UploadedFile::fake()->create('tax.pdf', 10, 'application/pdf')])
            ->assertUnprocessable()->assertJsonPath('error.code', 'ORGANIZATION_DOCUMENT_TYPE_UNKNOWN');
        $this->postJson('/api/v1/mobile/organizations/'.$id.'/documents', ['document_type' => 'activity_proof', 'document' => UploadedFile::fake()->create('license.pdf', 120, 'application/pdf')])->assertCreated();

        $this->postJson('/api/v1/mobile/organizations/'.$id.'/submit-verification')
            ->assertUnprocessable()
            ->assertJsonPath('error.code', 'ORGANIZATION_DOCUMENTS_MISSING')
            ->assertJsonPath('error.details.missing', ['owner_identity']);
        $this->assertDatabaseHas('organizations', ['id' => $id, 'verification_status' => 'draft']);
        $this->assertDatabaseCount('organization_verification_requests', 0);

        $this->getJson('/api/v1/mobile/organizations/'.$id.'/documents')->assertOk()
            ->assertJsonCount(2, 'data.requirements')
            ->assertJsonPath('data.requirements.0.code', 'owner_identity')
            ->assertJsonPath('data.requirements.0.name.ar', 'هوية صاحب الحساب أو المفوّض')
            ->assertJsonPath('data.requirements.0.is_required', true)
            ->assertJsonPath('data.requirements.0.document_id', null)
            ->assertJsonPath('data.requirements.1.code', 'activity_proof')
            ->assertJsonPath('data.requirements.1.name.ar', 'وثيقة تثبت النشاط (رخصة أو عقد)')
            ->assertJsonPath('data.documents.0.document_type', 'activity_proof')
            ->assertJsonPath('data.documents.0.is_current', true)
            ->assertJsonMissingPath('data.documents.0.path');
        $identityId = $this->postJson('/api/v1/mobile/organizations/'.$id.'/documents', ['document_type' => 'owner_identity', 'document' => UploadedFile::fake()->create('id.pdf', 60, 'application/pdf')])
            ->assertCreated()->json('data.document.id');
        $this->getJson('/api/v1/mobile/organizations/'.$id.'/documents')->assertOk()->assertJsonPath('data.requirements.0.document_id', $identityId);
        $verificationId = $this->postJson('/api/v1/mobile/organizations/'.$id.'/submit-verification')->assertAccepted()->json('data.verification.id');

        $this->signInReviewer();
        $this->postJson('/api/v1/admin/organizations/verifications/'.$verificationId.'/decision', ['decision' => 'approved', 'commercial_registration_number' => ' cr 900 '])
            ->assertUnprocessable()->assertJsonValidationErrors(['commercial_registration_number'], 'error.details');
        $this->postJson('/api/v1/admin/organizations/verifications/'.$verificationId.'/decision', ['decision' => 'approved', 'commercial_registration_number' => 'CR 902'])->assertOk();
        $this->assertSame(hash('sha256', 'CR 902'), Organization::query()->findOrFail($id)->commercial_registration_hash);
        $this->assertDatabaseHas('organizations', ['id' => $id, 'verification_status' => 'verified']);
        $this->assertDatabaseHas('organization_capabilities', ['organization_id' => $id, 'type' => 'real_estate_office', 'status' => 'active']);
    }

    public function test_an_office_working_under_a_licence_or_contract_is_approved_without_a_registration_number(): void
    {
        $owner = User::factory()->create();
        Sanctum::actingAs($owner, ['customer']);
        $id = $this->postJson('/api/v1/mobile/organizations', ['commercial_name' => 'Contract Office', 'address' => 'Damascus', 'region_id' => $this->regionId])->assertCreated()->json('data.organization.id');
        foreach (['owner_identity', 'activity_proof'] as $type) {
            $this->postJson('/api/v1/mobile/organizations/'.$id.'/documents', ['document_type' => $type, 'document' => UploadedFile::fake()->create($type.'.pdf', 60, 'application/pdf')])->assertCreated();
        }
        $verificationId = $this->postJson('/api/v1/mobile/organizations/'.$id.'/submit-verification')->assertAccepted()->json('data.verification.id');

        $this->signInReviewer();
        $this->postJson('/api/v1/admin/organizations/verifications/'.$verificationId.'/decision', ['decision' => 'approved'])->assertOk();

        $this->assertDatabaseHas('organizations', ['id' => $id, 'verification_status' => 'verified', 'commercial_registration_hash' => null]);
        $this->assertDatabaseHas('organization_capabilities', ['organization_id' => $id, 'type' => 'real_estate_office', 'status' => 'active']);
    }

    public function test_the_owner_may_still_add_the_registration_number_to_the_profile(): void
    {
        Sanctum::actingAs(User::factory()->create(), ['customer']);
        $this->postJson('/api/v1/mobile/organizations', ['commercial_name' => 'Taken Office', 'address' => 'Damascus', 'region_id' => $this->regionId, 'commercial_registration_number' => 'CR 900'])->assertCreated();

        $owner = User::factory()->create();
        Sanctum::actingAs($owner, ['customer']);
        $id = $this->postJson('/api/v1/mobile/organizations', ['commercial_name' => 'Late Office', 'address' => 'Damascus', 'region_id' => $this->regionId])->assertCreated()->json('data.organization.id');
        $this->postJson('/api/v1/mobile/organizations/'.$id.'/documents', ['document_type' => 'activity_proof', 'document' => UploadedFile::fake()->create('license.pdf', 120, 'application/pdf')])->assertCreated();
        $this->postJson('/api/v1/mobile/organizations/'.$id.'/documents', ['document_type' => 'owner_identity', 'document' => UploadedFile::fake()->create('id.pdf', 60, 'application/pdf')])->assertCreated();

        $this->patchJson('/api/v1/mobile/organizations/'.$id, ['commercial_registration_number' => ' cr 900 '])
            ->assertUnprocessable()->assertJsonValidationErrors(['commercial_registration_number'], 'error.details');
        $this->patchJson('/api/v1/mobile/organizations/'.$id, ['commercial_registration_number' => 'CR 901', 'whatsapp_number' => '+963944765432', 'region_id' => $this->regionId])->assertOk()
            ->assertJsonPath('data.organization.has_commercial_registration_number', true)
            ->assertJsonPath('data.organization.whatsapp_number', '+963944765432')
            ->assertJsonPath('data.organization.region.id', $this->regionId)
            ->assertJsonPath('data.organization.commercial_registration_number', 'CR 901');
        $this->assertSame(hash('sha256', 'CR 901'), Organization::query()->findOrFail($id)->commercial_registration_hash);

        $this->postJson('/api/v1/mobile/organizations/'.$id.'/submit-verification')->assertAccepted()
            ->assertJsonPath('data.verification.status', 'pending');
    }

    public function test_owner_sees_uploaded_images_before_verification_and_others_do_not(): void
    {
        $owner = User::factory()->create();
        Sanctum::actingAs($owner, ['customer']);
        $id = $this->postJson('/api/v1/mobile/organizations', [
            'commercial_name' => 'Image Office', 'address' => 'Damascus', 'region_id' => $this->regionId,
            'logo' => UploadedFile::fake()->image('logo.png'), 'cover' => UploadedFile::fake()->image('cover.png'),
        ])->assertCreated()->json('data.organization.id');

        $this->get('/api/v1/mobile/organizations/'.$id.'/logo')->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $this->get('/api/v1/mobile/organizations/'.$id.'/cover')->assertOk();
        $this->getJson('/api/v1/public/organizations/'.$id.'/logo')->assertNotFound();
        $this->getJson('/api/v1/public/organizations/'.$id.'/cover')->assertNotFound();

        Sanctum::actingAs(User::factory()->create(), ['customer']);
        $this->getJson('/api/v1/mobile/organizations/'.$id.'/logo')->assertNotFound();
        $this->getJson('/api/v1/mobile/organizations/'.$id.'/cover')->assertNotFound();

        $withoutCover = $this->ownerOfficeWithoutImages();
        $this->getJson('/api/v1/mobile/organizations/'.$withoutCover.'/cover')->assertNotFound();
    }

    public function test_public_cover_is_served_like_the_logo_only_for_active_verified_offices(): void
    {
        $owner = User::factory()->create();
        Sanctum::actingAs($owner, ['customer']);
        $id = $this->postJson('/api/v1/mobile/organizations', [
            'commercial_name' => 'Public Office', 'address' => 'Damascus', 'commercial_registration_number' => 'CR 321',
            'region_id' => $this->regionId, 'whatsapp_number' => '+963944765432',
            'logo' => UploadedFile::fake()->image('logo.png'), 'cover' => UploadedFile::fake()->image('cover.png'),
        ])->assertCreated()->json('data.organization.id');
        $this->postJson('/api/v1/mobile/organizations/'.$id.'/documents', ['document_type' => 'activity_proof', 'document' => UploadedFile::fake()->create('license.pdf', 120, 'application/pdf')])->assertCreated();
        $this->postJson('/api/v1/mobile/organizations/'.$id.'/documents', ['document_type' => 'owner_identity', 'document' => UploadedFile::fake()->create('id.pdf', 60, 'application/pdf')])->assertCreated();
        $verificationId = $this->postJson('/api/v1/mobile/organizations/'.$id.'/submit-verification')->assertAccepted()->json('data.verification.id');

        $this->signInReviewer();
        $this->getJson('/api/v1/admin/organizations/verifications/'.$verificationId)->assertOk()
            ->assertJsonPath('data.organization.has_commercial_registration_number', true)
            ->assertJsonPath('data.organization.has_cover', true)
            ->assertJsonPath('data.organization.whatsapp_number', '+963944765432')
            ->assertJsonPath('data.organization.region.governorate.id', $this->governorateId);
        $this->postJson('/api/v1/admin/organizations/verifications/'.$verificationId.'/decision', ['decision' => 'approved'])->assertOk();

        $this->withoutToken();
        $this->getJson('/api/v1/public/organizations/'.$id)->assertOk()
            ->assertJsonPath('data.organization.logo_url', route('api.v1.public.organizations.logo', $id))
            ->assertJsonPath('data.organization.cover_url', route('api.v1.public.organizations.cover', $id))
            ->assertJsonPath('data.organization.region.id', $this->regionId)
            ->assertJsonMissingPath('data.organization.has_commercial_registration_number');
        $this->get('/api/v1/public/organizations/'.$id.'/cover')->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->get('/api/v1/public/organizations/'.$id.'/logo')->assertOk();

        Organization::query()->whereKey($id)->update(['account_status' => 'suspended']);
        $this->getJson('/api/v1/public/organizations/'.$id.'/cover')->assertNotFound();
        $this->getJson('/api/v1/public/organizations/'.$id.'/logo')->assertNotFound();
    }

    public function test_staff_office_views_handle_an_office_without_a_registration_number(): void
    {
        Sanctum::actingAs(User::factory()->create(), ['customer']);
        $id = $this->postJson('/api/v1/mobile/organizations', ['commercial_name' => 'Onboarding Office', 'address' => 'Damascus', 'region_id' => $this->regionId])
            ->assertCreated()->json('data.organization.id');

        $this->signInReviewer();
        $this->getJson('/api/v1/admin/organizations')->assertOk()
            ->assertJsonPath('data.items.0.id', $id)
            ->assertJsonPath('data.items.0.has_commercial_registration_number', false)
            ->assertJsonPath('data.items.0.has_cover', false)
            ->assertJsonPath('data.items.0.whatsapp_number', null)
            ->assertJsonPath('data.items.0.region.id', $this->regionId);
        $this->getJson('/api/v1/admin/organizations/'.$id)->assertOk()
            ->assertJsonPath('data.organization.has_commercial_registration_number', false)
            ->assertJsonPath('data.verifications', []);
    }

    /** Signs in a new owner whose office has neither a logo nor a cover. */
    private function ownerOfficeWithoutImages(): string
    {
        Sanctum::actingAs(User::factory()->create(), ['customer']);

        return (string) $this->postJson('/api/v1/mobile/organizations', ['commercial_name' => 'Plain Office', 'address' => 'Damascus', 'region_id' => $this->regionId])
            ->assertCreated()->json('data.organization.id');
    }

    /** Organizations does not depend on Catalog, so regions are written by table name. */
    private function region(?string $parentId, string $code, string $nameAr, string $nameEn, string $kind, bool $active = true): string
    {
        $id = fake()->uuid();
        DB::table('catalog_regions')->insert([
            'id' => $id, 'parent_id' => $parentId, 'code' => $code, 'name_ar' => $nameAr, 'name_en' => $nameEn,
            'kind' => $kind, 'display_order' => 10, 'is_active' => $active, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return $id;
    }

    private function signInReviewer(): void
    {
        $staff = StaffUser::factory()->create(['mfa_confirmed_at' => now()]);
        $staff->assignRole('reviewer');
        $this->withoutToken();
        $this->actingAsStaff($staff);
    }
}
