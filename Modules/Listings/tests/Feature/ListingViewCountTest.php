<?php

namespace Modules\Listings\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Identity\Infrastructure\Persistence\Models\User;
use Modules\Listings\Infrastructure\Persistence\Models\Listing;
use Tests\TestCase;

/**
 * «منشور · 240 مشاهدة» (Figma 1:10171) and the office total «1,240 مشاهدة»
 * (1:13317): one view per viewer per day, never the publisher's own.
 */
class ListingViewCountTest extends TestCase
{
    use ListingTestHelpers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpListingWorld();
    }

    public function test_each_viewer_counts_once_a_day_and_the_publisher_never_counts(): void
    {
        $owner = User::factory()->create();
        $id = $this->submitListing($owner);
        $this->approve($id);
        $updatedAt = Listing::query()->findOrFail($id)->updated_at;

        $this->viewAsGuest($id, 'Browser A');
        $this->viewAsGuest($id, 'Browser A');
        $this->viewAsGuest($id, 'Browser B');
        $visitor = User::factory()->create();
        $this->actingAsCustomer($visitor);
        $this->getJson('/api/v1/public/listings/'.$id)->assertOk();
        $this->getJson('/api/v1/public/listings/reference/'.Listing::query()->findOrFail($id)->reference)->assertOk();
        $this->actingAsCustomer($owner);
        $this->getJson('/api/v1/public/listings/'.$id)->assertOk();

        $this->assertSame(3, Listing::query()->findOrFail($id)->views_count);
        $this->assertEquals($updatedAt, Listing::query()->findOrFail($id)->updated_at);
        $this->assertDatabaseMissing('listing_view_days', ['viewer_hash' => '127.0.0.1']);

        $this->getJson('/api/v1/mobile/listings/'.$id)->assertOk()->assertJsonPath('data.listing.views_count', 3);
        $this->getJson('/api/v1/mobile/listings')->assertOk()
            ->assertJsonPath('data.items.0.views_count', 3)
            ->assertJsonPath('data.summary.views_total', 3);

        // A new day counts the same viewer again; old day rows are pruned.
        $this->travel(1)->days();
        $this->viewAsGuest($id, 'Browser A');
        $this->assertSame(4, Listing::query()->findOrFail($id)->views_count);
        $this->travel(3)->days();
        $this->artisan('listings:run-lifecycle')->assertSuccessful();
        $this->assertSame(0, DB::table('listing_view_days')->count());
        $this->assertSame(4, Listing::query()->findOrFail($id)->views_count);
    }

    public function test_a_listing_that_is_not_public_is_not_counted(): void
    {
        $owner = User::factory()->create();
        $id = $this->submitListing($owner);

        $this->viewAsGuest($id, 'Browser A', 404);

        $this->assertSame(0, Listing::query()->findOrFail($id)->views_count);
        $this->assertSame(0, DB::table('listing_view_days')->count());
    }

    private function viewAsGuest(string $listingId, string $userAgent, int $status = 200): void
    {
        $this->app['auth']->forgetGuards();
        $this->withoutToken();
        $this->withHeaders(['User-Agent' => $userAgent])->getJson('/api/v1/public/listings/'.$listingId)->assertStatus($status);
    }
}
