<?php

namespace Modules\Subscriptions\Tests\Feature;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\AccessControl\Database\Seeders\AccessControlDatabaseSeeder;
use Modules\Organizations\Domain\Contracts\OrganizationEntitlements;
use Modules\Organizations\Http\Resources\OrganizationResource;
use Modules\Organizations\Infrastructure\Persistence\Models\Organization;
use Modules\Subscriptions\Application\Services\SubscriptionLifecycle;
use Tests\TestCase;

/**
 * FR-OFC-06: the verified badge requires both document verification and a
 * package that includes it (AC-1), and disappears when the office moves to a
 * package without it (AC-2) or its subscription lapses.
 */
class VerifiedBadgeEntitlementTest extends TestCase
{
    use RefreshDatabase;
    use SubscriptionTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(AccessControlDatabaseSeeder::class);
    }

    public function test_verification_alone_grants_no_badge_without_a_package_including_it(): void
    {
        [, $organization] = $this->verifiedOffice();

        $this->getJson('/api/v1/public/organizations/'.$organization->id)->assertOk()
            ->assertJsonPath('data.organization.verification_status', 'verified')
            ->assertJsonPath('data.organization.verified_badge_eligible', false);
    }

    public function test_badge_appears_only_while_a_badge_package_is_live(): void
    {
        $this->signInAdmin();
        $versionId = $this->publishedVersion(['includes_verified_badge' => true]);
        [, $organization] = $this->verifiedOffice();
        $this->postJson('/api/v1/admin/subscriptions/manual-activation', [
            'organization_id' => $organization->id, 'package_version_id' => $versionId, 'duration_days' => 30, 'reason' => 'Badge package for a pilot office',
        ])->assertCreated();

        $this->getJson('/api/v1/public/organizations/'.$organization->id)->assertOk()
            ->assertJsonPath('data.organization.verified_badge_eligible', true);

        // FR-OFC-05/06: once the subscription lapses the badge is withdrawn,
        // while the verification itself remains on record.
        CarbonImmutable::setTestNow(CarbonImmutable::now()->addMonths(2));
        app(SubscriptionLifecycle::class)->expireDueSubscriptions();

        $this->getJson('/api/v1/public/organizations/'.$organization->id)->assertOk()
            ->assertJsonPath('data.organization.verification_status', 'verified')
            ->assertJsonPath('data.organization.verified_badge_eligible', false);

        CarbonImmutable::setTestNow();
    }

    public function test_the_free_trial_has_no_badge_even_on_a_badge_package(): void
    {
        $this->signInAdmin();
        $versionId = $this->publishedVersion(['trial_available' => true, 'includes_verified_badge' => true]);
        [$owner, $organization] = $this->verifiedOffice();

        $this->actingAsCustomer($owner);
        $this->postJson('/api/v1/mobile/subscriptions/trial', ['package_version_id' => $versionId])->assertCreated()
            ->assertJsonPath('data.subscription.features.verified_badge', false);

        $this->getJson('/api/v1/public/organizations/'.$organization->id)->assertOk()
            ->assertJsonPath('data.organization.verified_badge_eligible', false);
    }

    public function test_package_without_the_badge_does_not_grant_it(): void
    {
        $this->signInAdmin();
        $versionId = $this->publishedVersion(['trial_available' => true, 'includes_verified_badge' => false]);
        [$owner, $organization] = $this->verifiedOffice();

        $this->actingAsCustomer($owner);
        $this->postJson('/api/v1/mobile/subscriptions/trial', ['package_version_id' => $versionId])->assertCreated();

        $this->getJson('/api/v1/public/organizations/'.$organization->id)->assertOk()
            ->assertJsonPath('data.organization.verified_badge_eligible', false);
    }

    public function test_unverified_office_with_a_badge_package_still_has_no_badge(): void
    {
        $this->signInAdmin();
        $versionId = $this->publishedVersion(['includes_verified_badge' => true]);
        [, $organization] = $this->verifiedOffice();

        // Manual activation of a badge package, then verification is withdrawn.
        $this->postJson('/api/v1/admin/subscriptions/manual-activation', [
            'organization_id' => $organization->id,
            'package_version_id' => $versionId,
            'duration_days' => 30,
            'reason' => 'Badge package for a pilot office',
        ])->assertCreated();

        Organization::query()->whereKey($organization->id)->update(['verification_status' => 'pending_review']);

        // An unverified office has no public profile at all, so the badge can
        // never surface; the package entitlement on its own is not enough.
        $this->getJson('/api/v1/public/organizations/'.$organization->id)->assertNotFound();

        $resource = (new OrganizationResource($organization->refresh()))->resolve(request());
        $this->assertTrue(app(OrganizationEntitlements::class)->includesVerifiedBadge((string) $organization->id));
        $this->assertFalse($resource['verified_badge_eligible']);
    }

    public function test_a_scheduled_prelaunch_subscription_grants_no_badge_yet(): void
    {
        config(['inside.launch_at' => CarbonImmutable::now()->addMonths(3)->toISOString()]);

        $this->signInAdmin();
        $versionId = $this->publishedVersion(['trial_available' => true, 'includes_verified_badge' => true]);
        [$owner, $organization] = $this->verifiedOffice();

        $this->actingAsCustomer($owner);
        $this->postJson('/api/v1/mobile/subscriptions/trial', ['package_version_id' => $versionId])
            ->assertCreated()->assertJsonPath('data.subscription.status', 'scheduled');

        $this->getJson('/api/v1/public/organizations/'.$organization->id)->assertOk()
            ->assertJsonPath('data.organization.verified_badge_eligible', false);
    }
}
