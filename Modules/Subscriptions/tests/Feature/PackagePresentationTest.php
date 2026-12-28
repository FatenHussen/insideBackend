<?php

namespace Modules\Subscriptions\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\AccessControl\Database\Seeders\AccessControlDatabaseSeeder;
use Modules\Identity\Infrastructure\Persistence\Models\User;
use Tests\TestCase;

/**
 * The package selection screen and the "current package" card (FR-ADM-05,
 * FR-OFC-03): taglines, the per-listing price, the office's current version,
 * and the subscription's price, package and period progress. No payment,
 * renewal or package change is offered (GAP-011/GAP-012).
 */
class PackagePresentationTest extends TestCase
{
    use RefreshDatabase;
    use SubscriptionTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(AccessControlDatabaseSeeder::class);
    }

    public function test_versions_carry_a_tagline_and_a_rounded_price_per_listing(): void
    {
        $this->signInAdmin();
        $versionId = $this->postJson('/api/v1/admin/packages/'.$this->createPackage('basic').'/versions', $this->versionPayload([
            'tagline_ar' => 'للعقارات القليلة', 'tagline_en' => 'For a few listings', 'price_amount' => '29', 'listing_limit' => 10,
        ]))->assertCreated()
            ->assertJsonPath('data.package_version.tagline_ar', 'للعقارات القليلة')
            ->assertJsonPath('data.package_version.tagline_en', 'For a few listings')
            ->assertJsonPath('data.package_version.price_per_listing', ['amount' => '2.90', 'currency' => 'USD'])
            ->assertJsonPath('data.package_version.is_current', false)
            ->json('data.package_version.id');

        // Exact decimals rounded half up to two places.
        $packageId = $this->createPackage('pro');
        foreach ([['59', 25, '2.36'], ['2', 3, '0.67'], ['100', 3, '33.33'], ['0.005', 1, '0.01'], ['1234567.8901', 7, '176366.84']] as [$price, $limit, $expected]) {
            $this->postJson('/api/v1/admin/packages/'.$packageId.'/versions', $this->versionPayload(['price_amount' => $price, 'listing_limit' => $limit]))
                ->assertCreated()->assertJsonPath('data.package_version.price_per_listing.amount', $expected);
        }
        // A package without listings has no per-listing price.
        $this->postJson('/api/v1/admin/packages/'.$packageId.'/versions', $this->versionPayload(['listing_limit' => 0]))
            ->assertCreated()->assertJsonPath('data.package_version.price_per_listing', null)
            ->assertJsonPath('data.package_version.tagline_ar', null);

        // A draft's tagline can be corrected, within 120 characters.
        $this->patchJson('/api/v1/admin/packages/versions/'.$versionId, ['tagline_en' => 'For small offices'])->assertOk()
            ->assertJsonPath('data.package_version.tagline_en', 'For small offices');
        $this->patchJson('/api/v1/admin/packages/versions/'.$versionId, ['tagline_ar' => str_repeat('أ', 121)])->assertUnprocessable();

        // Staff views never mark a version current.
        $versions = $this->getJson('/api/v1/admin/packages')->assertOk()->json('data.items.data.0.versions');
        $this->assertNotEmpty($versions);
        $this->assertSame([false], array_values(array_unique(array_column($versions, 'is_current'))));
    }

    public function test_the_office_package_list_marks_the_current_version(): void
    {
        $this->signInAdmin();
        $basic = $this->publishVersionFor($this->createPackage('basic'), ['price_amount' => '29', 'trial_available' => true]);
        $pro = $this->publishVersionFor($this->createPackage('pro'), ['price_amount' => '59', 'listing_limit' => 25]);

        [$owner] = $this->verifiedOffice();
        $this->actingAsCustomer($owner);
        $this->assertSame([], $this->currentVersionIds());

        $this->postJson('/api/v1/mobile/subscriptions/trial', ['package_version_id' => $basic])->assertCreated();
        $this->assertSame([$basic], $this->currentVersionIds());
        $items = $this->getJson('/api/v1/mobile/subscriptions/packages')->assertOk()->collect('data.items')->keyBy('id');
        $this->assertSame(['amount' => '2.36', 'currency' => 'USD'], $items[$pro]['price_per_listing']);
        $this->assertNotNull($items[$pro]['package_code']);
        $this->assertNotSame($items[$pro]['package_code'], $items[$basic]['package_code']);

        // A customer without an office has no current package.
        $this->actingAsCustomer(User::factory()->create());
        $this->assertSame([], $this->currentVersionIds());
    }

    public function test_my_subscription_reports_its_price_package_and_period(): void
    {
        $this->freezeTime();
        $this->signInAdmin();
        $packageId = $this->createPackage('pro');
        $versionId = $this->publishVersionFor($packageId, ['price_amount' => '59', 'duration_days' => 30]);
        [$owner, $organization] = $this->verifiedOffice();
        // An agreed period shorter than the package's monthly term.
        $this->postJson('/api/v1/admin/subscriptions/manual-activation', [
            'organization_id' => $organization->id, 'package_version_id' => $versionId, 'duration_days' => 20, 'reason' => 'Agreed pilot period',
        ])->assertCreated();

        $this->actingAsCustomer($owner);
        $subscription = $this->getJson('/api/v1/mobile/subscriptions/me')->assertOk()
            ->assertJsonPath('data.subscription.package_id', $packageId)
            ->assertJsonPath('data.subscription.package_code', 'pro')
            ->assertJsonPath('data.subscription.price', ['amount' => '59.0000', 'currency' => 'USD'])
            ->assertJsonPath('data.subscription.duration_days', 30)
            ->assertJsonPath('data.subscription.days_remaining', 20)
            ->json('data.subscription');
        $this->assertEqualsWithDelta(0.0, $subscription['period_progress'], 0.0001);

        $this->travel(5)->days();
        $subscription = $this->getJson('/api/v1/mobile/subscriptions/me')->assertOk()
            ->assertJsonPath('data.subscription.days_remaining', 15)->json('data.subscription');
        $this->assertEqualsWithDelta(0.25, $subscription['period_progress'], 0.0001);

        // Half a day left still counts as a day; past the end nothing remains.
        $this->travel(14)->days();
        $this->travel(12)->hours();
        $this->getJson('/api/v1/mobile/subscriptions/me')->assertOk()->assertJsonPath('data.subscription.days_remaining', 1);
        $this->travel(2)->days();
        $subscription = $this->getJson('/api/v1/mobile/subscriptions/me')->assertOk()
            ->assertJsonPath('data.subscription.days_remaining', 0)->json('data.subscription');
        $this->assertEqualsWithDelta(1.0, $subscription['period_progress'], 0.0001);
    }

    /** @return list<string> The ids of the package list items marked current. */
    private function currentVersionIds(): array
    {
        return $this->getJson('/api/v1/mobile/subscriptions/packages')->assertOk()->collect('data.items')
            ->where('is_current', true)->pluck('id')->values()->all();
    }
}
