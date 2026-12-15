<?php

namespace Modules\Listings\Tests\Feature;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Catalog\Infrastructure\Persistence\Models\PropertyPurpose;
use Modules\Catalog\Infrastructure\Persistence\Models\PropertyType;
use Modules\Catalog\Infrastructure\Persistence\Models\Region;
use Modules\Identity\Infrastructure\Persistence\Models\User;
use Modules\Listings\Infrastructure\Persistence\Models\Listing;
use Modules\Listings\Infrastructure\Persistence\Models\ListingImage;
use Modules\Listings\Infrastructure\Persistence\Models\ListingRevision;
use Tests\TestCase;

/**
 * "My listings" (FR-LST-01 AC-4, FR-LST-04/05/06/07/08): wizard progress on
 * drafts, the status tabs with their counts and the active quota, the card
 * fields, and confirming availability before being asked.
 */
class MyListingsTest extends TestCase
{
    use ListingTestHelpers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpListingWorld();
    }

    public function test_the_wizard_step_is_kept_on_the_draft_outside_its_content(): void
    {
        $owner = User::factory()->create();
        $this->actingAsCustomer($owner);
        $wizardStart = [
            'publisher_type' => 'owner',
            'property_type_id' => PropertyType::query()->where('code', 'apartment')->value('id'),
            'purpose_id' => PropertyPurpose::query()->where('code', 'sale')->value('id'),
        ];

        $id = $this->postJson('/api/v1/mobile/listings', $wizardStart + ['wizard_step' => 1])->assertCreated()
            ->assertJsonPath('data.listing.working_revision.wizard_step', 1)
            ->assertJsonPath('data.listing.display_status', 'draft')
            ->json('data.listing.id');

        $this->patchJson('/api/v1/mobile/listings/'.$id.'/draft', $this->details(['wizard_step' => 3]))->assertOk()
            ->assertJsonPath('data.listing.working_revision.wizard_step', 3)
            ->assertJsonMissingPath('data.listing.working_revision.payload.wizard_step');
        // A save without a step keeps the last one.
        $this->patchJson('/api/v1/mobile/listings/'.$id.'/draft', ['title_ar' => 'مكتب للإيجار في جرمانا'])->assertOk()
            ->assertJsonPath('data.listing.working_revision.wizard_step', 3);

        $this->patchJson('/api/v1/mobile/listings/'.$id.'/draft', ['wizard_step' => 5])->assertUnprocessable();
        $this->postJson('/api/v1/mobile/listings', $wizardStart + ['wizard_step' => 0])->assertUnprocessable();

        $this->getJson('/api/v1/mobile/listings?status=draft')->assertOk()
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.working_revision.wizard_step', 3)
            ->assertJsonPath('data.summary.counts.draft', 1);

        $revision = ListingRevision::query()->where('listing_id', $id)->firstOrFail();
        $this->assertSame(3, $revision->wizard_step);
        $this->assertArrayNotHasKey('wizard_step', $revision->payload);
    }

    public function test_a_draft_submitted_without_a_title_gets_one_built_from_its_choices(): void
    {
        $owner = User::factory()->create();
        $type = (string) PropertyType::query()->where('code', 'apartment')->value('name_ar');
        $this->actingAsCustomer($owner);

        $id = $this->untitledDraft('sale');
        $this->getJson('/api/v1/mobile/listings/'.$id)->assertOk()
            ->assertJsonPath('data.listing.working_revision.suggested_title', $type.' للبيع في المزة')
            ->assertJsonMissingPath('data.listing.working_revision.payload.title_ar');
        $this->postJson('/api/v1/mobile/listings/'.$id.'/submit', ['accepted_terms_version_id' => $this->terms->id])->assertOk()
            ->assertJsonPath('data.listing.working_revision.payload.title_ar', $type.' للبيع في المزة')
            ->assertJsonPath('data.listing.working_revision.suggested_title', null);
        $this->approve($id);
        $this->assertDatabaseHas('listings', ['id' => $id, 'title_ar' => $type.' للبيع في المزة']);

        // A neighborhood names the place before its region; rent reads "للإيجار".
        $region = Region::query()->where('code', 'damascus-mazzeh')->firstOrFail();
        $neighborhoodId = (string) Str::uuid();
        DB::table('catalog_neighborhoods')->insert([
            'id' => $neighborhoodId, 'region_id' => $region->id, 'code' => 'mazzeh-western-villas', 'name_ar' => 'فيلات غربية',
            'name_en' => 'Western Villas', 'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->actingAsCustomer($owner);
        $rented = $this->untitledDraft('rent', ['neighborhood_id' => $neighborhoodId]);
        $this->postJson('/api/v1/mobile/listings/'.$rented.'/submit', ['accepted_terms_version_id' => $this->terms->id])->assertOk()
            ->assertJsonPath('data.listing.working_revision.payload.title_ar', $type.' للإيجار في فيلات غربية');

        // A title the publisher wrote is always kept.
        $titled = $this->submitListing($owner, details: ['title_ar' => 'عنوان كتبه المالك بنفسه']);
        $this->assertSame('عنوان كتبه المالك بنفسه', ListingRevision::query()->where('listing_id', $titled)->firstOrFail()->payload['title_ar'] ?? null);
    }

    public function test_status_tabs_and_counts_follow_the_listing_dimensions(): void
    {
        $owner = User::factory()->create();
        $draft = $this->listingRow($owner);
        $this->listingRow($owner, ['status' => Listing::STATUS_PENDING_REVIEW]);
        $published = $this->listingRow($owner, ['status' => Listing::STATUS_PUBLISHED]);
        $hidden = $this->listingRow($owner, ['status' => Listing::STATUS_PUBLISHED, 'hidden_at' => now(), 'hidden_reason' => Listing::HIDDEN_MODERATION]);
        $this->listingRow($owner, ['status' => Listing::STATUS_REJECTED]);
        $this->listingRow($owner, ['status' => Listing::STATUS_CHANGES_REQUESTED]);
        $archived = $this->listingRow($owner, ['status' => Listing::STATUS_PUBLISHED, 'archived_at' => now(), 'archive_reason' => Listing::ARCHIVE_SOLD]);
        // Another customer's listing never shows up or counts.
        $this->listingRow(User::factory()->create(), ['status' => Listing::STATUS_PUBLISHED]);

        $this->actingAsCustomer($owner);
        $eligibility = $this->getJson('/api/v1/mobile/listings/eligibility?publisher_type=owner')->assertOk()->json('data.eligibility');
        $counts = ['draft' => 1, 'pending_review' => 1, 'published' => 1, 'rejected' => 2, 'hidden' => 1, 'archived' => 1];

        $this->getJson('/api/v1/mobile/listings?status=published')->assertOk()
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.id', $published->id)
            ->assertJsonPath('data.items.0.display_status', 'published')
            ->assertJsonPath('data.summary.counts', $counts)
            // FR-LST-08: the owner quota counts pending and published listings, hidden ones included.
            ->assertJsonPath('data.summary.active', ['used' => 3, 'limit' => 3])
            ->assertJsonPath('data.summary.active', ['used' => $eligibility['active'], 'limit' => $eligibility['limit']]);

        $this->getJson('/api/v1/mobile/listings?status=hidden')->assertOk()
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.id', $hidden->id)
            ->assertJsonPath('data.items.0.display_status', 'hidden');
        $this->getJson('/api/v1/mobile/listings?status=archived')->assertOk()
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.id', $archived->id)
            ->assertJsonPath('data.items.0.display_status', 'archived');
        $this->getJson('/api/v1/mobile/listings?status=draft')->assertOk()
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.id', $draft->id);
        $rejected = $this->getJson('/api/v1/mobile/listings?status=rejected')->assertOk()->assertJsonCount(2, 'data.items')->json('data.items');
        $this->assertSame(['rejected', 'rejected'], array_column($rejected, 'display_status'));
        $this->getJson('/api/v1/mobile/listings?status=pending_review')->assertOk()->assertJsonCount(1, 'data.items');

        // The existing sections are unchanged, and a tab cannot be combined with one.
        $this->getJson('/api/v1/mobile/listings?section=drafts')->assertOk()->assertJsonCount(3, 'data.items')
            ->assertJsonPath('data.summary.counts', $counts);
        $this->getJson('/api/v1/mobile/listings')->assertOk()->assertJsonCount(7, 'data.items');
        $this->getJson('/api/v1/mobile/listings?status=draft&section=drafts')->assertUnprocessable();
        $this->getJson('/api/v1/mobile/listings?status=sold')->assertUnprocessable();
    }

    public function test_office_tabs_count_the_office_listings_against_its_package(): void
    {
        [$owner, $organization] = $this->officeWithPackage(listingLimit: 5);
        $office = ['publisher_type' => Listing::PUBLISHER_OFFICE, 'organization_id' => $organization->id];
        $this->listingRow($owner, $office + ['status' => Listing::STATUS_PUBLISHED]);
        $this->listingRow($owner, $office + ['status' => Listing::STATUS_PUBLISHED, 'hidden_at' => now(), 'hidden_reason' => Listing::HIDDEN_AVAILABILITY]);
        // A lapsed package hides drafts too; such a draft is listed under both tabs.
        $hiddenDraft = $this->listingRow($owner, $office + ['status' => Listing::STATUS_DRAFT, 'hidden_at' => now(), 'hidden_reason' => Listing::HIDDEN_SUBSCRIPTION]);
        // The same person's earlier owner listing.
        $this->listingRow($owner, ['status' => Listing::STATUS_PUBLISHED]);

        $this->actingAsCustomer($owner);
        $this->getJson('/api/v1/mobile/listings/eligibility?publisher_type=office')->assertOk()
            ->assertJsonPath('data.eligibility.active', 1)
            ->assertJsonPath('data.eligibility.limit', 5);

        $this->getJson('/api/v1/mobile/listings?publisher_type=office')->assertOk()
            ->assertJsonCount(3, 'data.items')
            ->assertJsonPath('data.summary.counts', ['draft' => 1, 'pending_review' => 0, 'published' => 1, 'rejected' => 0, 'hidden' => 2, 'archived' => 0])
            // FR-LST-03 AC-4: hidden office listings do not use the package limit.
            ->assertJsonPath('data.summary.active', ['used' => 1, 'limit' => 5]);
        $this->getJson('/api/v1/mobile/listings?publisher_type=office&status=hidden')->assertOk()->assertJsonCount(2, 'data.items');
        $this->getJson('/api/v1/mobile/listings?publisher_type=office&status=draft')->assertOk()
            ->assertJsonPath('data.items.0.id', $hiddenDraft->id)
            ->assertJsonPath('data.items.0.display_status', 'draft');

        $this->getJson('/api/v1/mobile/listings?publisher_type=owner')->assertOk()
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.summary.counts.published', 1)
            ->assertJsonPath('data.summary.active', ['used' => 1, 'limit' => 3]);
        // Without a publisher type the list still covers every listing of the caller.
        $this->getJson('/api/v1/mobile/listings')->assertOk()
            ->assertJsonCount(4, 'data.items')
            ->assertJsonPath('data.summary.active.limit', 3);
    }

    public function test_cards_show_the_review_reason_label_the_cover_and_a_pending_edit(): void
    {
        $owner = User::factory()->create();
        $id = $this->submitListing($owner);

        $this->actingAsCustomer($owner);
        $pending = $this->getJson('/api/v1/mobile/listings/'.$id)->assertOk()
            ->assertJsonPath('data.listing.display_status', 'pending_review')
            ->assertJsonPath('data.listing.has_pending_revision', false)
            ->json('data.listing');
        $this->assertSame($pending['working_revision']['images'][0]['url'], $pending['cover_image_url']);

        $this->decide($id, 'reject', 'images_not_matching', 'صورتان لعقار آخر');
        $this->actingAsCustomer($owner);
        $rejected = $this->getJson('/api/v1/mobile/listings/'.$id)->assertOk()
            ->assertJsonPath('data.listing.display_status', 'rejected')
            ->assertJsonPath('data.listing.working_revision', null)
            ->assertJsonPath('data.listing.last_review.reason_code', 'images_not_matching')
            ->assertJsonPath('data.listing.last_review.reason_label', ['ar' => 'الصور غير مطابقة أو غير واضحة', 'en' => 'Images do not match or are unclear'])
            ->assertJsonPath('data.listing.last_review.note', 'صورتان لعقار آخر')
            ->json('data.listing');
        // The rejected first submission keeps its cover on the card.
        $firstImage = ListingImage::query()->where('listing_id', $id)->orderBy('display_order')->orderBy('id')->firstOrFail();
        $this->assertSame(route('api.v1.mobile.listings.images.show', ['listing' => $id, 'image' => $firstImage->id]), $rejected['cover_image_url']);

        // A reason code no longer in the list has no label.
        Listing::query()->whereKey($id)->update(['last_decision_reason_code' => 'retired_reason']);
        $this->getJson('/api/v1/mobile/listings/'.$id)->assertOk()->assertJsonPath('data.listing.last_review.reason_label', null);

        $this->patchJson('/api/v1/mobile/listings/'.$id.'/draft', ['price_amount' => '110000'])->assertOk();
        $this->postJson('/api/v1/mobile/listings/'.$id.'/submit', ['accepted_terms_version_id' => $this->terms->id])->assertOk();
        $this->approve($id);

        // FR-LST-05: an edit under review while the approved version stays published.
        $this->actingAsCustomer($owner);
        $this->getJson('/api/v1/mobile/listings/'.$id)->assertOk()->assertJsonPath('data.listing.has_pending_revision', false);
        $this->patchJson('/api/v1/mobile/listings/'.$id.'/draft', ['price_amount' => '100000'])->assertOk();
        $this->postJson('/api/v1/mobile/listings/'.$id.'/submit', ['accepted_terms_version_id' => $this->terms->id])->assertOk()
            ->assertJsonPath('data.listing.display_status', 'published')
            ->assertJsonPath('data.listing.has_pending_revision', true);
        $card = $this->getJson('/api/v1/mobile/listings?status=published')->assertOk()
            ->assertJsonPath('data.items.0.id', $id)
            ->assertJsonPath('data.summary.counts.pending_review', 0)
            ->json('data.items.0.published');

        // The card reads the approved content, not the edit under review.
        $region = Region::query()->where('code', 'damascus-mazzeh')->firstOrFail();
        $this->assertSame(['amount' => '110000.0000', 'currency' => 'USD', 'period' => null], $card['price']);
        $this->assertSame('apartment', $card['property_type']['code']);
        $this->assertSame('sale', $card['purpose']['code']);
        $this->assertSame(['id' => $region->id, 'name_ar' => $region->name_ar, 'name_en' => $region->name_en], $card['region']);
        $this->assertNull($card['neighborhood']);
        $this->assertSame(3, $card['rooms']);
        $this->assertNotNull($card['area_sqm']);
        $this->assertNotNull($card['published_at']);
    }

    public function test_an_open_availability_question_shows_the_days_left_to_answer(): void
    {
        $owner = User::factory()->create();
        $id = $this->submitListing($owner);
        $this->approve($id);
        $this->travel(31)->days();
        Artisan::call('listings:run-lifecycle');

        $this->actingAsCustomer($owner);
        $this->getJson('/api/v1/mobile/listings/'.$id)->assertOk()->assertJsonPath('data.listing.availability_question.days_left', 7);
        $this->travel(3)->days();
        $this->travel(1)->hours();
        $this->getJson('/api/v1/mobile/listings/'.$id)->assertOk()->assertJsonPath('data.listing.availability_question.days_left', 4);
        $this->travel(5)->days();
        $this->getJson('/api/v1/mobile/listings/'.$id)->assertOk()->assertJsonPath('data.listing.availability_question.days_left', 0);
    }

    public function test_availability_can_be_confirmed_before_the_question_and_lifts_only_that_hide_reason(): void
    {
        [$owner] = $this->officeWithPackage();
        $id = $this->submitListing($owner, Listing::PUBLISHER_OFFICE);
        $this->approve($id);
        Listing::query()->whereKey($id)->update(['hidden_at' => now(), 'hidden_reason' => Listing::HIDDEN_AVAILABILITY]);

        $this->actingAsCustomer($owner);
        $this->travel(10)->days();
        $this->postJson('/api/v1/mobile/listings/'.$id.'/availability', ['response' => 'available'])->assertOk()
            ->assertJsonPath('data.listing.hidden', null)
            ->assertJsonPath('data.listing.display_status', 'published')
            ->assertJsonPath('data.listing.is_public', true);
        $listing = Listing::query()->findOrFail($id);
        $this->assertSame(CarbonImmutable::now()->toDateTimeString(), $listing->availability_confirmed_at?->toDateTimeString());
        $this->assertSame(CarbonImmutable::now()->addDays(30)->toDateTimeString(), $listing->availability_due_at?->toDateTimeString());
        $this->assertDatabaseCount('listing_availability_checks', 0);

        // Another hide reason keeps the listing hidden.
        Listing::query()->whereKey($id)->update(['hidden_at' => now(), 'hidden_reason' => 'availability,moderation']);
        $this->postJson('/api/v1/mobile/listings/'.$id.'/availability', ['response' => 'available'])->assertOk()
            ->assertJsonPath('data.listing.hidden.reasons', ['moderation'])
            ->assertJsonPath('data.listing.display_status', 'hidden')
            ->assertJsonPath('data.listing.is_public', false);

        // Only a published listing can be confirmed.
        $pending = $this->listingRow($owner, ['status' => Listing::STATUS_PENDING_REVIEW]);
        $this->postJson('/api/v1/mobile/listings/'.$pending->id.'/availability', ['response' => 'available'])
            ->assertConflict()->assertJsonPath('error.code', 'INVALID_LISTING_TRANSITION');
    }

    /**
     * Wizard steps 1–3 as the signed-in owner, without ever sending a title.
     *
     * @param  array<string, mixed>  $details
     */
    private function untitledDraft(string $purposeCode, array $details = []): string
    {
        $id = (string) $this->postJson('/api/v1/mobile/listings', [
            'publisher_type' => 'owner',
            'property_type_id' => PropertyType::query()->where('code', 'apartment')->value('id'),
            'purpose_id' => PropertyPurpose::query()->where('code', $purposeCode)->value('id'),
        ])->assertCreated()->json('data.listing.id');

        $this->patchJson('/api/v1/mobile/listings/'.$id.'/draft', array_diff_key($this->details($details), ['title_ar' => true]))->assertOk();
        for ($i = 0; $i < 3; $i++) {
            $this->post('/api/v1/mobile/listings/'.$id.'/images', ['image' => UploadedFile::fake()->image('untitled'.$i.'.jpg', 800 + $i, 600)], ['Accept' => 'application/json'])->assertCreated();
        }

        return $id;
    }

    /** @param array<string, mixed> $attributes */
    private function listingRow(User $owner, array $attributes = []): Listing
    {
        $listing = new Listing;
        $listing->forceFill($attributes + [
            'reference' => 'LST-'.strtoupper(Str::random(10)),
            'owner_user_id' => $owner->id,
            'publisher_type' => Listing::PUBLISHER_OWNER,
            'status' => Listing::STATUS_DRAFT,
            'title_ar' => 'عقار تجريبي',
        ])->save();

        return $listing;
    }
}
