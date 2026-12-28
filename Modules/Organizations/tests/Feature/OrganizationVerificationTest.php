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
use Tests\TestCase;

class OrganizationVerificationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Storage::fake('public');
        $this->seed(AccessControlDatabaseSeeder::class);
    }

    public function test_customer_registers_office_without_duplicate_identity_or_registration(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user, ['customer']);
        $response = $this->postJson('/api/v1/mobile/organizations', $this->profile())->assertCreated();
        $organizationId = $response->json('data.organization.id');

        $this->assertDatabaseHas('organizations', ['id' => $organizationId, 'owner_user_id' => $user->id, 'verification_status' => 'draft']);
        $this->assertDatabaseHas('organization_capabilities', ['organization_id' => $organizationId, 'type' => 'real_estate_office', 'status' => 'inactive']);
        $this->assertDatabaseCount('identity_users', 1);

        Sanctum::actingAs(User::factory()->create(), ['customer']);
        $this->postJson('/api/v1/mobile/organizations', $this->profile(['commercial_registration_number' => ' CR 123 ']))->assertUnprocessable();
    }

    public function test_document_is_private_owned_and_every_staff_access_is_logged(): void
    {
        [$owner, $organizationId] = $this->office();
        Sanctum::actingAs($owner, ['customer']);
        $documentId = $this->postJson('/api/v1/mobile/organizations/'.$organizationId.'/documents', ['document_type' => 'commercial_registration', 'document' => UploadedFile::fake()->create('license.pdf', 120, 'application/pdf')])->assertCreated()->json('data.document.id');
        $this->postJson('/api/v1/mobile/organizations/'.$organizationId.'/documents', ['document_type' => 'owner_identity', 'document' => UploadedFile::fake()->create('id.pdf', 60, 'application/pdf')])->assertCreated();

        Sanctum::actingAs(User::factory()->create(), ['customer']);
        $this->postJson('/api/v1/mobile/organizations/'.$organizationId.'/documents', ['document_type' => 'commercial_registration', 'document' => UploadedFile::fake()->create('stolen.pdf', 10, 'application/pdf')])->assertNotFound();

        $this->signInReviewer();
        $this->get('/api/v1/admin/organizations/documents/'.$documentId)->assertOk();
        $this->assertDatabaseHas('sensitive_access_logs', ['target_type' => 'organization_document', 'target_id' => $documentId]);
    }

    public function test_verification_rejects_then_allows_resubmission_and_only_one_decision(): void
    {
        [$owner, $organizationId] = $this->office();
        Sanctum::actingAs($owner, ['customer']);
        $this->postJson('/api/v1/mobile/organizations/'.$organizationId.'/documents', ['document_type' => 'commercial_registration', 'document' => UploadedFile::fake()->create('license.pdf', 120, 'application/pdf')])->assertCreated();
        $this->postJson('/api/v1/mobile/organizations/'.$organizationId.'/documents', ['document_type' => 'owner_identity', 'document' => UploadedFile::fake()->create('id.pdf', 60, 'application/pdf')])->assertCreated();
        $verificationId = $this->postJson('/api/v1/mobile/organizations/'.$organizationId.'/submit-verification')->assertAccepted()->json('data.verification.id');

        $this->signInReviewer();
        $this->postJson('/api/v1/admin/organizations/verifications/'.$verificationId.'/decision', ['decision' => 'rejected', 'reason' => 'Document is not readable'])->assertOk();
        $this->postJson('/api/v1/admin/organizations/verifications/'.$verificationId.'/decision', ['decision' => 'approved'])->assertConflict()
            ->assertJsonPath('error.code', 'VERIFICATION_ALREADY_DECIDED');
        $this->assertDatabaseHas('organizations', ['id' => $organizationId, 'verification_status' => 'rejected']);

        Sanctum::actingAs($owner, ['customer']);
        $this->patchJson('/api/v1/mobile/organizations/'.$organizationId, ['description' => 'Updated after review'])->assertOk();
        $this->postJson('/api/v1/mobile/organizations/'.$organizationId.'/submit-verification')->assertAccepted()->assertJsonPath('data.verification.submission_version', 2);
    }

    /**
     * State conflicts carry stable codes: one office per customer, a frozen
     * profile while verification is pending, and a decision refused once the
     * profile it was based on has changed.
     */
    public function test_office_state_conflicts_carry_business_codes(): void
    {
        [$owner, $organizationId] = $this->office();
        $this->postJson('/api/v1/mobile/organizations', $this->profile(['commercial_registration_number' => 'CR 999']))->assertConflict()
            ->assertJsonPath('error.code', 'ORGANIZATION_ALREADY_REGISTERED');

        $this->postJson('/api/v1/mobile/organizations/'.$organizationId.'/documents', ['document_type' => 'commercial_registration', 'document' => UploadedFile::fake()->create('license.pdf', 120, 'application/pdf')])->assertCreated();
        $this->postJson('/api/v1/mobile/organizations/'.$organizationId.'/documents', ['document_type' => 'owner_identity', 'document' => UploadedFile::fake()->create('id.pdf', 60, 'application/pdf')])->assertCreated();
        $verificationId = $this->postJson('/api/v1/mobile/organizations/'.$organizationId.'/submit-verification')->assertAccepted()->json('data.verification.id');

        $this->patchJson('/api/v1/mobile/organizations/'.$organizationId, ['description' => 'Changed while pending'])->assertConflict()
            ->assertJsonPath('error.code', 'ORGANIZATION_NOT_EDITABLE')
            ->assertJsonPath('error.details.verification_status', 'pending');
        $this->post('/api/v1/mobile/organizations/'.$organizationId.'/documents', ['document_type' => 'commercial_registration', 'document' => UploadedFile::fake()->create('again.pdf', 10, 'application/pdf')], ['Accept' => 'application/json'])
            ->assertConflict()->assertJsonPath('error.code', 'ORGANIZATION_NOT_EDITABLE');
        $this->postJson('/api/v1/mobile/organizations/'.$organizationId.'/submit-verification')->assertConflict()
            ->assertJsonPath('error.code', 'ORGANIZATION_NOT_EDITABLE');

        // The profile moved on after submission, so the request no longer describes it.
        DB::table('organizations')->where('id', $organizationId)->increment('profile_version');
        $this->signInReviewer();
        $this->postJson('/api/v1/admin/organizations/verifications/'.$verificationId.'/decision', ['decision' => 'approved'])->assertConflict()
            ->assertJsonPath('error.code', 'VERIFICATION_PROFILE_CHANGED');
        $this->assertDatabaseHas('organizations', ['id' => $organizationId, 'verification_status' => 'pending']);
    }

    public function test_owner_sees_the_decision_reason_and_is_notified_without_reviewer_details(): void
    {
        [$owner, $organizationId] = $this->office();
        Sanctum::actingAs($owner, ['customer']);
        $this->postJson('/api/v1/mobile/organizations/'.$organizationId.'/documents', ['document_type' => 'commercial_registration', 'document' => UploadedFile::fake()->create('license.pdf', 120, 'application/pdf')])->assertCreated();
        $this->postJson('/api/v1/mobile/organizations/'.$organizationId.'/documents', ['document_type' => 'owner_identity', 'document' => UploadedFile::fake()->create('id.pdf', 60, 'application/pdf')])->assertCreated();
        $verificationId = $this->postJson('/api/v1/mobile/organizations/'.$organizationId.'/submit-verification')->assertAccepted()
            ->assertJsonPath('data.verification.status', 'pending')
            ->assertJsonPath('data.verification.decision_reason', null)
            ->assertJsonMissingPath('data.verification.locked_by')
            ->json('data.verification.id');

        $this->signInReviewer();
        $this->postJson('/api/v1/admin/organizations/verifications/'.$verificationId.'/decision', ['decision' => 'changes_requested', 'reason' => 'Upload a clearer licence scan'])->assertOk();

        Sanctum::actingAs($owner, ['customer']);
        $this->getJson('/api/v1/mobile/organizations/'.$organizationId.'/verification')->assertOk()
            ->assertJsonPath('data.verification.status', 'changes_requested')
            ->assertJsonPath('data.verification.decision_reason', 'Upload a clearer licence scan')
            ->assertJsonMissingPath('data.verification.locked_by')
            ->assertJsonMissingPath('data.verification.locked_at');
        $this->getJson('/api/v1/mobile/notifications')->assertOk()
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.type', 'organization.verification_changes_requested')
            ->assertJsonPath('data.items.0.category', 'operational')
            ->assertJsonPath('data.items.0.data.screen', 'my_office')
            ->assertJsonPath('data.items.0.data.target_id', $organizationId)
            ->assertJsonPath('data.items.0.body.en', 'Verification of "Inside Office" needs changes: Upload a clearer licence scan');
    }

    public function test_verification_status_is_null_before_the_first_submission(): void
    {
        [$owner, $organizationId] = $this->office();
        Sanctum::actingAs($owner, ['customer']);

        $this->getJson('/api/v1/mobile/organizations/'.$organizationId.'/verification')->assertOk()
            ->assertJsonPath('data.verification', null);
    }

    public function test_verified_public_profile_never_exposes_sensitive_registration_or_documents(): void
    {
        [$owner, $organizationId] = $this->office();
        Sanctum::actingAs($owner, ['customer']);
        $this->postJson('/api/v1/mobile/organizations/'.$organizationId.'/documents', ['document_type' => 'commercial_registration', 'document' => UploadedFile::fake()->create('license.pdf', 120, 'application/pdf')]);
        $this->postJson('/api/v1/mobile/organizations/'.$organizationId.'/documents', ['document_type' => 'owner_identity', 'document' => UploadedFile::fake()->create('id.pdf', 60, 'application/pdf')])->assertCreated();
        $verificationId = $this->postJson('/api/v1/mobile/organizations/'.$organizationId.'/submit-verification')->json('data.verification.id');
        $this->signInReviewer();
        $this->postJson('/api/v1/admin/organizations/verifications/'.$verificationId.'/decision', ['decision' => 'approved'])->assertOk();

        $this->getJson('/api/v1/public/organizations/'.$organizationId)->assertOk()->assertJsonMissingPath('data.organization.commercial_registration_number')->assertJsonMissingPath('data.organization.documents')->assertJsonPath('data.organization.verified_badge_eligible', false);
    }

    /** @return array{User, string} */
    private function office(): array
    {
        $owner = User::factory()->create();
        Sanctum::actingAs($owner, ['customer']);
        $id = $this->postJson('/api/v1/mobile/organizations', $this->profile())->assertCreated()->json('data.organization.id');

        return [$owner, $id];
    }

    /** @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    private function profile(array $overrides = []): array
    {
        return $overrides + ['commercial_name' => 'Inside Office', 'commercial_registration_number' => 'CR 123', 'address' => 'Damascus', 'contact_numbers' => ['+963944123456'], 'description' => 'Verified real estate services'];
    }

    private function signInReviewer(): void
    {
        $staff = StaffUser::factory()->create(['mfa_confirmed_at' => now()]);
        $staff->assignRole('reviewer');
        $this->actingAsStaff($staff);

    }
}
