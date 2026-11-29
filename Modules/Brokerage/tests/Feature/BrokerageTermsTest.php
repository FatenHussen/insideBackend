<?php

namespace Modules\Brokerage\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Modules\AccessControl\Database\Seeders\AccessControlDatabaseSeeder;
use Modules\Identity\Infrastructure\Persistence\Models\StaffUser;
use Modules\Identity\Infrastructure\Persistence\Models\User;
use Tests\TestCase;

/**
 * FR-ADM-11 and UC-17/UC-47: numbered terms versions, the register of who
 * accepted which version and when, and the prohibition on deleting an accepted
 * version or rewriting historic consent.
 */
class BrokerageTermsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(AccessControlDatabaseSeeder::class);
    }

    public function test_versions_are_numbered_and_publishing_retires_the_previous_version(): void
    {
        $this->signInAdmin();

        $first = $this->postJson('/api/v1/admin/brokerage-terms', $this->payload())->assertCreated();
        $this->assertSame(1, $first->json('data.terms_version.version_number'));
        $this->assertSame('draft', $first->json('data.terms_version.status'));
        $firstId = $first->json('data.terms_version.id');

        $this->postJson('/api/v1/admin/brokerage-terms/'.$firstId.'/publish')->assertOk()
            ->assertJsonPath('data.terms_version.status', 'published');

        $secondId = $this->postJson('/api/v1/admin/brokerage-terms', $this->payload(['title_en' => 'Brokerage terms v2']))
            ->assertCreated()->assertJsonPath('data.terms_version.version_number', 2)->json('data.terms_version.id');
        $this->postJson('/api/v1/admin/brokerage-terms/'.$secondId.'/publish')->assertOk();

        $this->assertDatabaseHas('brokerage_terms_versions', ['id' => $firstId, 'status' => 'retired']);
        $this->assertDatabaseHas('brokerage_terms_versions', ['id' => $secondId, 'status' => 'published']);

        // The public endpoint serves the currently published version only.
        $this->getJson('/api/v1/public/brokerage-terms/current')->assertOk()
            ->assertJsonPath('data.terms_version.id', $secondId);
    }

    public function test_published_version_is_immutable_and_republishing_is_rejected(): void
    {
        $this->signInAdmin();
        $id = $this->publishedVersionId();

        $this->patchJson('/api/v1/admin/brokerage-terms/'.$id, ['title_en' => 'Edited after publication'])
            ->assertStatus(409)->assertJsonPath('error.code', 'TERMS_VERSION_IMMUTABLE');
        $this->postJson('/api/v1/admin/brokerage-terms/'.$id.'/publish')
            ->assertStatus(409)->assertJsonPath('error.code', 'TERMS_VERSION_NOT_DRAFT');

        $this->assertDatabaseMissing('brokerage_terms_versions', ['id' => $id, 'title_en' => 'Edited after publication']);
    }

    public function test_draft_is_editable_and_its_body_hash_tracks_the_text(): void
    {
        $this->signInAdmin();
        $created = $this->postJson('/api/v1/admin/brokerage-terms', $this->payload())->assertCreated();
        $id = $created->json('data.terms_version.id');
        $originalHash = $created->json('data.terms_version.body_hash');

        $updated = $this->patchJson('/api/v1/admin/brokerage-terms/'.$id, ['body_en' => 'Revised brokerage obligations for the owner.'])->assertOk();

        $this->assertNotSame($originalHash, $updated->json('data.terms_version.body_hash'));
        $this->assertSame(1, $updated->json('data.terms_version.version_number'));
    }

    public function test_accepted_version_cannot_be_deleted_but_an_untouched_draft_can(): void
    {
        $this->signInAdmin();
        $acceptedId = $this->publishedVersionId();

        Sanctum::actingAs(User::factory()->create(), ['customer']);
        $this->postJson('/api/v1/mobile/brokerage-terms/accept')->assertCreated();

        $this->signInAdmin();
        $this->deleteJson('/api/v1/admin/brokerage-terms/'.$acceptedId)
            ->assertStatus(409)->assertJsonPath('error.code', 'TERMS_VERSION_HAS_CONSENT');
        $this->assertDatabaseHas('brokerage_terms_versions', ['id' => $acceptedId]);

        $draftId = $this->postJson('/api/v1/admin/brokerage-terms', $this->payload(['title_en' => 'Unused draft']))->assertCreated()->json('data.terms_version.id');
        $this->deleteJson('/api/v1/admin/brokerage-terms/'.$draftId)->assertOk();
        $this->assertDatabaseMissing('brokerage_terms_versions', ['id' => $draftId]);
    }

    public function test_new_version_preserves_historic_consent_and_requires_fresh_acceptance(): void
    {
        $this->signInAdmin();
        $firstId = $this->publishedVersionId();

        $owner = User::factory()->create();
        Sanctum::actingAs($owner, ['customer']);
        $this->postJson('/api/v1/mobile/brokerage-terms/accept')->assertCreated();
        $this->getJson('/api/v1/mobile/brokerage-terms/me')->assertOk()
            ->assertJsonPath('data.requires_acceptance', false)
            ->assertJsonPath('data.current_version_number', 1);

        // A newly published version must not alter the stored consent, and the
        // owner is asked to accept again (FR-ADM-11 AC-1).
        $this->signInAdmin();
        $secondId = $this->postJson('/api/v1/admin/brokerage-terms', $this->payload(['title_en' => 'Brokerage terms v2']))->assertCreated()->json('data.terms_version.id');
        $this->postJson('/api/v1/admin/brokerage-terms/'.$secondId.'/publish')->assertOk();

        $this->assertDatabaseHas('brokerage_consents', ['terms_version_id' => $firstId, 'user_id' => $owner->id, 'version_number' => 1]);
        $this->assertDatabaseMissing('brokerage_consents', ['terms_version_id' => $secondId, 'user_id' => $owner->id]);

        Sanctum::actingAs($owner, ['customer']);
        $this->getJson('/api/v1/mobile/brokerage-terms/me')->assertOk()
            ->assertJsonPath('data.requires_acceptance', true)
            ->assertJsonPath('data.current_version_number', 2);
    }

    public function test_repeated_acceptance_reuses_one_consent_record(): void
    {
        $this->signInAdmin();
        $versionId = $this->publishedVersionId();

        $owner = User::factory()->create();
        Sanctum::actingAs($owner, ['customer']);
        $first = $this->postJson('/api/v1/mobile/brokerage-terms/accept')->assertCreated()->json('data.consent.id');
        $second = $this->postJson('/api/v1/mobile/brokerage-terms/accept')->assertCreated()->json('data.consent.id');

        $this->assertSame($first, $second);
        $this->assertDatabaseCount('brokerage_consents', 1);
        $this->assertDatabaseHas('brokerage_consents', ['terms_version_id' => $versionId, 'user_id' => $owner->id]);
    }

    public function test_acceptance_fails_when_no_version_is_published(): void
    {
        Sanctum::actingAs(User::factory()->create(), ['customer']);

        $this->postJson('/api/v1/mobile/brokerage-terms/accept')
            ->assertStatus(409)->assertJsonPath('error.code', 'TERMS_VERSION_NOT_PUBLISHED');
        $this->getJson('/api/v1/public/brokerage-terms/current')->assertNotFound();
    }

    public function test_consent_register_shows_accepting_user_to_staff_only(): void
    {
        $this->signInAdmin();
        $versionId = $this->publishedVersionId();

        $owner = User::factory()->create();
        $this->flushSession();
        Sanctum::actingAs($owner, ['customer']);
        $ownerView = $this->postJson('/api/v1/mobile/brokerage-terms/accept')->assertCreated();
        // The owner's own view omits the operational evidence fields.
        $ownerView->assertJsonMissingPath('data.consent.accepted_ip');
        $ownerView->assertJsonMissingPath('data.consent.user_id');
        $ownerView->assertJsonMissingPath('data.consent.accepted_user_agent');

        $this->signInAdmin();
        $register = $this->getJson('/api/v1/admin/brokerage-terms/'.$versionId.'/consents')->assertOk();
        $this->assertSame($owner->id, $register->json('data.items.data.0.user_id'));
        $this->assertSame(1, $register->json('data.items.data.0.version_number'));
    }

    public function test_non_administrative_staff_and_customers_cannot_manage_terms(): void
    {
        $reviewer = StaffUser::factory()->create(['mfa_confirmed_at' => now()]);
        $reviewer->assignRole('reviewer');
        $this->signIn($reviewer);
        $this->postJson('/api/v1/admin/brokerage-terms', $this->payload())->assertForbidden();
        $this->getJson('/api/v1/admin/brokerage-terms')->assertForbidden();

        // A mobile customer token carries no staff session, so administrative
        // terms management rejects it outright rather than evaluating grants.
        $this->flushSession();
        Sanctum::actingAs(User::factory()->create(), ['customer']);
        $this->postJson('/api/v1/admin/brokerage-terms', $this->payload())->assertUnauthorized();
    }

    public function test_client_cannot_assign_version_number_status_or_publication_metadata(): void
    {
        $this->signInAdmin();

        $this->postJson('/api/v1/admin/brokerage-terms', $this->payload(['version_number' => 99]))->assertUnprocessable();
        $this->postJson('/api/v1/admin/brokerage-terms', $this->payload(['status' => 'published']))->assertUnprocessable();
        $this->postJson('/api/v1/admin/brokerage-terms', $this->payload(['published_at' => now()->toISOString()]))->assertUnprocessable();
        $this->postJson('/api/v1/admin/brokerage-terms', $this->payload(['body_hash' => str_repeat('a', 64)]))->assertUnprocessable();
    }

    private function publishedVersionId(): string
    {
        $id = $this->postJson('/api/v1/admin/brokerage-terms', $this->payload())->assertCreated()->json('data.terms_version.id');
        $this->postJson('/api/v1/admin/brokerage-terms/'.$id.'/publish')->assertOk();

        return (string) $id;
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return $overrides + [
            'title_ar' => 'شروط الوساطة',
            'title_en' => 'Brokerage terms',
            'body_ar' => 'يوافق المالك على شروط الوساطة المعتمدة قبل النشر.',
            'body_en' => 'The owner accepts the approved brokerage terms before publication.',
        ];
    }

    private function signInAdmin(): void
    {
        $staff = StaffUser::factory()->create(['mfa_confirmed_at' => now()]);
        $staff->assignRole('admin');
        $this->signIn($staff);
    }

    private function signIn(StaffUser $staff): void
    {
        $this->actingAs($staff, 'staff')->withSession([
            'staff.mfa_verified' => true,
            'staff.auth_version' => $staff->auth_version,
            'staff.last_activity' => now()->timestamp,
        ]);
    }
}
