<?php

namespace Modules\PropertyRequests\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Listings\Domain\Events\ListingPublished;
use Modules\Listings\Domain\Events\ListingRestored;
use Modules\Listings\Domain\Events\ListingWithdrawn;
use Modules\Listings\Infrastructure\Persistence\Models\Listing;
use Modules\PropertyRequests\Infrastructure\Persistence\Models\PropertyRequestMatch;
use Tests\TestCase;

/**
 * FR-REQ-04 / UC-53: matching criteria, the budget margin, currency
 * isolation (GAP-011), score ordering and the listing lifecycle events.
 */
class RequestMatchingTest extends TestCase
{
    use PropertyRequestTestHelpers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRequestFixtures();
    }

    public function test_acceptance_computes_matches_on_purpose_type_location_budget_rooms_and_currency(): void
    {
        $owner = $this->seeker();
        $owner->forceFill(['phone' => '+963944777888', 'display_name' => 'Private Owner'])->save();

        $exact = $this->listing(['owner_user_id' => $owner->id, 'price_amount' => '100000.0000']);
        $withinMargin = $this->listing(['price_amount' => '130000.0000']);
        $this->listing(['price_amount' => '140000.0000']);
        $this->listing(['price_amount' => '100000.0000', 'price_currency' => 'SYP']);
        $this->listing(['purpose_id' => $this->purposeId('rent')]);
        $this->listing(['property_type_id' => $this->typeId('villa')]);
        $this->listing(['region_id' => $this->regionId('aleppo-city')]);
        $this->listing(['rooms' => 2]);
        $this->listing(['hidden_at' => now()]);
        $this->listing(['status' => Listing::STATUS_PENDING_REVIEW]);

        $seeker = $this->seeker();
        $id = $this->submitRequest($seeker);

        // Nothing is matched before acceptance.
        $this->getJson('/api/v1/mobile/requests/'.$id.'/matches')->assertOk()->assertJsonCount(0, 'data.items');
        $this->acceptAsAdmin($id);

        $admin = $this->getJson('/api/v1/admin/requests/'.$id.'/matches')->assertOk();
        $this->assertSame([$exact->id, $withinMargin->id], array_column(array_column($admin->json('data.items'), 'listing'), 'id'));
        $this->assertGreaterThan($admin->json('data.items.1.score'), $admin->json('data.items.0.score'));

        $this->actingAsSeeker($seeker);
        $response = $this->getJson('/api/v1/mobile/requests/'.$id.'/matches')->assertOk()
            ->assertJsonCount(2, 'data.items')
            ->assertJsonPath('data.items.0.is_new', true);
        $content = (string) $response->getContent();
        $this->assertStringNotContainsString($owner->phone, $content);
        $this->assertStringNotContainsString('Private Owner', $content);
        $this->assertStringNotContainsString($owner->id, $content);

        // Opening the list clears the "new" mark.
        $this->getJson('/api/v1/mobile/requests/'.$id.'/matches')->assertOk()->assertJsonPath('data.items.0.is_new', false);
    }

    public function test_a_governorate_request_covers_its_regions_with_a_lower_score_than_an_exact_region(): void
    {
        $inMazzeh = $this->listing(['region_id' => $this->regionId('damascus-mazzeh')]);
        $inGovernorate = $this->listing(['region_id' => $this->regionId('damascus')]);
        $this->listing(['region_id' => $this->regionId('aleppo')]);

        $id = $this->submitRequest($this->seeker(), ['region_id' => $this->regionId('damascus')]);
        $this->acceptAsAdmin($id);

        $items = $this->getJson('/api/v1/admin/requests/'.$id.'/matches')->assertOk()->json('data.items');
        $this->assertSame([$inGovernorate->id, $inMazzeh->id], array_column(array_column($items, 'listing'), 'id'));
    }

    public function test_the_budget_margin_setting_controls_the_tolerance_after_a_refresh(): void
    {
        $this->listing(['price_amount' => '100000.0000']);
        $withinMargin = $this->listing(['price_amount' => '125000.0000']);

        $id = $this->submitRequest($this->seeker());
        $this->acceptAsAdmin($id);
        $this->getJson('/api/v1/admin/requests/'.$id.'/matches')->assertOk()->assertJsonCount(2, 'data.items');

        $this->putJson('/api/v1/admin/requests/settings', ['match_budget_margin_percent' => 0])->assertOk();
        $this->artisan('property-requests:refresh-matches')->assertSuccessful();

        $this->getJson('/api/v1/admin/requests/'.$id.'/matches')->assertOk()->assertJsonCount(1, 'data.items');
        $this->assertDatabaseHas('property_request_matches', ['listing_id' => $withinMargin->id, 'removed_reason' => 'no_longer_matching']);
    }

    public function test_listing_events_add_remove_and_restore_matches_for_accepted_requests_only(): void
    {
        $accepted = $this->submitRequest($this->seeker());
        $pending = $this->submitRequest($this->seeker());
        $this->acceptAsAdmin($accepted);

        $listing = $this->listing(['status' => Listing::STATUS_DRAFT]);
        $listing->forceFill(['status' => Listing::STATUS_PUBLISHED])->save();
        event(new ListingPublished($listing->id, (string) $listing->id, true));

        $this->assertDatabaseHas('property_request_matches', ['request_id' => $accepted, 'listing_id' => $listing->id, 'removed_at' => null]);
        $this->assertDatabaseMissing('property_request_matches', ['request_id' => $pending]);

        // Replaying the event creates no duplicate.
        event(new ListingPublished($listing->id, (string) $listing->id, true));
        $this->assertSame(1, PropertyRequestMatch::query()->where('listing_id', $listing->id)->count());

        $listing->forceFill(['archived_at' => now(), 'archive_reason' => Listing::ARCHIVE_SOLD])->save();
        event(new ListingWithdrawn($listing->id, 'archived:sold'));
        $this->getJson('/api/v1/admin/requests/'.$accepted.'/matches')->assertOk()->assertJsonCount(0, 'data.items');
        $this->assertNotNull(PropertyRequestMatch::query()->where('listing_id', $listing->id)->value('removed_at'));

        $listing->forceFill(['archived_at' => null, 'archive_reason' => null])->save();
        event(new ListingRestored($listing->id));
        $this->getJson('/api/v1/admin/requests/'.$accepted.'/matches')->assertOk()->assertJsonCount(1, 'data.items');
        $this->assertSame(1, PropertyRequestMatch::query()->where('listing_id', $listing->id)->count());
    }

    public function test_a_republished_listing_that_no_longer_fits_leaves_the_match_list(): void
    {
        $id = $this->submitRequest($this->seeker());
        $this->acceptAsAdmin($id);
        $listing = $this->listing();
        event(new ListingPublished($listing->id, (string) $listing->id, true));
        $this->getJson('/api/v1/admin/requests/'.$id.'/matches')->assertOk()->assertJsonCount(1, 'data.items');

        // An approved edit changes the price into another currency.
        $listing->forceFill(['price_currency' => 'SYP'])->save();
        event(new ListingPublished($listing->id, (string) $listing->id, false));
        $this->getJson('/api/v1/admin/requests/'.$id.'/matches')->assertOk()->assertJsonCount(0, 'data.items');
    }

    public function test_a_request_returned_to_review_or_closed_loses_its_matches(): void
    {
        $this->listing();
        $seeker = $this->seeker();
        $id = $this->submitRequest($seeker);
        $this->acceptAsAdmin($id);
        $this->assertSame(1, PropertyRequestMatch::query()->where('request_id', $id)->whereNull('removed_at')->count());

        $this->actingAsSeeker($seeker);
        $this->patchJson('/api/v1/mobile/requests/'.$id, ['property_type_id' => $this->typeId('villa')])->assertOk();
        $this->assertSame(0, PropertyRequestMatch::query()->where('request_id', $id)->whereNull('removed_at')->count());
        $this->getJson('/api/v1/mobile/requests/'.$id.'/matches')->assertOk()->assertJsonCount(0, 'data.items');
    }
}
