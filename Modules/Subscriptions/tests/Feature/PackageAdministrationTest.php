<?php

namespace Modules\Subscriptions\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Modules\AccessControl\Database\Seeders\AccessControlDatabaseSeeder;
use Modules\Audit\Infrastructure\Persistence\Models\AuditLog;
use Modules\Identity\Infrastructure\Persistence\Models\StaffUser;
use Modules\Identity\Infrastructure\Persistence\Models\User;
use Tests\TestCase;

/**
 * FR-ADM-05: packages carry limits, features and prices; editing a package does
 * not change an existing subscription until renewal (AC-2); disabling a package
 * prevents new subscriptions only (AC-3).
 */
class PackageAdministrationTest extends TestCase
{
    use RefreshDatabase;
    use SubscriptionTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(AccessControlDatabaseSeeder::class);
    }

    public function test_package_versions_are_numbered_and_publishing_retires_the_previous_version(): void
    {
        $this->signInAdmin();
        $packageId = $this->createPackage();

        $first = $this->postJson('/api/v1/admin/packages/'.$packageId.'/versions', $this->versionPayload())->assertCreated();
        $this->assertSame(1, $first->json('data.package_version.version_number'));
        $this->assertSame('draft', $first->json('data.package_version.status'));
        $firstVersionId = $first->json('data.package_version.id');

        $this->postJson('/api/v1/admin/packages/versions/'.$firstVersionId.'/publish')->assertOk()
            ->assertJsonPath('data.package_version.status', 'published');

        $secondVersionId = $this->postJson('/api/v1/admin/packages/'.$packageId.'/versions', $this->versionPayload(['listing_limit' => 50]))
            ->assertCreated()->assertJsonPath('data.package_version.version_number', 2)->json('data.package_version.id');
        $this->postJson('/api/v1/admin/packages/versions/'.$secondVersionId.'/publish')->assertOk();

        $this->assertDatabaseHas('subscription_package_versions', ['id' => $firstVersionId, 'status' => 'retired']);
        $this->assertDatabaseHas('subscription_package_versions', ['id' => $secondVersionId, 'status' => 'published']);
        $published = AuditLog::query()->where('event_type', 'subscription_package_version.published')->where('target_id', $secondVersionId)->firstOrFail();
        $this->assertSame([$firstVersionId], $published->metadata['retired_version_ids']);
        $this->assertSame(['status' => 'draft', 'published_at' => null], $published->before_values);
        $this->assertSame('published', $published->after_values['status']);

        $this->getJson('/api/v1/admin/packages/'.$packageId)->assertOk()
            ->assertJsonPath('data.package.id', $packageId)
            ->assertJsonPath('data.package.versions.0.id', $secondVersionId)
            ->assertJsonPath('data.package.versions.1.status', 'retired');
        $this->getJson('/api/v1/admin/packages/'.fake()->uuid())->assertNotFound();
    }

    public function test_published_version_cannot_be_edited_so_prices_and_limits_stay_frozen(): void
    {
        $this->signInAdmin();
        $versionId = $this->publishedVersion();

        $this->patchJson('/api/v1/admin/packages/versions/'.$versionId, ['listing_limit' => 999])->assertStatus(409)
            ->assertJsonPath('error.code', 'PACKAGE_VERSION_NOT_DRAFT');
        $this->postJson('/api/v1/admin/packages/versions/'.$versionId.'/publish')->assertStatus(409)
            ->assertJsonPath('error.code', 'PACKAGE_VERSION_NOT_DRAFT');
        $this->assertDatabaseHas('subscription_package_versions', ['id' => $versionId, 'listing_limit' => 10]);
    }

    public function test_price_is_stored_exactly_without_float_rounding(): void
    {
        $this->signInAdmin();
        $packageId = $this->createPackage();

        $response = $this->postJson('/api/v1/admin/packages/'.$packageId.'/versions', $this->versionPayload(['price_amount' => '1234567.8901']))->assertCreated();

        $this->assertSame('1234567.8901', $response->json('data.package_version.price_amount'));
        $this->assertDatabaseHas('subscription_package_versions', ['id' => $response->json('data.package_version.id'), 'price_amount' => '1234567.8901']);
    }

    public function test_package_version_rejects_excess_price_precision_and_client_assigned_state(): void
    {
        $this->signInAdmin();
        $packageId = $this->createPackage();

        $this->postJson('/api/v1/admin/packages/'.$packageId.'/versions', $this->versionPayload(['price_amount' => '1.123456']))->assertUnprocessable();
        $this->postJson('/api/v1/admin/packages/'.$packageId.'/versions', $this->versionPayload(['status' => 'published']))->assertUnprocessable();
        $this->postJson('/api/v1/admin/packages/'.$packageId.'/versions', $this->versionPayload(['version_number' => 7]))->assertUnprocessable();
        $this->postJson('/api/v1/admin/packages/'.$packageId.'/versions', $this->versionPayload(['price_currency' => 'usd']))->assertUnprocessable();
    }

    public function test_duplicate_package_code_is_rejected(): void
    {
        $this->signInAdmin();
        $this->postJson('/api/v1/admin/packages', ['code' => 'gold', 'name_ar' => 'ذهبية', 'name_en' => 'Gold'])->assertCreated();
        $this->postJson('/api/v1/admin/packages', ['code' => 'gold', 'name_ar' => 'ذهبية', 'name_en' => 'Gold'])->assertUnprocessable();
    }

    public function test_deactivating_a_package_hides_it_from_offers_without_ending_subscriptions(): void
    {
        $this->signInAdmin();
        $packageId = $this->createPackage();
        $versionId = $this->publishVersionFor($packageId, ['trial_available' => true]);

        [$owner] = $this->verifiedOffice();
        Sanctum::actingAs($owner, ['customer']);
        $this->postJson('/api/v1/mobile/subscriptions/trial', ['package_version_id' => $versionId])->assertCreated();
        $this->getJson('/api/v1/mobile/subscriptions/packages')->assertOk()->assertJsonCount(1, 'data.items');

        $this->signInAdmin();
        $this->patchJson('/api/v1/admin/packages/'.$packageId, ['is_active' => false])->assertOk();

        // AC-3: no new subscription may be offered, but the running one keeps
        // its entitlement.
        Sanctum::actingAs($owner, ['customer']);
        $this->getJson('/api/v1/mobile/subscriptions/packages')->assertOk()->assertJsonCount(0, 'data.items');
        $this->getJson('/api/v1/mobile/subscriptions/me')->assertOk()
            ->assertJsonPath('data.subscription.status', 'active')
            ->assertJsonPath('data.subscription.grants_entitlement', true);
    }

    public function test_editing_a_package_does_not_change_an_active_subscription_until_renewal(): void
    {
        $this->signInAdmin();
        $packageId = $this->createPackage();
        $versionId = $this->publishVersionFor($packageId, ['trial_available' => true, 'listing_limit' => 10, 'featured_credit' => 3]);

        [$owner] = $this->verifiedOffice();
        Sanctum::actingAs($owner, ['customer']);
        $this->postJson('/api/v1/mobile/subscriptions/trial', ['package_version_id' => $versionId])->assertCreated();

        // A new version reduces the limits. The running subscription keeps the
        // conditions it snapshotted (AC-2).
        $this->signInAdmin();
        $this->publishVersionFor($packageId, ['listing_limit' => 1, 'featured_credit' => 0]);

        Sanctum::actingAs($owner, ['customer']);
        $this->getJson('/api/v1/mobile/subscriptions/me')->assertOk()
            ->assertJsonPath('data.subscription.counters.listing_limit', 10)
            ->assertJsonPath('data.subscription.counters.featured_credit.total', 3);
    }

    public function test_sales_can_quote_but_cannot_create_packages_or_activate_subscriptions(): void
    {
        $sales = StaffUser::factory()->create(['mfa_confirmed_at' => now()]);
        $sales->assignRole('sales');
        $this->signIn($sales);

        $this->getJson('/api/v1/admin/packages')->assertOk();
        $this->postJson('/api/v1/admin/packages', ['code' => 'silver', 'name_ar' => 'فضية', 'name_en' => 'Silver'])->assertForbidden();
        $this->postJson('/api/v1/admin/subscriptions/manual-activation', [])->assertForbidden();
    }

    public function test_reviewer_and_customers_cannot_administer_packages(): void
    {
        $reviewer = StaffUser::factory()->create(['mfa_confirmed_at' => now()]);
        $reviewer->assignRole('reviewer');
        $this->signIn($reviewer);
        $this->getJson('/api/v1/admin/packages')->assertForbidden();
        $this->postJson('/api/v1/admin/packages', ['code' => 'x', 'name_ar' => 'س', 'name_en' => 'X'])->assertForbidden();

        $this->withoutToken();
        Sanctum::actingAs(User::factory()->create(), ['customer']);
        $this->getJson('/api/v1/admin/packages')->assertUnauthorized();
    }
}
