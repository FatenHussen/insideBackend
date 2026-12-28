<?php

namespace Modules\Listings\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Modules\Catalog\Infrastructure\Persistence\Models\PropertyPurpose;
use Modules\Catalog\Infrastructure\Persistence\Models\PropertyType;
use Modules\Catalog\Infrastructure\Persistence\Models\Region;
use Modules\Identity\Infrastructure\Persistence\Models\User;
use Modules\Listings\Infrastructure\Persistence\Models\Listing;
use Modules\Listings\Infrastructure\Persistence\Models\ListingImage;
use Modules\Listings\Infrastructure\Persistence\Models\ListingRevision;
use Tests\TestCase;

/**
 * Re-editing a listing (Figma 1:11871, 1:12340, 1:12772): an unsent edit can
 * be dropped, archive drops an edit in progress, edits start from the approved
 * content, a refused first submission shows what was refused, and a generated
 * title follows the publisher's new choices.
 */
class ListingEditLifecycleTest extends TestCase
{
    use ListingTestHelpers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpListingWorld();
    }

    public function test_an_unsent_edit_is_discarded_and_the_approved_version_and_its_images_stay(): void
    {
        $owner = User::factory()->create();
        $id = $this->submitListing($owner);
        $this->approve($id);
        $approvedId = (string) Listing::query()->findOrFail($id)->approved_revision_id;

        $this->actingAsCustomer($owner);
        $this->patchJson('/api/v1/mobile/listings/'.$id.'/draft', ['price_amount' => '99000'])->assertOk();
        $draft = ListingRevision::query()->where('listing_id', $id)->where('status', ListingRevision::STATUS_DRAFT)->firstOrFail();
        $this->assertSame(3, ListingImage::query()->where('revision_id', $draft->id)->count());

        $this->deleteJson('/api/v1/mobile/listings/'.$id.'/draft')->assertOk()
            ->assertJsonPath('data.listing.working_revision', null)
            ->assertJsonPath('data.listing.status', Listing::STATUS_PUBLISHED);

        $this->assertDatabaseMissing('listing_revisions', ['id' => $draft->id]);
        $this->assertSame(0, ListingImage::query()->where('revision_id', $draft->id)->count());
        // The copies shared the approved files, which must survive the discard.
        foreach (ListingImage::query()->where('revision_id', $approvedId)->get() as $image) {
            Storage::disk($image->disk)->assertExists($image->path);
        }
        $this->getJson('/api/v1/public/listings/'.$id)->assertOk()->assertJsonPath('data.listing.price.amount', '120000.0000');
        $this->assertDatabaseHas('audit_logs', ['event_type' => 'listing.draft_discarded', 'target_id' => $id]);

        // Nothing left to discard.
        $this->deleteJson('/api/v1/mobile/listings/'.$id.'/draft')->assertNotFound();
    }

    public function test_the_only_revision_of_a_new_listing_cannot_be_discarded(): void
    {
        $owner = User::factory()->create();
        $this->actingAsCustomer($owner);
        $id = (string) $this->postJson('/api/v1/mobile/listings', [
            'publisher_type' => Listing::PUBLISHER_OWNER,
            'property_type_id' => PropertyType::query()->where('code', 'apartment')->firstOrFail()->id,
            'purpose_id' => PropertyPurpose::query()->where('code', 'sale')->firstOrFail()->id,
        ])->assertCreated()->json('data.listing.id');

        $this->deleteJson('/api/v1/mobile/listings/'.$id.'/draft')->assertStatus(409)
            ->assertJsonPath('error.code', 'INVALID_LISTING_TRANSITION');
        $this->assertSame(1, ListingRevision::query()->where('listing_id', $id)->count());

        $stranger = User::factory()->create();
        $this->actingAsCustomer($stranger);
        $this->deleteJson('/api/v1/mobile/listings/'.$id.'/draft')->assertNotFound();
    }

    public function test_archiving_drops_an_edit_under_review_and_shows_the_approved_version(): void
    {
        $owner = User::factory()->create();
        $id = $this->submitListing($owner);
        $this->approve($id);

        $this->actingAsCustomer($owner);
        $this->patchJson('/api/v1/mobile/listings/'.$id.'/draft', ['price_amount' => '99000'])->assertOk();
        $this->postJson('/api/v1/mobile/listings/'.$id.'/submit', ['accepted_terms_version_id' => $this->terms->id])->assertOk();
        $this->getJson('/api/v1/mobile/listings/'.$id)->assertOk()->assertJsonPath('data.listing.has_pending_revision', true);

        $this->postJson('/api/v1/mobile/listings/'.$id.'/archive', ['reason' => 'sold'])->assertOk()
            ->assertJsonPath('data.listing.has_pending_revision', false)
            ->assertJsonPath('data.listing.working_revision', null)
            ->assertJsonPath('data.listing.archived.reason', 'sold');

        $this->assertNull(Listing::query()->findOrFail($id)->pending_revision_id);
        $this->assertDatabaseHas('listing_revisions', ['listing_id' => $id, 'revision_number' => 2, 'status' => ListingRevision::STATUS_SUPERSEDED]);
        $this->assertDatabaseMissing('moderation_review_tasks', ['listing_id' => $id, 'status' => 'open']);
        $this->assertDatabaseHas('moderation_review_tasks', ['listing_id' => $id, 'queue' => 'edited', 'status' => 'cancelled']);
    }

    public function test_an_edit_after_a_refused_edit_starts_from_the_approved_content(): void
    {
        $owner = User::factory()->create();
        $id = $this->submitListing($owner);
        $this->approve($id);

        $this->actingAsCustomer($owner);
        $this->patchJson('/api/v1/mobile/listings/'.$id.'/draft', ['price_amount' => '99000'])->assertOk();
        $this->postJson('/api/v1/mobile/listings/'.$id.'/submit', ['accepted_terms_version_id' => $this->terms->id])->assertOk();
        $this->decide($id, 'reject', 'incorrect_price');

        $this->actingAsCustomer($owner);
        $this->getJson('/api/v1/mobile/listings/'.$id)->assertOk()
            ->assertJsonPath('data.listing.status', Listing::STATUS_PUBLISHED)
            ->assertJsonPath('data.listing.rejected_revision', null);

        $this->patchJson('/api/v1/mobile/listings/'.$id.'/draft', ['description' => 'وصف جديد للشقة بعد التعديل'])->assertOk()
            ->assertJsonPath('data.listing.working_revision.payload.price_amount', '120000')
            ->assertJsonPath('data.listing.working_revision.payload.description', 'وصف جديد للشقة بعد التعديل');
    }

    public function test_a_refused_first_submission_shows_the_refused_content_until_it_is_corrected(): void
    {
        $owner = User::factory()->create();
        $id = $this->submitListing($owner);
        $this->decide($id, 'reject', 'incorrect_price', 'السعر غير واقعي');

        $this->actingAsCustomer($owner);
        $response = $this->getJson('/api/v1/mobile/listings/'.$id)->assertOk()
            ->assertJsonPath('data.listing.status', Listing::STATUS_REJECTED)
            ->assertJsonPath('data.listing.working_revision', null)
            ->assertJsonPath('data.listing.rejected_revision.revision_number', 1)
            ->assertJsonPath('data.listing.rejected_revision.status', ListingRevision::STATUS_REJECTED)
            ->assertJsonPath('data.listing.rejected_revision.payload.title_ar', 'شقة واسعة في المزة')
            ->assertJsonPath('data.listing.rejected_revision.payload.price_amount', '120000');
        $this->assertCount(3, $response->json('data.listing.rejected_revision.images'));

        $this->patchJson('/api/v1/mobile/listings/'.$id.'/draft', ['price_amount' => '80000'])->assertOk()
            ->assertJsonPath('data.listing.rejected_revision', null)
            ->assertJsonPath('data.listing.working_revision.payload.price_amount', '80000');
    }

    public function test_a_generated_title_follows_a_new_place_while_a_typed_title_stays(): void
    {
        $malki = Region::query()->where('code', 'damascus-malki')->firstOrFail();

        $generated = User::factory()->create();
        $first = $this->submitListing($generated);
        $this->actingAsCustomer($generated);
        $this->useGeneratedTitle($first);
        $this->approve($first);
        $this->getJson('/api/v1/public/listings/'.$first)->assertOk()->assertJsonPath('data.listing.title', 'شقة للبيع في المزة');

        $this->actingAsCustomer($generated);
        $this->patchJson('/api/v1/mobile/listings/'.$first.'/draft', ['region_id' => $malki->id])->assertOk();
        $this->postJson('/api/v1/mobile/listings/'.$first.'/submit', ['accepted_terms_version_id' => $this->terms->id])->assertOk();
        $this->assertSame('شقة للبيع في المالكي', $this->pendingPayload($first)['title_ar']);

        $typed = User::factory()->create();
        $second = $this->submitListing($typed);
        $this->approve($second);
        $this->actingAsCustomer($typed);
        $this->patchJson('/api/v1/mobile/listings/'.$second.'/draft', ['region_id' => $malki->id])->assertOk();
        $this->postJson('/api/v1/mobile/listings/'.$second.'/submit', ['accepted_terms_version_id' => $this->terms->id])->assertOk();
        $this->assertSame('شقة واسعة في المزة', $this->pendingPayload($second)['title_ar']);
    }

    /** Gives the first revision the title a wizard that skipped the title field gets at submit. */
    private function useGeneratedTitle(string $listingId): void
    {
        $revision = ListingRevision::query()->where('listing_id', $listingId)->where('revision_number', 1)->firstOrFail();
        $payload = $revision->payload;
        $payload['title_ar'] = 'شقة للبيع في المزة';
        $revision->forceFill(['payload' => $payload])->save();
    }

    /**
     * @return array<string, mixed>
     */
    private function pendingPayload(string $listingId): array
    {
        $listing = Listing::query()->findOrFail($listingId);

        return (array) ListingRevision::query()->findOrFail($listing->pending_revision_id)->payload;
    }
}
