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
 * FR-LST-03/06/09, FR-OFC-05 and FR-LST-08 AC-3: office quota, package-driven
 * visibility, unanswered availability, credit featuring and transfer.
 */
class OfficeListingTest extends TestCase
{
    use ListingTestHelpers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpListingWorld();
    }

    public function test_office_publishes_within_its_package_limit(): void
    {
        [$owner] = $this->officeWithPackage(listingLimit: 1);
        $id = $this->submitListing($owner, Listing::PUBLISHER_OFFICE);
        $this->approve($id);
        $this->getJson('/api/v1/public/listings/'.$id)->assertOk();

        $this->actingAsCustomer($owner);
        $this->getJson('/api/v1/mobile/listings/eligibility?publisher_type=office')->assertOk()
            ->assertJsonPath('data.eligibility.allowed', false)
            ->assertJsonPath('data.eligibility.upgrade', 'package')
            ->assertJsonPath('data.brokerage_terms', null);
        $this->postJson('/api/v1/mobile/listings', [
            'publisher_type' => 'office',
            'property_type_id' => PropertyType::query()->where('code', 'apartment')->value('id'),
            'purpose_id' => PropertyPurpose::query()->where('code', 'sale')->value('id'),
        ])->assertConflict()->assertJsonPath('error.code', 'LISTING_LIMIT_REACHED');
    }

    public function test_office_without_a_package_cannot_publish(): void
    {
        $user = User::factory()->create();
        $this->actingAsCustomer($user);
        $this->postJson('/api/v1/mobile/listings', [
            'publisher_type' => 'office',
            'property_type_id' => PropertyType::query()->where('code', 'apartment')->value('id'),
            'purpose_id' => PropertyPurpose::query()->where('code', 'sale')->value('id'),
        ])->assertConflict()->assertJsonPath('error.code', 'OFFICE_NOT_ENTITLED');
    }

    public function test_expired_package_hides_office_listings_and_renewal_restores_them(): void
    {
        [$owner, $organization] = $this->officeWithPackage();
        $id = $this->submitListing($owner, Listing::PUBLISHER_OFFICE);
        $this->approve($id);

        Subscription::query()->where('organization_id', $organization->id)->update(['status' => Subscription::STATUS_EXPIRED]);
        Artisan::call('listings:run-lifecycle');
        $this->getJson('/api/v1/public/listings/'.$id)->assertNotFound();
        $this->assertDatabaseHas('listings', ['id' => $id, 'hidden_reason' => 'subscription']);

        $this->activeSubscription($organization, 5, 0);
        Artisan::call('listings:run-lifecycle');
        $this->getJson('/api/v1/public/listings/'.$id)->assertOk();
    }

    public function test_a_smaller_package_restores_up_to_its_limit_and_the_office_chooses_the_rest(): void
    {
        [$owner, $organization] = $this->officeWithPackage(listingLimit: 3);
        $ids = [];
        foreach (range(1, 3) as $ignored) {
            $ids[] = $id = $this->submitListing($owner, Listing::PUBLISHER_OFFICE);
            $this->approve($id);
        }
        Subscription::query()->where('organization_id', $organization->id)->update(['status' => Subscription::STATUS_EXPIRED]);
        Artisan::call('listings:run-lifecycle');
        $this->assertSame(3, Listing::query()->whereIn('id', $ids)->whereNotNull('hidden_at')->count());

        // AC-2: a package for two brings two back; the third waits for the office's choice.
        $this->activeSubscription($organization, 2, 0);
        Artisan::call('listings:run-lifecycle');
        $this->assertSame(2, Listing::query()->whereIn('id', $ids)->whereNull('hidden_at')->count());
        $waiting = (string) Listing::query()->whereIn('id', $ids)->where('hidden_reason', Listing::HIDDEN_OVER_LIMIT)->valueOrFail('id');
        $shown = (string) Listing::query()->whereIn('id', $ids)->whereNull('hidden_at')->valueOrFail('id');
        Artisan::call('listings:run-lifecycle');
        $this->assertDatabaseHas('listings', ['id' => $waiting, 'hidden_reason' => Listing::HIDDEN_OVER_LIMIT]);

        $this->actingAsCustomer($owner);
        $this->getJson('/api/v1/mobile/listings?publisher_type=office')->assertOk()->assertJsonPath('data.summary.over_limit', 1);
        $this->getJson('/api/v1/mobile/listings/'.$waiting)->assertOk()->assertJsonPath('data.listing.hidden.reasons', [Listing::HIDDEN_OVER_LIMIT]);
        $this->postJson('/api/v1/mobile/listings/'.$waiting.'/show')->assertConflict()->assertJsonPath('error.code', 'LISTING_LIMIT_REACHED');
        $this->postJson('/api/v1/mobile/listings/'.$shown.'/show')->assertConflict()->assertJsonPath('error.code', 'INVALID_LISTING_TRANSITION');

        // Swap: take one off the page, then bring the waiting one in.
        $this->postJson('/api/v1/mobile/listings/'.$shown.'/hide')->assertOk()->assertJsonPath('data.listing.is_public', false);
        $this->postJson('/api/v1/mobile/listings/'.$shown.'/hide')->assertConflict();
        $this->postJson('/api/v1/mobile/listings/'.$waiting.'/show')->assertOk()->assertJsonPath('data.listing.is_public', true);
        $this->getJson('/api/v1/public/listings/'.$waiting)->assertOk();
        $this->getJson('/api/v1/public/listings/'.$shown)->assertNotFound();
        $this->assertDatabaseHas('audit_logs', ['event_type' => 'listing.shown_within_limit', 'target_id' => $waiting]);
        $this->assertDatabaseHas('audit_logs', ['event_type' => 'listing.hidden_to_make_room', 'target_id' => $shown]);
    }

    public function test_unanswered_availability_hides_an_office_listing_until_confirmed(): void
    {
        [$owner] = $this->officeWithPackage();
        $id = $this->submitListing($owner, Listing::PUBLISHER_OFFICE);
        $this->approve($id);

        $this->travel(31)->days();
        Artisan::call('listings:run-lifecycle');
        $this->travel(8)->days();
        // Keep the package alive across the travelled time.
        Subscription::query()->update(['ends_at' => now()->addMonth()]);
        Artisan::call('listings:run-lifecycle');

        $this->getJson('/api/v1/public/listings/'.$id)->assertNotFound();
        $this->assertDatabaseCount('listing_contact_tasks', 0);

        // FR-LST-06 AC-2: confirming brings it back immediately.
        $this->actingAsCustomer($owner);
        $this->getJson('/api/v1/mobile/listings?publisher_type=office')->assertOk()->assertJsonPath('data.summary.awaiting_availability', 1);
        $this->postJson('/api/v1/mobile/listings/'.$id.'/availability', ['response' => 'available'])->assertOk();
        $this->getJson('/api/v1/public/listings/'.$id)->assertOk();
        $this->getJson('/api/v1/mobile/listings?publisher_type=office')->assertOk()->assertJsonPath('data.summary.awaiting_availability', 0);
    }

    public function test_featuring_consumes_credit_and_a_cancellation_before_start_returns_it(): void
    {
        [$owner, $organization] = $this->officeWithPackage(featuredCredit: 1);
        $id = $this->submitListing($owner, Listing::PUBLISHER_OFFICE);
        $this->approve($id);
        $subscription = Subscription::query()->where('organization_id', $organization->id)->firstOrFail();

        $this->actingAsCustomer($owner);
        $this->postJson('/api/v1/mobile/listings/'.$id.'/feature', ['starts_at' => now()->addDay()->toIso8601String()])->assertCreated();
        $this->assertSame(0, $subscription->refresh()->remainingUnits(Subscription::FEATURE_FEATURED_LISTING));
        // One featuring at a time.
        $this->postJson('/api/v1/mobile/listings/'.$id.'/feature')->assertConflict();

        $this->deleteJson('/api/v1/mobile/listings/'.$id.'/feature')->assertOk()->assertJsonPath('data.featuring.credit_returned', true);
        $this->assertSame(1, $subscription->refresh()->remainingUnits(Subscription::FEATURE_FEATURED_LISTING));

        // Featuring now spends the credit, and the listing leads search results.
        $this->postJson('/api/v1/mobile/listings/'.$id.'/feature')->assertCreated();
        $this->getJson('/api/v1/public/listings/'.$id)->assertJsonPath('data.listing.is_featured', true);
        $this->deleteJson('/api/v1/mobile/listings/'.$id.'/feature')->assertOk()->assertJsonPath('data.featuring.credit_returned', false);
        $this->postJson('/api/v1/mobile/listings/'.$id.'/feature')->assertConflict()->assertJsonPath('error.code', 'ALLOWANCE_EXHAUSTED');
    }

    public function test_owner_listings_never_use_package_featuring(): void
    {
        $owner = User::factory()->create();
        $id = $this->submitListing($owner);
        $this->approve($id);

        $this->actingAsCustomer($owner);
        // FR-LST-09: owner paid featuring is D2 and not available here.
        $this->postJson('/api/v1/mobile/listings/'.$id.'/feature')->assertConflict()->assertJsonPath('error.code', 'LISTING_NOT_FEATURABLE');
    }

    public function test_staff_transfer_owner_listings_to_their_verified_office(): void
    {
        [$owner, $organization] = $this->officeWithPackage();
        $id = $this->submitListing($owner);
        $this->approve($id);

        $this->signInStaff('reviewer');
        $this->postJson('/api/v1/admin/listings/transfer-to-office', ['organization_id' => $organization->id, 'listing_ids' => [$id], 'reason' => 'قرار الفريق'])->assertForbidden();

        $this->signInStaff('admin');
        $this->postJson('/api/v1/admin/listings/transfer-to-office', ['organization_id' => $organization->id, 'listing_ids' => [$id], 'reason' => 'قرار الفريق بعد التوثيق'])
            ->assertOk()->assertJsonPath('data.transferred.0', $id);
        $this->assertDatabaseHas('listings', ['id' => $id, 'publisher_type' => 'office', 'organization_id' => $organization->id]);
        $this->assertDatabaseHas('audit_logs', ['event_type' => 'listing.transferred_to_office']);
    }

    public function test_staff_original_image_access_is_logged(): void
    {
        $id = $this->submitListing(User::factory()->create());
        $imageId = Listing::query()->findOrFail($id)->pendingRevision()->firstOrFail()->images()->value('id');

        $this->signInStaff('reviewer');
        $this->get('/api/v1/admin/listings/'.$id.'/images/'.$imageId.'/original')->assertOk();
        $this->assertDatabaseHas('sensitive_access_logs', ['target_id' => $imageId, 'field' => 'original']);

        $this->signInStaff('sales');
        $this->get('/api/v1/admin/listings/'.$id.'/images/'.$imageId.'/original', ['Accept' => 'application/json'])->assertForbidden();
    }
}
