<?php

namespace Modules\Organizations\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Modules\AccessControl\Database\Seeders\AccessControlDatabaseSeeder;
use Modules\Audit\Infrastructure\Persistence\Models\AuditLog;
use Modules\Identity\Infrastructure\Persistence\Models\StaffUser;
use Modules\Identity\Infrastructure\Persistence\Models\User;
use Modules\Organizations\Infrastructure\Persistence\Models\Organization;
use Modules\Organizations\Infrastructure\Persistence\Models\VerificationRequest;
use Tests\TestCase;

/**
 * Staff office list/page/verification detail, and office account suspension
 * under organizations.manage.
 */
class StaffOrganizationAdministrationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Storage::fake('public');
        $this->seed(AccessControlDatabaseSeeder::class);
    }

    public function test_office_list_is_filtered_and_never_exposes_the_registration_number(): void
    {
        $this->office('Alpha Realty', 'verified');
        $this->office('Beta Homes', 'pending');
        $this->signInAs('support');

        $response = $this->getJson('/api/v1/admin/organizations?verification_status=verified')->assertOk()
            ->assertJsonPath('data.pagination.total', 1)
            ->assertJsonPath('data.items.0.commercial_name', 'Alpha Realty');
        $this->getJson('/api/v1/admin/organizations?search=Beta')->assertOk()->assertJsonPath('data.pagination.total', 1);

        $this->assertStringNotContainsString('CR-', (string) $response->getContent());
        $response->assertJsonMissingPath('data.items.0.commercial_registration_number')
            ->assertJsonMissingPath('data.items.0.commercial_registration_hash');
    }

    public function test_office_page_shows_evidence_metadata_and_verification_history_without_file_paths(): void
    {
        [$owner, $organizationId] = $this->submittedOffice();
        $this->signInAs('reviewer');
        $verificationId = $this->getJson('/api/v1/admin/organizations/verifications')->assertOk()->json('data.items.0.id');
        $decidedAt = $this->postJson('/api/v1/admin/organizations/verifications/'.$verificationId.'/decision', ['decision' => 'rejected', 'reason' => 'Unreadable scan'])
            ->assertOk()->json('data.verification.decision.decided_at');
        $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}\.\d{6}Z$/', $decidedAt);
        $this->getJson('/api/v1/admin/organizations/verifications/'.$verificationId)->assertOk()
            ->assertJsonPath('data.verification.decision.decided_at', $decidedAt);
        $decided = AuditLog::query()->where('event_type', 'organization.verification_decided')->where('target_id', $verificationId)->firstOrFail();
        $this->assertSame(['status' => 'pending', 'organization_verification_status' => 'pending'], $decided->before_values);
        $this->assertSame(['status' => 'rejected', 'organization_verification_status' => 'rejected'], $decided->after_values);
        $this->assertSame('Unreadable scan', $decided->metadata['reason']);

        $response = $this->getJson('/api/v1/admin/organizations/'.$organizationId)->assertOk()
            ->assertJsonPath('data.organization.id', $organizationId)
            ->assertJsonPath('data.documents.0.document_type', 'activity_proof')
            ->assertJsonPath('data.documents.0.is_current', true)
            ->assertJsonPath('data.verifications.0.status', 'rejected')
            ->assertJsonPath('data.verifications.0.decision.reason', 'Unreadable scan');

        $response->assertJsonMissingPath('data.documents.0.path')->assertJsonMissingPath('data.documents.0.disk');
        $this->assertSame($owner->id, $response->json('data.organization.owner_user_id'));
    }

    public function test_verification_detail_lists_exactly_the_submitted_document_versions(): void
    {
        [, $organizationId] = $this->submittedOffice();
        $this->signInAs('reviewer');

        $queue = $this->getJson('/api/v1/admin/organizations/verifications')->assertOk()
            ->assertJsonPath('data.items.0.organization.id', $organizationId);
        $verificationId = $queue->json('data.items.0.id');

        $this->getJson('/api/v1/admin/organizations/verifications/'.$verificationId)->assertOk()
            ->assertJsonPath('data.verification.status', 'pending')
            ->assertJsonPath('data.verification.decision', null)
            ->assertJsonPath('data.organization.id', $organizationId)
            ->assertJsonCount(2, 'data.documents');
    }

    public function test_staff_see_the_logo_of_an_office_awaiting_verification_that_the_public_cannot(): void
    {
        [, $organizationId] = $this->submittedOffice();
        $logo = UploadedFile::fake()->image('logo.png')->store('organization-logos/'.$organizationId, 'public');
        Organization::query()->whereKey($organizationId)->update(['logo_path' => $logo]);
        $logoPath = '/api/v1/admin/organizations/'.$organizationId.'/logo';
        $this->signInAs('reviewer');

        $verificationId = $this->getJson('/api/v1/admin/organizations/verifications')->assertOk()->json('data.items.0.id');
        $this->getJson('/api/v1/admin/organizations/verifications/'.$verificationId)->assertOk()
            ->assertJsonPath('data.organization.logo_url', route('api.v1.admin.organizations.logo', $organizationId))
            ->assertJsonPath('data.organization.cover_url', null);
        $this->get($logoPath)->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->getJson('/api/v1/admin/organizations/'.$organizationId.'/cover')->assertNotFound();

        $reviewOnly = StaffUser::factory()->create(['mfa_confirmed_at' => now()]);
        $reviewOnly->givePermissionTo('organizations.review');
        $this->withoutToken()->actingAsStaff($reviewOnly);
        $this->get($logoPath)->assertOk();
        $this->signInAs('sales');
        $this->get($logoPath)->assertOk();
        $this->signInAs('follow_up');
        $this->getJson($logoPath)->assertForbidden();

        $this->withoutToken();
        $this->getJson('/api/v1/public/organizations/'.$organizationId.'/logo')->assertNotFound();
    }

    public function test_sales_reads_offices_but_cannot_open_the_verification_queue_or_suspend(): void
    {
        $organization = $this->office('Alpha Realty', 'verified');
        $this->signInAs('sales');

        $this->getJson('/api/v1/admin/organizations')->assertOk();
        $this->getJson('/api/v1/admin/organizations/verifications')->assertForbidden();
        $this->postJson('/api/v1/admin/organizations/'.$organization->id.'/suspend', ['reason' => 'No authority'])->assertForbidden();
    }

    public function test_suspension_hides_the_office_publicly_and_blocks_its_edits_until_reactivated(): void
    {
        $organization = $this->office('Alpha Realty', 'verified');
        $this->getJson('/api/v1/public/organizations/'.$organization->id)->assertOk();
        $this->signInAs('admin');

        $this->postJson('/api/v1/admin/organizations/'.$organization->id.'/suspend', ['reason' => 'Misleading listings', 'public_reason' => 'إعلانات مخالفة لشروط النشر'])
            ->assertOk()->assertJsonPath('data.organization.account_status', 'suspended')
            ->assertJsonPath('data.organization.suspension_public_reason', 'إعلانات مخالفة لشروط النشر');
        $this->postJson('/api/v1/admin/organizations/'.$organization->id.'/suspend', ['reason' => 'Again'])->assertConflict()
            ->assertJsonPath('error.code', 'ORGANIZATION_NOT_ACTIVE');
        $this->assertDatabaseHas('audit_logs', ['event_type' => 'organization.suspended', 'target_id' => $organization->id]);

        // The owner sees only the public reason, never the internal one.
        Sanctum::actingAs(User::query()->findOrFail($organization->owner_user_id), ['customer']);
        $this->getJson('/api/v1/mobile/organizations/me')->assertOk()
            ->assertJsonPath('data.organization.account_status', 'suspended')
            ->assertJsonPath('data.organization.suspension.reason', 'إعلانات مخالفة لشروط النشر')
            ->assertJsonMissing(['reason' => 'Misleading listings']);

        $this->withoutToken();
        $this->getJson('/api/v1/public/organizations/'.$organization->id)->assertNotFound();
        $this->office('Draft Office', 'draft', $suspendedDraft = User::factory()->create());
        $draft = Organization::query()->where('owner_user_id', $suspendedDraft->id)->firstOrFail();
        $draft->forceFill(['account_status' => 'suspended'])->save();
        Sanctum::actingAs($suspendedDraft, ['customer']);
        $this->patchJson('/api/v1/mobile/organizations/'.$draft->id, ['description' => 'Changed'])->assertForbidden()
            ->assertJsonPath('error.code', 'ORGANIZATION_SUSPENDED');

        $this->signInAs('admin');
        $this->postJson('/api/v1/admin/organizations/'.$organization->id.'/reactivate', ['reason' => 'Issue resolved'])
            ->assertOk()->assertJsonPath('data.organization.account_status', 'active')
            ->assertJsonPath('data.organization.suspension_public_reason', null);
        $this->postJson('/api/v1/admin/organizations/'.$organization->id.'/reactivate', ['reason' => 'Again'])->assertConflict()
            ->assertJsonPath('error.code', 'ORGANIZATION_NOT_SUSPENDED');
        $this->withoutToken();
        $this->getJson('/api/v1/public/organizations/'.$organization->id)->assertOk();
    }

    public function test_suspension_requires_a_reason(): void
    {
        $organization = $this->office('Alpha Realty', 'verified');
        $this->signInAs('admin');

        $this->postJson('/api/v1/admin/organizations/'.$organization->id.'/suspend', [])
            ->assertUnprocessable()->assertJsonValidationErrors(['reason'], 'error.details');
    }

    /** FR-ADM-01 AC-3/AC-4 for the office queue. */
    public function test_opening_a_verification_request_locks_it_for_other_reviewers_and_measures_review_time(): void
    {
        [$owner, $organizationId] = $this->submittedOffice();
        $first = $this->signInAs('reviewer');
        $verificationId = $this->getJson('/api/v1/admin/organizations/verifications')->assertOk()
            ->assertJsonPath('data.items.0.claimed_by', null)
            ->assertJsonPath('data.items.0.read_only', false)
            ->json('data.items.0.id');
        $url = '/api/v1/admin/organizations/verifications/'.$verificationId;
        $this->postJson($url.'/claim')->assertOk()
            ->assertJsonPath('data.verification.claimed_by', $first->id)
            ->assertJsonPath('data.verification.read_only', false);

        $second = $this->signInAs('reviewer');
        $this->getJson($url)->assertOk()
            ->assertJsonPath('data.verification.claimed_by', $first->id)
            ->assertJsonPath('data.verification.read_only', true);
        $this->postJson($url.'/claim')->assertConflict()->assertJsonPath('error.code', 'REVIEW_TASK_LOCKED');
        $this->postJson($url.'/decision', ['decision' => 'approved'])->assertConflict()->assertJsonPath('error.code', 'REVIEW_TASK_LOCKED');
        // Releasing another reviewer's claim changes nothing.
        $this->postJson($url.'/release')->assertOk()->assertJsonPath('data.verification.claimed_by', $first->id);

        // An expired claim keeps nobody out.
        VerificationRequest::query()->whereKey($verificationId)->update([
            'locked_at' => now()->subMinutes(VerificationRequest::CLAIM_MINUTES + 1),
            'submitted_at' => now()->subHour(),
        ]);
        $this->postJson($url.'/claim')->assertOk()->assertJsonPath('data.verification.claimed_by', $second->id);
        $decided = $this->postJson($url.'/decision', ['decision' => 'approved'])->assertOk()
            ->assertJsonPath('data.verification.claimed_by', null)
            ->assertJsonPath('data.verification.read_only', true);
        $this->assertEqualsWithDelta(3600, $decided->json('data.verification.review_seconds'), 60);
        $this->postJson($url.'/claim')->assertConflict()->assertJsonPath('error.code', 'VERIFICATION_ALREADY_DECIDED');
        $this->assertDatabaseHas('organization_verification_requests', ['id' => $verificationId, 'locked_by' => $second->id]);

        // The office never sees who is reviewing it.
        Sanctum::actingAs($owner, ['customer']);
        $this->getJson('/api/v1/mobile/organizations/'.$organizationId.'/verification')->assertOk()
            ->assertJsonPath('data.verification.status', 'approved')
            ->assertJsonMissingPath('data.verification.claimed_by')
            ->assertJsonMissingPath('data.verification.review_seconds');
    }

    public function test_a_reviewer_may_still_decide_a_request_nobody_has_open_and_release_their_own_claim(): void
    {
        $this->submittedOffice();
        $reviewer = $this->signInAs('reviewer');
        $verificationId = $this->getJson('/api/v1/admin/organizations/verifications')->assertOk()->json('data.items.0.id');
        $url = '/api/v1/admin/organizations/verifications/'.$verificationId;

        $this->postJson($url.'/claim')->assertOk()->assertJsonPath('data.verification.claimed_by', $reviewer->id);
        $this->postJson($url.'/release')->assertOk()->assertJsonPath('data.verification.claimed_by', null);
        $this->assertDatabaseHas('organization_verification_requests', ['id' => $verificationId, 'locked_by' => null, 'locked_at' => null]);

        $this->signInAs('reviewer');
        $this->postJson($url.'/decision', ['decision' => 'rejected', 'reason' => 'Unreadable scan'])->assertOk();

        $this->signInAs('sales');
        $this->postJson($url.'/claim')->assertForbidden();
    }

    private function office(string $name, string $verificationStatus, ?User $owner = null): Organization
    {
        $owner ??= User::factory()->create();
        $registration = 'CR-'.bin2hex(random_bytes(4));
        $organization = new Organization;
        $organization->forceFill([
            'owner_user_id' => $owner->id, 'slug' => 'office-'.bin2hex(random_bytes(4)),
            'commercial_name' => $name, 'commercial_registration_number' => $registration,
            'commercial_registration_hash' => hash('sha256', $registration), 'address' => 'Damascus',
            'contact_numbers' => ['+963944123456'], 'verification_status' => $verificationStatus,
            'account_status' => 'active', 'verified_at' => $verificationStatus === 'verified' ? now() : null,
        ])->save();

        return $organization;
    }

    /** @return array{0: User, 1: string} */
    private function submittedOffice(): array
    {
        $owner = User::factory()->create();
        $organization = $this->office('Submitted Office', 'draft', $owner);
        Sanctum::actingAs($owner, ['customer']);
        $this->post('/api/v1/mobile/organizations/'.$organization->id.'/documents', [
            'document_type' => 'activity_proof',
            'document' => UploadedFile::fake()->create('registration.pdf', 100, 'application/pdf'),
        ], ['Accept' => 'application/json'])->assertCreated();
        $this->post('/api/v1/mobile/organizations/'.$organization->id.'/documents', [
            'document_type' => 'owner_identity',
            'document' => UploadedFile::fake()->create('id.pdf', 60, 'application/pdf'),
        ], ['Accept' => 'application/json'])->assertCreated();
        $this->postJson('/api/v1/mobile/organizations/'.$organization->id.'/submit-verification')->assertAccepted();

        return [$owner, $organization->id];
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
