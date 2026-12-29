<?php

namespace Modules\Listings\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Modules\Listings\Infrastructure\Persistence\Models\Listing;
use Modules\Subscriptions\Application\Services\SubscriptionLifecycle;
use Modules\Subscriptions\Infrastructure\Persistence\Models\Subscription;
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
}
