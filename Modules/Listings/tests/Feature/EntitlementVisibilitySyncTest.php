<?php

namespace Modules\Listings\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Modules\Identity\Infrastructure\Persistence\Models\StaffUser;
use Modules\Listings\Infrastructure\Persistence\Models\Listing;
use Modules\Subscriptions\Application\Services\SubscriptionLifecycle;
use Modules\Subscriptions\Infrastructure\Persistence\Models\Subscription;
use Modules\Subscriptions\Infrastructure\Persistence\Models\SubscriptionPackage;
use Modules\Subscriptions\Infrastructure\Persistence\Models\SubscriptionPackageVersion;
use Tests\TestCase;

/**
 * FR-OFC-05: an office's listings follow its package as soon as the package
 * changes, not at the next scheduled lifecycle run.
 */
class EntitlementVisibilitySyncTest extends TestCase
{
    use ListingTestHelpers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpListingWorld();
    }

    public function test_a_new_package_brings_the_listings_back_at_once(): void
    {
        [$owner, $organization] = $this->officeWithPackage(listingLimit: 1);
        $ids = [$this->submitListing($owner, Listing::PUBLISHER_OFFICE)];
        $this->approve($ids[0]);
        $versionId = (string) Subscription::query()->where('organization_id', $organization->id)->value('package_version_id');

        // The package runs out: the expiry itself hides the listing.
        Subscription::query()->where('organization_id', $organization->id)->update(['ends_at' => now()->subMinute()]);
        app(SubscriptionLifecycle::class)->expireDueSubscriptions();
        $this->assertDatabaseHas('listings', ['id' => $ids[0], 'hidden_reason' => Listing::HIDDEN_SUBSCRIPTION]);
        $this->withoutToken();
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/public/listings/'.$ids[0])->assertNotFound();

        $this->signInStaff('admin');
        $this->postJson('/api/v1/admin/subscriptions/manual-activation', [
            'organization_id' => $organization->id, 'package_version_id' => $versionId, 'duration_days' => 30, 'reason' => 'Paid at the office',
        ])->assertCreated();

        $this->assertDatabaseHas('listings', ['id' => $ids[0], 'hidden_reason' => null, 'hidden_at' => null]);
        $this->withoutToken();
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/public/listings/'.$ids[0])->assertOk();

        // The scheduled run finds nothing left to change.
        Artisan::call('listings:run-lifecycle');
        $this->assertDatabaseHas('listings', ['id' => $ids[0], 'hidden_at' => null]);
    }

    public function test_a_downgrade_keeps_the_listings_the_office_chose_visible(): void
    {
        config(['inside.features.subscription_changes' => true]);
        [$owner, $organization] = $this->officeWithPackage(listingLimit: 3);
        $current = Subscription::query()->where('organization_id', $organization->id)->sole();
        $ids = [];
        foreach (range(1, 3) as $ignored) {
            $ids[] = $id = $this->submitListing($owner, Listing::PUBLISHER_OFFICE);
            $this->approve($id);
            $this->travel(1)->minutes();
        }
        $smaller = $this->cheaperVersion(listingLimit: 1);

        // «اختر العقارات الظاهرة» (Figma 1:15335): no more than the new limit, and only the office's own.
        $this->actingAsCustomer($owner);
        $this->postJson('/api/v1/mobile/subscriptions/scheduled-change', ['package_version_id' => $smaller->id, 'keep_listing_ids' => [$ids[0], $ids[1]]])
            ->assertUnprocessable()->assertJsonValidationErrors(['keep_listing_ids'], 'error.details');
        $this->postJson('/api/v1/mobile/subscriptions/scheduled-change', ['package_version_id' => $smaller->id, 'keep_listing_ids' => [fake()->uuid()]])
            ->assertUnprocessable()->assertJsonValidationErrors(['keep_listing_ids'], 'error.details');
        $this->postJson('/api/v1/mobile/subscriptions/scheduled-change', ['package_version_id' => $smaller->id, 'keep_listing_ids' => [$ids[0]]])
            ->assertCreated()->assertJsonPath('data.subscription.scheduled_change.keep_listing_ids', [$ids[0]]);

        // The renewal into the smaller package applies the downgrade when it starts.
        app(SubscriptionLifecycle::class)->renewPaid($current->fresh(), $smaller, 'payment-1');
        $this->travel(30)->days();
        Artisan::call('subscriptions:process-lifecycle');

        // The oldest listing stays because the office chose it; the newer two wait as over the limit.
        $this->assertDatabaseHas('listings', ['id' => $ids[0], 'hidden_at' => null]);
        foreach ([$ids[1], $ids[2]] as $id) {
            $this->assertDatabaseHas('listings', ['id' => $id, 'hidden_reason' => Listing::HIDDEN_OVER_LIMIT]);
        }
    }

    private function cheaperVersion(int $listingLimit): SubscriptionPackageVersion
    {
        $author = StaffUser::factory()->create();
        $package = new SubscriptionPackage;
        $package->forceFill(['code' => 'basic-'.bin2hex(random_bytes(3)), 'name_ar' => 'أساسية', 'name_en' => 'Basic', 'is_active' => true, 'created_by' => $author->id])->save();
        $version = new SubscriptionPackageVersion;
        $version->forceFill([
            'created_by' => $author->id, 'package_id' => $package->id, 'version_number' => 1, 'name_ar' => 'أساسية', 'name_en' => 'Basic', 'status' => 'published',
            'price_amount' => '50.0000', 'price_currency' => 'USD', 'duration_days' => 30, 'listing_limit' => $listingLimit,
            'featured_credit' => 0, 'social_publication_quota' => 0, 'includes_verified_badge' => true,
            'includes_search_priority' => false, 'published_at' => now(),
        ])->save();

        return $version;
    }
}
