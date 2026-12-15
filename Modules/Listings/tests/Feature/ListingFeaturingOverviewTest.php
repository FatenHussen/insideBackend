<?php

namespace Modules\Listings\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Modules\Identity\Infrastructure\Persistence\Models\User;
use Modules\Listings\Application\Services\ListingSettings;
use Modules\Listings\Infrastructure\Persistence\Models\Listing;
use Modules\Subscriptions\Infrastructure\Persistence\Models\Subscription;
use Tests\TestCase;

/**
 * FR-LST-09 D1 / FR-OFC-03: the office's featuring screen shows its package
 * credit, the administration's duration, and its running and scheduled
 * featurings; featuring a listing reports the credit left.
 */
class ListingFeaturingOverviewTest extends TestCase
{
    use ListingTestHelpers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpListingWorld();
    }

    public function test_the_overview_and_the_feature_response_report_the_package_credit(): void
    {
        [$owner] = $this->officeWithPackage(featuredCredit: 3);
        $first = $this->submitListing($owner, Listing::PUBLISHER_OFFICE);
        $this->approve($first);
        $second = $this->submitListing($owner, Listing::PUBLISHER_OFFICE, ['title_ar' => 'فيلا مع حديقة ومسبح']);
        $this->approve($second);

        $this->actingAsCustomer($owner);
        $this->getJson('/api/v1/mobile/listings/featuring')->assertOk()
            ->assertJsonPath('data.credit', ['total' => 3, 'used' => 0, 'remaining' => 3])
            ->assertJsonPath('data.duration_days', 7)
            ->assertJsonPath('data.active', [])
            ->assertJsonPath('data.scheduled', []);

        $featured = $this->postJson('/api/v1/mobile/listings/'.$first.'/feature')->assertCreated()
            ->assertJsonPath('data.credit', ['total' => 3, 'used' => 1, 'remaining' => 2])
            ->assertJsonPath('data.duration_days', 7)
            ->json('data.featuring');
        $this->postJson('/api/v1/mobile/listings/'.$second.'/feature', ['starts_at' => now()->addDay()->toIso8601String()])->assertCreated()
            ->assertJsonPath('data.credit.remaining', 1);

        $overview = $this->getJson('/api/v1/mobile/listings/featuring')->assertOk()
            ->assertJsonPath('data.credit', ['total' => 3, 'used' => 2, 'remaining' => 1])
            ->assertJsonCount(1, 'data.active')
            ->assertJsonPath('data.active.0.listing_id', $first)
            ->assertJsonPath('data.active.0.reference', Listing::query()->findOrFail($first)->reference)
            ->assertJsonPath('data.active.0.title', 'شقة واسعة في المزة')
            ->assertJsonPath('data.active.0.starts_at', $featured['starts_at'])
            ->assertJsonPath('data.active.0.ends_at', $featured['ends_at'])
            ->assertJsonCount(1, 'data.scheduled')
            ->assertJsonPath('data.scheduled.0.listing_id', $second)
            ->assertJsonPath('data.scheduled.0.title', 'فيلا مع حديقة ومسبح')
            ->json('data');

        // The subscription summary counts the same credit; price and period
        // fall back to the subscribed version when the snapshot lacks them.
        $this->getJson('/api/v1/mobile/subscriptions/me')->assertOk()
            ->assertJsonPath('data.subscription.counters.featured_credit', $overview['credit'])
            ->assertJsonPath('data.subscription.price', ['amount' => '100.0000', 'currency' => 'USD'])
            ->assertJsonPath('data.subscription.duration_days', 30);

        // Archiving ends the featuring, so it leaves the overview.
        $this->postJson('/api/v1/mobile/listings/'.$first.'/archive', ['reason' => 'sold'])->assertOk();
        $this->getJson('/api/v1/mobile/listings/featuring')->assertOk()
            ->assertJsonCount(0, 'data.active')
            ->assertJsonCount(1, 'data.scheduled');

        // The duration is the one the administration sets.
        app(ListingSettings::class)->update(['featured_duration_days' => 10], (string) Str::uuid());
        $this->getJson('/api/v1/mobile/listings/featuring')->assertOk()->assertJsonPath('data.duration_days', 10);
    }

    public function test_the_overview_needs_an_office_with_an_entitled_package(): void
    {
        $this->actingAsCustomer(User::factory()->create());
        $this->getJson('/api/v1/mobile/listings/featuring')->assertConflict()->assertJsonPath('error.code', 'OFFICE_NOT_ENTITLED');

        [$owner, $organization] = $this->officeWithPackage();
        Subscription::query()->where('organization_id', $organization->id)->update(['status' => Subscription::STATUS_EXPIRED]);
        $this->actingAsCustomer($owner);
        $this->getJson('/api/v1/mobile/listings/featuring')->assertConflict()->assertJsonPath('error.code', 'OFFICE_NOT_ENTITLED');
    }
}
