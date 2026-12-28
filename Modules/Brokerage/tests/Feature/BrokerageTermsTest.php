<?php

namespace Modules\Brokerage\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Modules\AccessControl\Database\Seeders\AccessControlDatabaseSeeder;
use Modules\Audit\Infrastructure\Persistence\Models\AuditLog;
use Modules\Catalog\Database\Seeders\GeographySeeder;
use Modules\Catalog\Database\Seeders\PropertyReferenceSeeder;
use Modules\Catalog\Infrastructure\Persistence\Models\PropertyPurpose;
use Modules\Catalog\Infrastructure\Persistence\Models\PropertyType;
use Modules\Catalog\Infrastructure\Persistence\Models\Region;
use Modules\Identity\Infrastructure\Persistence\Models\StaffUser;
use Modules\Identity\Infrastructure\Persistence\Models\User;
use Modules\Listings\Infrastructure\Persistence\Models\Listing;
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
        $this->getJson('/api/v1/admin/brokerage-terms?status=retired')->assertOk()
            ->assertJsonPath('data.items.meta.total', 1)->assertJsonPath('data.items.data.0.id', $firstId);
        $this->getJson('/api/v1/admin/brokerage-terms')->assertJsonPath('data.items.meta.total', 2);
        $this->getJson('/api/v1/admin/brokerage-terms?status=archived')->assertUnprocessable();

        // The public endpoint serves the currently published version only.
        $this->getJson('/api/v1/public/brokerage-terms/current')->assertOk()
            ->assertJsonPath('data.terms_version.id', $secondId);
    }

    /**
     * UC-47 step 2: the effective day is written with the text. A draft may
     * leave it empty and publishing fills it with the publication day; every
     * change keeps the titles, the day and the body hash before and after.
     */
    public function test_a_version_carries_its_effective_day_and_audits_each_change(): void
    {
        $this->signInAdmin();
        $this->postJson('/api/v1/admin/brokerage-terms', $this->payload(['effective_on' => now()->subDay()->toDateString()]))
            ->assertUnprocessable()->assertJsonValidationErrors('effective_on', 'error.details');

        $scheduledId = $this->postJson('/api/v1/admin/brokerage-terms', $this->payload(['effective_on' => now()->addDays(10)->toDateString()]))
            ->assertCreated()->assertJsonPath('data.terms_version.effective_on', now()->addDays(10)->toDateString())->json('data.terms_version.id');
        $this->patchJson('/api/v1/admin/brokerage-terms/'.$scheduledId, ['effective_on' => now()->addDays(20)->toDateString(), 'title_en' => 'Brokerage terms 2027'])->assertOk();
        $updated = AuditLog::query()->where('event_type', 'brokerage_terms.updated')->where('target_id', $scheduledId)->firstOrFail();
        $this->assertSame(now()->addDays(10)->toDateString(), $updated->before_values['effective_on']);
        $this->assertSame(['title_en' => 'Brokerage terms 2027', 'effective_on' => now()->addDays(20)->toDateString()],
            array_intersect_key($updated->after_values, ['title_en' => true, 'effective_on' => true]));
        $this->postJson('/api/v1/admin/brokerage-terms/'.$scheduledId.'/publish')->assertOk()
            ->assertJsonPath('data.terms_version.effective_on', now()->addDays(20)->toDateString());

        $immediateId = $this->postJson('/api/v1/admin/brokerage-terms', $this->payload())->assertCreated()
            ->assertJsonPath('data.terms_version.effective_on', null)->json('data.terms_version.id');
        $this->postJson('/api/v1/admin/brokerage-terms/'.$immediateId.'/publish')->assertOk()
            ->assertJsonPath('data.terms_version.effective_on', now()->toDateString());
        $published = AuditLog::query()->where('event_type', 'brokerage_terms.published')->where('target_id', $immediateId)->firstOrFail();
        $this->assertSame($scheduledId, $published->metadata['retired_version_id']);
        $this->assertSame(['status' => 'draft', 'published_at' => null], $published->before_values);
        $this->assertSame('published', $published->after_values['status']);
        $this->getJson('/api/v1/public/brokerage-terms/current')->assertOk()->assertJsonPath('data.terms_version.effective_on', now()->toDateString());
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
        $this->withoutToken();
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

    public function test_consent_register_is_searchable_by_owner_and_by_listing_across_versions(): void
    {
        $this->seed(GeographySeeder::class);
        $this->seed(PropertyReferenceSeeder::class);
        $owner = User::factory()->create(['display_name' => 'Owner One', 'phone' => '+963944123456']);
        $other = User::factory()->create();

        $this->signInAdmin();
        $this->publishedVersionId();
        $this->travel(-2)->days();
        $firstConsent = $this->acceptAs($owner);
        $this->travelBack();
        $this->signInAdmin();
        $this->publishedVersionId();
        $this->acceptAs($owner);
        $this->acceptAs($other);
        $listing = $this->listingCiting($owner, $firstConsent);

        $this->signInAdmin();
        $this->getJson('/api/v1/admin/brokerage-terms/consents?user_id='.$owner->id)->assertOk()
            ->assertJsonPath('data.pagination.total', 2)
            ->assertJsonPath('data.items.0.version_number', 2)
            ->assertJsonPath('data.items.1.version_number', 1)
            ->assertJsonPath('data.items.1.owner.display_name', 'Owner One')
            ->assertJsonPath('data.items.1.owner.phone_masked', '+963*******56')
            ->assertJsonPath('data.items.1.listings.0.reference', $listing->reference);
        $this->getJson('/api/v1/admin/brokerage-terms/consents?listing_reference='.$listing->reference)->assertOk()
            ->assertJsonPath('data.pagination.total', 1)
            ->assertJsonPath('data.items.0.id', $firstConsent)
            ->assertJsonPath('data.items.0.user_id', $owner->id);
        $this->getJson('/api/v1/admin/brokerage-terms/consents?listing_id='.$listing->id)->assertOk()
            ->assertJsonPath('data.items.0.id', $firstConsent);
        $this->getJson('/api/v1/admin/brokerage-terms/consents?per_page=1')->assertOk()
            ->assertJsonPath('data.pagination.total', 3)->assertJsonCount(1, 'data.items');

        $reviewer = StaffUser::factory()->create(['mfa_confirmed_at' => now()]);
        $reviewer->assignRole('reviewer');
        $this->signIn($reviewer);
        $this->getJson('/api/v1/admin/brokerage-terms/consents')->assertForbidden();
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
        $this->withoutToken();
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

    private function acceptAs(User $owner): string
    {
        $this->withoutToken();
        Sanctum::actingAs($owner, ['customer']);

        return (string) $this->postJson('/api/v1/mobile/brokerage-terms/accept')->assertCreated()->json('data.consent.id');
    }

    /** A published listing whose submitted revision cites the given consent. */
    private function listingCiting(User $owner, string $consentId): Listing
    {
        $listing = new Listing;
        $listing->forceFill([
            'reference' => 'LST-CNS-000001', 'owner_user_id' => $owner->id,
            'property_type_id' => PropertyType::query()->where('code', 'apartment')->valueOrFail('id'),
            'purpose_id' => PropertyPurpose::query()->where('code', 'sale')->valueOrFail('id'),
            'region_id' => Region::query()->valueOrFail('id'),
            'title_ar' => 'عقار بموافقة الوساطة', 'price_amount' => '100000.0000', 'price_currency' => 'USD',
            'area_sqm' => 120, 'status' => Listing::STATUS_PUBLISHED, 'published_at' => now(),
        ])->save();
        DB::table('listing_revisions')->insert([
            'id' => (string) Str::uuid(), 'listing_id' => $listing->id, 'revision_number' => 1, 'status' => 'approved',
            'payload' => '{}', 'created_by_user_id' => $owner->id, 'brokerage_consent_id' => $consentId,
            'submitted_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);

        return $listing;
    }

    private function signInAdmin(): void
    {
        $staff = StaffUser::factory()->create(['mfa_confirmed_at' => now()]);
        $staff->assignRole('admin');
        $this->signIn($staff);
    }

    private function signIn(StaffUser $staff): void
    {
        $this->actingAsStaff($staff);
    }
}
