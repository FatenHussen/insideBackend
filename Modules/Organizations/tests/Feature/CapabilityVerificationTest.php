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
use Modules\Organizations\Database\Seeders\CapabilityDocumentRequirementSeeder;
use Modules\Organizations\Infrastructure\Persistence\Models\CapabilityDocument;
use Modules\Organizations\Infrastructure\Persistence\Models\CapabilityRequest;
use Tests\TestCase;

/**
 * FR-INV-01 / UC-30 / BR-36 (D3): developer and investment-company
 * capabilities are verified separately from the office, and one organization
 * may hold both without a second personal identity (GAP-004).
 */
class CapabilityVerificationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['inside.features.investments' => true]);
        Storage::fake('local');
        Storage::fake('public');
        $this->seed(AccessControlDatabaseSeeder::class);
        $this->seed(CapabilityDocumentRequirementSeeder::class);
        $governorateId = fake()->uuid();
        $this->regionId = fake()->uuid();
        DB::table('catalog_regions')->insert([
            ['id' => $governorateId, 'parent_id' => null, 'code' => 'test-governorate', 'name_ar' => 'دمشق', 'name_en' => 'Damascus', 'kind' => 'governorate', 'display_order' => 1, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()],
            ['id' => $this->regionId, 'parent_id' => $governorateId, 'code' => 'test-malki', 'name_ar' => 'المالكي', 'name_en' => 'Malki', 'kind' => 'region', 'display_order' => 10, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()],
        ]);
    }

    private string $regionId;

    public function test_one_organization_holds_both_capabilities_without_touching_the_office_verification(): void
    {
        [$owner, $organizationId] = $this->organization();
        $base = '/api/v1/mobile/organizations/'.$organizationId.'/capabilities';

        $this->postJson($base, ['type' => 'property_developer'])->assertCreated()->assertJsonPath('data.capability.status', 'inactive');
        $this->postJson($base, ['type' => 'property_developer'])->assertOk();
        $this->postJson($base, ['type' => 'investment_company'])->assertCreated()
            ->assertJsonPath('data.capability.requirements.0.is_required', true);

        $this->uploadRequired($organizationId, 'property_developer', ['commercial_registration', 'developer_license']);
        $this->uploadRequired($organizationId, 'investment_company', ['commercial_registration', 'investment_license', 'articles_of_association']);
        $developerRequest = $this->postJson($base.'/property_developer/submit')->assertAccepted()->assertJsonPath('data.request.status', 'pending')->json('data.request.id');
        $companyRequest = $this->postJson($base.'/investment_company/submit')->assertAccepted()->json('data.request.id');

        $this->signIn('reviewer');
        $this->getJson('/api/v1/admin/organizations/capability-requests')->assertOk()->assertJsonPath('data.pagination.total', 2);
        $this->getJson('/api/v1/admin/organizations/capability-requests/'.$developerRequest)->assertOk()
            ->assertJsonCount(2, 'data.documents')
            ->assertJsonMissingPath('data.documents.0.path');
        $this->postJson('/api/v1/admin/organizations/capability-requests/'.$developerRequest.'/decision', ['decision' => 'approved'])->assertOk();
        $this->postJson('/api/v1/admin/organizations/capability-requests/'.$companyRequest.'/decision', ['decision' => 'approved'])->assertOk();

        $this->assertDatabaseHas('organization_capabilities', ['organization_id' => $organizationId, 'type' => 'property_developer', 'status' => 'active']);
        $this->assertDatabaseHas('organization_capabilities', ['organization_id' => $organizationId, 'type' => 'investment_company', 'status' => 'active']);
        $this->assertDatabaseHas('organization_capabilities', ['organization_id' => $organizationId, 'type' => 'real_estate_office', 'status' => 'inactive']);
        $this->assertDatabaseHas('organizations', ['id' => $organizationId, 'verification_status' => 'draft']);
        $this->assertDatabaseCount('organization_verification_requests', 0);
        $this->assertDatabaseCount('organization_documents', 0);
        $this->assertDatabaseCount('identity_users', 1);
        $this->assertDatabaseHas('audit_logs', ['event_type' => 'organization.capability_decided', 'target_id' => $developerRequest]);
        $this->assertDatabaseHas('analytics_events', ['event_type' => 'organization.capability_activated', 'subject_id' => $organizationId]);

        $this->actingAsCustomer($owner);
        $this->getJson($base)->assertOk()
            ->assertJsonPath('data.capabilities.0.type', 'property_developer')
            ->assertJsonPath('data.capabilities.0.status', 'active')
            ->assertJsonPath('data.capabilities.1.status', 'active');
        $this->getJson('/api/v1/mobile/notifications')->assertOk()->assertJsonPath('data.items.0.type', 'organization.capability_approved');
    }

    public function test_an_approved_developer_has_a_public_profile_without_office_verification(): void
    {
        Storage::disk('public')->put('organizations/logo.png', 'logo-bytes');
        [, $organizationId] = $this->organization();
        DB::table('organizations')->where('id', $organizationId)->update(['logo_path' => 'organizations/logo.png']);
        $requestId = $this->submitCapability($organizationId, 'property_developer', ['commercial_registration', 'developer_license']);

        $this->withoutToken();
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/public/organizations/'.$organizationId)->assertNotFound();
        $this->get('/api/v1/public/organizations/'.$organizationId.'/logo')->assertNotFound();

        $this->signIn('reviewer');
        $this->postJson('/api/v1/admin/organizations/capability-requests/'.$requestId.'/decision', ['decision' => 'approved'])->assertOk();
        $this->withoutToken();
        $this->app['auth']->forgetGuards();

        $this->getJson('/api/v1/public/organizations/'.$organizationId)->assertOk()
            ->assertJsonPath('data.organization.verification_status', 'draft')
            ->assertJsonPath('data.organization.active_capabilities', ['property_developer'])
            ->assertJsonPath('data.organization.verified_badge_eligible', false)
            ->assertJsonMissingPath('data.organization.commercial_registration_number');
        $this->get('/api/v1/public/organizations/'.$organizationId.'/logo')->assertOk();

        // Hidden again while investments are off or the account is suspended.
        config(['inside.features.investments' => false]);
        $this->getJson('/api/v1/public/organizations/'.$organizationId)->assertNotFound();
        config(['inside.features.investments' => true]);
        DB::table('organizations')->where('id', $organizationId)->update(['account_status' => 'suspended', 'suspended_at' => now()]);
        $this->getJson('/api/v1/public/organizations/'.$organizationId)->assertNotFound();
        $this->get('/api/v1/public/organizations/'.$organizationId.'/logo')->assertNotFound();
    }

    public function test_a_verified_office_keeps_its_status_when_a_capability_is_rejected(): void
    {
        [$owner, $organizationId] = $this->organization();
        DB::table('organizations')->where('id', $organizationId)->update(['verification_status' => 'verified', 'verified_at' => now()]);
        DB::table('organization_capabilities')->where('organization_id', $organizationId)->update(['status' => 'active']);
        $requestId = $this->submitCapability($organizationId, 'property_developer', ['commercial_registration', 'developer_license']);

        $this->signIn('reviewer');
        $this->postJson('/api/v1/admin/organizations/capability-requests/'.$requestId.'/decision', ['decision' => 'rejected'])->assertUnprocessable();
        $this->postJson('/api/v1/admin/organizations/capability-requests/'.$requestId.'/decision', ['decision' => 'rejected', 'reason' => 'Licence expired'])->assertOk();
        $this->postJson('/api/v1/admin/organizations/capability-requests/'.$requestId.'/decision', ['decision' => 'approved'])
            ->assertConflict()->assertJsonPath('error.code', 'CAPABILITY_REQUEST_ALREADY_DECIDED');

        $this->assertDatabaseHas('organizations', ['id' => $organizationId, 'verification_status' => 'verified']);
        $this->assertDatabaseHas('organization_capabilities', ['organization_id' => $organizationId, 'type' => 'real_estate_office', 'status' => 'active']);
        $this->assertDatabaseHas('organization_capabilities', ['organization_id' => $organizationId, 'type' => 'property_developer', 'status' => 'rejected']);

        $this->actingAsCustomer($owner);
        $this->getJson('/api/v1/mobile/organizations/'.$organizationId.'/capabilities')->assertOk()
            ->assertJsonPath('data.capabilities.0.latest_request.decision_reason', 'Licence expired')
            ->assertJsonMissingPath('data.capabilities.0.latest_request.decided_by');
        $this->uploadRequired($organizationId, 'property_developer', ['developer_license']);
        $this->postJson('/api/v1/mobile/organizations/'.$organizationId.'/capabilities/property_developer/submit')
            ->assertAccepted()->assertJsonPath('data.request.submission_version', 2);
    }

    public function test_submission_needs_every_required_document_of_the_type(): void
    {
        [, $organizationId] = $this->organization();
        $base = '/api/v1/mobile/organizations/'.$organizationId.'/capabilities';

        $this->postJson($base.'/investment_company/submit')->assertConflict()->assertJsonPath('error.code', 'CAPABILITY_NOT_REQUESTED');
        $this->postJson($base, ['type' => 'investment_company'])->assertCreated();
        $this->postJson($base, ['type' => 'real_estate_office'])->assertUnprocessable();
        $this->post($base.'/investment_company/documents', ['document_type' => 'developer_license', 'document' => UploadedFile::fake()->create('l.pdf', 10, 'application/pdf')], ['Accept' => 'application/json'])
            ->assertUnprocessable()->assertJsonPath('error.code', 'CAPABILITY_DOCUMENT_TYPE_UNKNOWN');
        $this->uploadRequired($organizationId, 'investment_company', ['commercial_registration']);

        $this->postJson($base.'/investment_company/submit')->assertUnprocessable()
            ->assertJsonPath('error.code', 'CAPABILITY_DOCUMENTS_MISSING')
            ->assertJsonPath('error.details.missing', ['articles_of_association', 'investment_license']);
        $this->assertDatabaseCount('organization_capability_requests', 0);
    }

    public function test_evidence_is_private_to_the_owner_and_every_staff_access_is_logged(): void
    {
        [, $organizationId] = $this->organization();
        $requestId = $this->submitCapability($organizationId, 'property_developer', ['commercial_registration', 'developer_license']);
        $documentId = CapabilityRequest::query()->findOrFail($requestId)->document_versions;
        $documentId = (string) array_key_first($documentId);

        $this->actingAsCustomer(User::factory()->create());
        $this->getJson('/api/v1/mobile/organizations/'.$organizationId.'/capabilities')->assertNotFound();
        $this->postJson('/api/v1/mobile/organizations/'.$organizationId.'/capabilities', ['type' => 'investment_company'])->assertNotFound();

        $this->signIn('support');
        $this->get('/api/v1/admin/organizations/capability-documents/'.$documentId, ['Accept' => 'application/json'])->assertForbidden();

        $reviewer = $this->signIn('reviewer');
        $this->get('/api/v1/admin/organizations/capability-documents/'.$documentId)->assertOk();
        $this->assertDatabaseHas('sensitive_access_logs', ['actor_id' => $reviewer->id, 'target_type' => 'organization_capability_document', 'target_id' => $documentId]);
        $this->assertDatabaseHas('audit_logs', ['event_type' => 'organization.capability_document_accessed', 'target_id' => $documentId]);
    }

    public function test_a_document_missing_from_storage_is_not_recorded_as_accessed(): void
    {
        [, $organizationId] = $this->organization();
        $requestId = $this->submitCapability($organizationId, 'property_developer', ['commercial_registration', 'developer_license']);
        $documentId = (string) array_key_first(CapabilityRequest::query()->findOrFail($requestId)->document_versions);
        $document = CapabilityDocument::query()->findOrFail($documentId);
        Storage::disk($document->disk)->delete($document->path);

        $this->signIn('reviewer');
        $this->get('/api/v1/admin/organizations/capability-documents/'.$documentId, ['Accept' => 'application/json'])->assertNotFound();
        $this->assertDatabaseMissing('sensitive_access_logs', ['target_id' => $documentId]);
        $this->assertDatabaseMissing('audit_logs', ['event_type' => 'organization.capability_document_accessed', 'target_id' => $documentId]);
    }

    public function test_document_requirements_are_managed_per_type_by_organizations_manage(): void
    {
        $this->signIn('reviewer');
        $this->getJson('/api/v1/admin/organizations/document-requirements?organization_type=property_developer')->assertOk()->assertJsonCount(3, 'data.items');
        $this->postJson('/api/v1/admin/organizations/document-requirements', ['organization_type' => 'property_developer', 'code' => 'tax_card', 'name_ar' => 'البطاقة الضريبية', 'name_en' => 'Tax card'])->assertForbidden();

        $this->signIn('admin');
        $id = $this->postJson('/api/v1/admin/organizations/document-requirements', ['organization_type' => 'property_developer', 'code' => 'tax_card', 'name_ar' => 'البطاقة الضريبية', 'name_en' => 'Tax card'])
            ->assertCreated()->assertJsonPath('data.requirement.is_required', true)->json('data.requirement.id');
        $this->postJson('/api/v1/admin/organizations/document-requirements', ['organization_type' => 'property_developer', 'code' => 'tax_card', 'name_ar' => 'مكرر', 'name_en' => 'Duplicate'])
            ->assertConflict()->assertJsonPath('error.code', 'DOCUMENT_REQUIREMENT_EXISTS');
        $this->patchJson('/api/v1/admin/organizations/document-requirements/'.$id, ['code' => 'other'])->assertUnprocessable();

        [, $organizationId] = $this->organization();
        $this->postJson('/api/v1/mobile/organizations/'.$organizationId.'/capabilities', ['type' => 'property_developer'])->assertCreated();
        $this->uploadRequired($organizationId, 'property_developer', ['commercial_registration', 'developer_license']);
        $this->postJson('/api/v1/mobile/organizations/'.$organizationId.'/capabilities/property_developer/submit')
            ->assertUnprocessable()->assertJsonPath('error.details.missing', ['tax_card']);

        $this->signIn('admin');
        $this->patchJson('/api/v1/admin/organizations/document-requirements/'.$id, ['is_required' => false])->assertOk()->assertJsonPath('data.requirement.is_required', false);
        $this->assertDatabaseHas('audit_logs', ['event_type' => 'organization.document_requirement_updated', 'target_id' => $id]);
    }

    public function test_whoever_edits_the_requirements_can_read_them_and_nobody_else(): void
    {
        $editor = StaffUser::factory()->create(['mfa_confirmed_at' => now()]);
        $editor->givePermissionTo('organizations.manage');
        $this->actingAsStaff($editor);
        $this->getJson('/api/v1/admin/organizations/document-requirements?organization_type=property_developer')->assertOk()->assertJsonCount(3, 'data.items');

        $this->signIn('sales');
        $this->getJson('/api/v1/admin/organizations/document-requirements')->assertForbidden();
    }

    /** @return array{0: User, 1: string} */
    private function organization(): array
    {
        $owner = User::factory()->create();
        $this->actingAsCustomer($owner);
        $id = (string) $this->postJson('/api/v1/mobile/organizations', [
            'commercial_name' => 'Inside Group', 'commercial_registration_number' => 'CR '.random_int(1000, 99999),
            'address' => 'Damascus', 'region_id' => $this->regionId, 'contact_numbers' => ['+963944123456'],
        ])->assertCreated()->json('data.organization.id');

        return [$owner, $id];
    }

    /** @param list<string> $codes */
    private function uploadRequired(string $organizationId, string $type, array $codes): void
    {
        foreach ($codes as $code) {
            $this->post('/api/v1/mobile/organizations/'.$organizationId.'/capabilities/'.$type.'/documents', [
                'document_type' => $code, 'document' => UploadedFile::fake()->create($code.'.pdf', 40, 'application/pdf'),
            ], ['Accept' => 'application/json'])->assertCreated();
        }
    }

    /** @param list<string> $codes */
    private function submitCapability(string $organizationId, string $type, array $codes): string
    {
        $this->postJson('/api/v1/mobile/organizations/'.$organizationId.'/capabilities', ['type' => $type])->assertCreated();
        $this->uploadRequired($organizationId, $type, $codes);

        return (string) $this->postJson('/api/v1/mobile/organizations/'.$organizationId.'/capabilities/'.$type.'/submit')->assertAccepted()->json('data.request.id');
    }

    private function actingAsCustomer(User $user): void
    {
        $this->withoutToken();
        $this->app['auth']->forgetGuards();
        // The staff bearer token of an earlier step must not ride along.
        $this->withoutToken();
        Sanctum::actingAs($user, ['customer']);
    }

    private function signIn(string $role): StaffUser
    {
        $staff = StaffUser::factory()->create(['mfa_confirmed_at' => now()]);
        $staff->assignRole($role);
        $this->app['auth']->forgetGuards();
        $this->actingAsStaff($staff);

        return $staff;
    }
}
