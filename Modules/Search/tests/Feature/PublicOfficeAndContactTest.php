<?php

namespace Modules\Search\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Analytics\Infrastructure\Persistence\Models\AnalyticsEvent;
use Modules\Identity\Infrastructure\Persistence\Models\User;
use Modules\Listings\Infrastructure\Persistence\Models\Listing;
use Modules\Listings\Tests\Feature\ListingTestHelpers;
use Modules\Organizations\Infrastructure\Persistence\Models\Organization;
use Tests\TestCase;

/**
 * FR-SRCH-05 office contact, FR-SRCH-07 favorite states, FR-SRCH-08 share
 * links, FR-SRCH-10 office page and FR-LST-02/03 publisher presentation.
 */
class PublicOfficeAndContactTest extends TestCase
{
    use ListingTestHelpers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpListingWorld();
    }

    public function test_office_page_lists_only_visible_listings_of_an_active_office(): void
    {
        [$owner, $organization] = $this->officeWithPackage();
        $visible = $this->submitListing($owner, Listing::PUBLISHER_OFFICE);
        $this->approve($visible);
        $hidden = $this->submitListing($owner, Listing::PUBLISHER_OFFICE, ['title_ar' => 'عقار مخفي']);
        $this->approve($hidden);
        Listing::query()->whereKey($hidden)->update(['hidden_at' => now(), 'hidden_reason' => 'availability']);

        $this->app['auth']->forgetGuards();
        $response = $this->getJson('/api/v1/public/offices/'.$organization->slug)->assertOk();
        $this->assertSame([$visible], array_column($response->json('data.listings'), 'id'));
        $this->assertStringEndsWith('/offices/'.$organization->slug, $response->json('data.office.share_url'));
        // «على Inside منذ 2026»: the join date, which a verification decision never rewrites.
        $this->assertSame($organization->refresh()->created_at?->toISOString(), $response->json('data.office.member_since'));

        Organization::query()->whereKey($organization->id)->update(['account_status' => 'suspended']);
        $this->getJson('/api/v1/public/offices/'.$organization->slug)->assertNotFound();
    }

    public function test_office_listing_shows_the_office_and_its_contact_click_is_counted(): void
    {
        [$owner, $organization] = $this->officeWithPackage();
        $id = $this->submitListing($owner, Listing::PUBLISHER_OFFICE);
        $this->approve($id);
        $this->app['auth']->forgetGuards();

        $this->getJson('/api/v1/public/listings/'.$id)->assertOk()
            ->assertJsonPath('data.listing.publisher.type', 'office')
            ->assertJsonPath('data.listing.publisher.slug', $organization->slug)
            ->assertJsonPath('data.listing.publisher.contact.phone', '+963944000111');

        $reference = Listing::query()->findOrFail($id)->reference;
        $message = $this->postJson('/api/v1/public/listings/'.$id.'/contact', ['channel' => 'whatsapp'])->assertOk()->json('data.contact.whatsapp_message');
        $this->assertStringContainsString($reference, (string) $message);
        $this->postJson('/api/v1/public/listings/'.$id.'/contact', ['channel' => 'call'])->assertOk();
        $this->assertSame(2, AnalyticsEvent::query()->where('event_type', 'listing.contact_clicked')->count());
    }

    public function test_owner_listing_is_presented_as_inside_and_has_no_direct_contact(): void
    {
        $id = $this->submitListing(User::factory()->create());
        $this->approve($id);
        $this->app['auth']->forgetGuards();

        $this->getJson('/api/v1/public/listings/'.$id)->assertOk()
            ->assertJsonPath('data.listing.publisher.type', 'inside')
            ->assertJsonPath('data.listing.publisher.contact.requires_sign_in', true);
        $this->postJson('/api/v1/public/listings/'.$id.'/contact', ['channel' => 'call'])->assertNotFound();
    }

    public function test_favorites_keep_hidden_and_archived_listings_with_their_state_only(): void
    {
        $owner = User::factory()->create();
        $id = $this->submitListing($owner);
        $this->approve($id);

        $seeker = User::factory()->create();
        $this->actingAsCustomer($seeker);
        $this->putJson('/api/v1/mobile/favorites/'.$id)->assertCreated();
        $this->getJson('/api/v1/mobile/favorites')->assertOk()->assertJsonPath('data.items.0.availability', 'available');

        $this->actingAsCustomer($owner);
        $this->postJson('/api/v1/mobile/listings/'.$id.'/archive', ['reason' => 'sold'])->assertOk();

        $this->actingAsCustomer($seeker);
        $item = $this->getJson('/api/v1/mobile/favorites')->assertOk()->json('data.items.0');
        $this->assertSame('archived', $item['availability']);
        $this->assertArrayNotHasKey('price', $item);
        $this->assertArrayNotHasKey('images', $item);
    }

    /** A page of office listings resolves offices and badges in a bounded number of queries. */
    public function test_search_page_does_not_query_per_listing_for_its_office(): void
    {
        [$owner] = $this->officeWithPackage(listingLimit: 10);
        $ids = [];
        for ($i = 0; $i < 5; $i++) {
            $ids[] = $this->submitListing($owner, Listing::PUBLISHER_OFFICE, ['title_ar' => 'عقار رقم '.$i]);
        }
        Listing::query()->whereIn('id', $ids)->update(['status' => Listing::STATUS_PUBLISHED, 'published_at' => now()]);
        $this->app['auth']->forgetGuards();

        $count = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->getJson('/api/v1/public/listings')->assertOk();
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };
        $withFive = $count();

        $more = [];
        for ($i = 5; $i < 9; $i++) {
            $more[] = $this->submitListing($owner, Listing::PUBLISHER_OFFICE, ['title_ar' => 'عقار رقم '.$i]);
        }
        Listing::query()->whereIn('id', $more)->update(['status' => Listing::STATUS_PUBLISHED, 'published_at' => now()]);
        $this->app['auth']->forgetGuards();

        // Four more listings of the same office must not add queries.
        $this->assertSame($withFive, $count());
    }

    public function test_public_listing_carries_a_share_link(): void
    {
        $id = $this->submitListing(User::factory()->create());
        $this->approve($id);
        $this->app['auth']->forgetGuards();

        $reference = Listing::query()->findOrFail($id)->reference;
        $this->assertStringEndsWith('/p/'.$reference, (string) $this->getJson('/api/v1/public/listings/'.$id)->json('data.listing.share_url'));
    }
}
