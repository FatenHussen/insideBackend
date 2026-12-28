<?php

namespace Modules\Listings\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Modules\Catalog\Infrastructure\Persistence\Models\PropertyPurpose;
use Modules\Catalog\Infrastructure\Persistence\Models\PropertyType;
use Modules\Identity\Infrastructure\Persistence\Models\User;
use Modules\Listings\Infrastructure\Persistence\Models\Listing;
use Modules\Subscriptions\Infrastructure\Persistence\Models\Subscription;
use Tests\TestCase;

/**
 * Suspending a customer or an office takes their listings off the public
 * site at once; reactivation brings back only what is still entitled.
 */
class AccountSuspensionVisibilityTest extends TestCase
{
    use ListingTestHelpers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpListingWorld();
    }

    public function test_a_suspended_customer_s_listings_leave_the_public_site_until_reactivation(): void
    {
        $owner = User::factory()->create(['status' => 'active']);
        $id = $this->submitListing($owner);
        $this->approve($id);
        $this->getJson('/api/v1/public/listings/'.$id)->assertOk();

        $this->signInStaff('admin');
        $this->postJson('/api/v1/admin/customers/'.$owner->id.'/suspend', ['reason' => 'Reported abusive behaviour'])->assertOk();
        $this->withoutToken();
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/public/listings/'.$id)->assertNotFound();
        $this->assertDatabaseHas('listings', ['id' => $id, 'hidden_reason' => Listing::HIDDEN_ACCOUNT]);

        $this->signInStaff('admin');
        $this->postJson('/api/v1/admin/customers/'.$owner->id.'/reactivate', ['reason' => 'Appeal accepted'])->assertOk();
        $this->withoutToken();
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/public/listings/'.$id)->assertOk();
        $this->assertDatabaseHas('listings', ['id' => $id, 'hidden_reason' => null, 'hidden_at' => null]);
    }

    public function test_a_suspended_office_is_hidden_at_once_and_refused_with_its_own_code(): void
    {
        [$owner, $organization] = $this->officeWithPackage();
        $id = $this->submitListing($owner, Listing::PUBLISHER_OFFICE);
        $this->approve($id);

        $this->signInStaff('admin');
        $this->postJson('/api/v1/admin/organizations/'.$organization->id.'/suspend', ['reason' => 'Misleading listings'])->assertOk();
        $this->assertDatabaseHas('listings', ['id' => $id, 'hidden_reason' => Listing::HIDDEN_OFFICE_SUSPENDED]);

        $this->actingAsCustomer($owner);
        $this->getJson('/api/v1/public/listings/'.$id)->assertNotFound();
        $this->getJson('/api/v1/mobile/listings/eligibility?publisher_type=office')->assertOk()
            ->assertJsonPath('data.eligibility.allowed', false)
            ->assertJsonPath('data.eligibility.reason', 'office_suspended');
        $this->postJson('/api/v1/mobile/listings', [
            'publisher_type' => 'office',
            'property_type_id' => PropertyType::query()->where('code', 'apartment')->value('id'),
            'purpose_id' => PropertyPurpose::query()->where('code', 'sale')->value('id'),
        ])->assertForbidden()->assertJsonPath('error.code', 'ORGANIZATION_SUSPENDED');
        $this->getJson('/api/v1/mobile/listings/featuring')->assertForbidden()->assertJsonPath('error.code', 'ORGANIZATION_SUSPENDED');
        $this->postJson('/api/v1/mobile/listings/'.$id.'/feature')->assertForbidden()->assertJsonPath('error.code', 'ORGANIZATION_SUSPENDED');

        // The nightly sync keeps the suspension reason; it never swaps it for "subscription".
        Artisan::call('listings:run-lifecycle');
        $this->assertDatabaseHas('listings', ['id' => $id, 'hidden_reason' => Listing::HIDDEN_OFFICE_SUSPENDED]);

        $this->signInStaff('admin');
        $this->postJson('/api/v1/admin/organizations/'.$organization->id.'/reactivate', ['reason' => 'Issue resolved'])->assertOk();
        $this->actingAsCustomer($owner);
        $this->getJson('/api/v1/public/listings/'.$id)->assertOk();
        $this->getJson('/api/v1/mobile/listings/eligibility?publisher_type=office')->assertOk()
            ->assertJsonPath('data.eligibility.allowed', true)
            ->assertJsonPath('data.eligibility.reason', null);
    }

    public function test_an_office_reactivated_without_a_package_stays_hidden_for_its_subscription(): void
    {
        [$owner, $organization] = $this->officeWithPackage();
        $id = $this->submitListing($owner, Listing::PUBLISHER_OFFICE);
        $this->approve($id);

        $this->signInStaff('admin');
        $this->postJson('/api/v1/admin/organizations/'.$organization->id.'/suspend', ['reason' => 'Misleading listings'])->assertOk();
        Subscription::query()->where('organization_id', $organization->id)->update(['status' => Subscription::STATUS_EXPIRED]);
        $this->postJson('/api/v1/admin/organizations/'.$organization->id.'/reactivate', ['reason' => 'Issue resolved'])->assertOk();

        $this->assertDatabaseHas('listings', ['id' => $id, 'hidden_reason' => 'subscription']);
        $this->actingAsCustomer($owner);
        $this->getJson('/api/v1/public/listings/'.$id)->assertNotFound();
        $this->getJson('/api/v1/mobile/listings/eligibility?publisher_type=office')->assertOk()
            ->assertJsonPath('data.eligibility.reason', 'no_package');
    }

    public function test_eligibility_names_why_an_office_cannot_publish(): void
    {
        $this->actingAsCustomer(User::factory()->create());
        $this->getJson('/api/v1/mobile/listings/eligibility?publisher_type=office')->assertOk()
            ->assertJsonPath('data.eligibility.allowed', false)
            ->assertJsonPath('data.eligibility.reason', 'no_office');

        [$owner, $organization] = $this->officeWithPackage();
        $organization->forceFill(['verification_status' => 'pending'])->save();
        $this->actingAsCustomer($owner);
        $this->getJson('/api/v1/mobile/listings/eligibility?publisher_type=office')->assertOk()
            ->assertJsonPath('data.eligibility.reason', 'office_not_verified');

        $organization->forceFill(['verification_status' => 'verified'])->save();
        Subscription::query()->where('organization_id', $organization->id)->update(['status' => Subscription::STATUS_EXPIRED]);
        $this->getJson('/api/v1/mobile/listings/eligibility?publisher_type=office')->assertOk()
            ->assertJsonPath('data.eligibility.reason', 'no_package')
            ->assertJsonPath('data.eligibility.upgrade', 'package');
    }

    public function test_renewing_into_a_smaller_package_keeps_only_what_the_new_limit_allows(): void
    {
        [$owner, $organization] = $this->officeWithPackage(listingLimit: 3);
        $ids = [];
        foreach (range(1, 3) as $ignored) {
            $ids[] = $id = $this->submitListing($owner, Listing::PUBLISHER_OFFICE);
            $this->approve($id);
        }

        // No gap between the two packages: nothing was ever hidden for "subscription".
        Subscription::query()->where('organization_id', $organization->id)->update(['status' => Subscription::STATUS_EXPIRED]);
        $this->activeSubscription($organization, 2, 0);
        Artisan::call('listings:run-lifecycle');

        $this->assertSame(2, Listing::query()->whereIn('id', $ids)->whereNull('hidden_at')->count());
        $this->assertSame(1, Listing::query()->whereIn('id', $ids)->where('hidden_reason', Listing::HIDDEN_OVER_LIMIT)->count());
        $this->actingAsCustomer($owner);
        $this->getJson('/api/v1/mobile/listings?publisher_type=office')->assertOk()->assertJsonPath('data.summary.over_limit', 1);
    }
}
