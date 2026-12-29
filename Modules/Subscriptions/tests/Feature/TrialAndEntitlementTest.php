<?php

namespace Modules\Subscriptions\Tests\Feature;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\AccessControl\Database\Seeders\AccessControlDatabaseSeeder;
use Modules\Organizations\Infrastructure\Persistence\Models\Organization;
use Modules\Subscriptions\Application\Services\SubscriptionLifecycle;
use Modules\Subscriptions\Domain\Exceptions\SubscriptionException;
use Modules\Subscriptions\Infrastructure\Persistence\Models\Subscription;
use Modules\Subscriptions\Infrastructure\Persistence\Models\SubscriptionEvent;
use Modules\Subscriptions\Infrastructure\Persistence\Models\SubscriptionExpiryNotice;
use Modules\Subscriptions\Infrastructure\Persistence\Models\SubscriptionPackageVersion;
use Tests\TestCase;

/**
 * FR-OFC-02 trial rules (BR-14 start date, one per commercial registration),
 * FR-OFC-03 counters, FR-OFC-04 reminder deduplication and FR-OFC-05 expiry
 * without deletion.
 */
class TrialAndEntitlementTest extends TestCase
{
    use RefreshDatabase;
    use SubscriptionTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(AccessControlDatabaseSeeder::class);
    }

    public function test_office_claims_one_month_trial_starting_at_activation_when_already_launched(): void
    {
        config(['inside.launch_at' => '2026-01-01T00:00:00Z']);
        $now = CarbonImmutable::parse('2026-11-29T10:00:00Z');
        CarbonImmutable::setTestNow($now);

        $this->signInAdmin();
        $versionId = $this->publishedVersion(['trial_available' => true]);

        [$owner] = $this->verifiedOffice();
        $this->actingAsCustomer($owner);
        $response = $this->postJson('/api/v1/mobile/subscriptions/trial', ['package_version_id' => $versionId])->assertCreated();

        $this->assertSame('active', $response->json('data.subscription.status'));
        $this->assertSame('trial', $response->json('data.subscription.origin'));
        $this->assertTrue($response->json('data.subscription.grants_entitlement'));
        // One month, not thirty days.
        $this->assertSame($now->addMonths(1)->toISOString(), $response->json('data.subscription.ends_at'));

        CarbonImmutable::setTestNow();
    }

    public function test_trial_claimed_before_launch_is_scheduled_to_start_on_launch_day(): void
    {
        $launchAt = CarbonImmutable::parse('2027-03-01T00:00:00Z');
        config(['inside.launch_at' => $launchAt->toISOString()]);
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-11-29T10:00:00Z'));

        $this->signInAdmin();
        $versionId = $this->publishedVersion(['trial_available' => true]);

        [$owner] = $this->verifiedOffice();
        $this->actingAsCustomer($owner);
        $response = $this->postJson('/api/v1/mobile/subscriptions/trial', ['package_version_id' => $versionId])->assertCreated();

        // BR-14: the trial begins on launch day, and grants nothing before it.
        $this->assertSame('scheduled', $response->json('data.subscription.status'));
        $this->assertFalse($response->json('data.subscription.grants_entitlement'));
        $this->assertSame($launchAt->toISOString(), $response->json('data.subscription.starts_at'));
        $this->assertSame($launchAt->addMonths(1)->toISOString(), $response->json('data.subscription.ends_at'));

        // The scheduler starts it once launch day arrives, idempotently.
        CarbonImmutable::setTestNow($launchAt->addHour());
        $lifecycle = app(SubscriptionLifecycle::class);
        $this->assertSame(1, $lifecycle->startDueScheduledSubscriptions());
        $this->assertSame(0, $lifecycle->startDueScheduledSubscriptions());

        $this->actingAsCustomer($owner);
        $this->getJson('/api/v1/mobile/subscriptions/me')->assertOk()
            ->assertJsonPath('data.subscription.status', 'active')
            ->assertJsonPath('data.subscription.grants_entitlement', true);

        CarbonImmutable::setTestNow();
    }

    public function test_trial_is_claimable_once_per_commercial_registration_even_with_a_new_account(): void
    {
        $this->signInAdmin();
        $versionId = $this->publishedVersion(['trial_available' => true]);

        [$firstOwner] = $this->verifiedOffice('CR 500');
        $this->actingAsCustomer($firstOwner);
        $this->postJson('/api/v1/mobile/subscriptions/trial', ['package_version_id' => $versionId])->assertCreated();

        // The eligibility is keyed by registration, not by organization or
        // user, so it survives the first office being removed.
        $this->assertDatabaseHas('subscription_trial_eligibilities', ['commercial_registration_hash' => hash('sha256', 'CR 500')]);
        SubscriptionEvent::query()->delete();
        Subscription::query()->delete();
        Organization::query()->delete();

        // The eligibility outlived the office; only its reference was nulled.
        $this->assertDatabaseHas('subscription_trial_eligibilities', [
            'commercial_registration_hash' => hash('sha256', 'CR 500'),
            'organization_id' => null,
        ]);

        // A brand-new account re-registering the SAME commercial registration
        // cannot claim a second trial (FR-OFC-02 AC-1).
        [, $secondOrganization] = $this->verifiedOffice('CR 500');
        $version = SubscriptionPackageVersion::query()->findOrFail($versionId);

        try {
            app(SubscriptionLifecycle::class)->claimTrial($secondOrganization, $version);
            $this->fail('A second trial for the same commercial registration must be refused.');
        } catch (SubscriptionException $exception) {
            $this->assertSame('TRIAL_ALREADY_CLAIMED', $exception->errorCode());
        }

        $this->assertDatabaseCount('subscription_trial_eligibilities', 1);
    }

    public function test_second_trial_claim_by_the_same_office_is_rejected_over_the_api(): void
    {
        $this->signInAdmin();
        $versionId = $this->publishedVersion(['trial_available' => true]);

        [$owner] = $this->verifiedOffice();
        $this->actingAsCustomer($owner);
        $this->postJson('/api/v1/mobile/subscriptions/trial', ['package_version_id' => $versionId])->assertCreated();
        $this->postJson('/api/v1/mobile/subscriptions/trial', ['package_version_id' => $versionId])
            ->assertStatus(409)->assertJsonPath('error.code', 'TRIAL_ALREADY_CLAIMED');

        $this->assertDatabaseCount('subscriptions', 1);
        $this->assertDatabaseCount('subscription_trial_eligibilities', 1);
    }

    public function test_trial_requires_a_verified_office_and_a_trial_enabled_published_package(): void
    {
        $this->signInAdmin();
        $trialVersionId = $this->publishedVersion(['trial_available' => true]);
        $noTrialVersionId = $this->publishVersionFor($this->createPackage('silver'), ['trial_available' => false]);
        $draftVersionId = $this->postJson('/api/v1/admin/packages/'.$this->createPackage('bronze').'/versions', $this->versionPayload(['trial_available' => true]))
            ->assertCreated()->json('data.package_version.id');

        [$owner, $organization] = $this->verifiedOffice();

        // A package without a trial cannot be claimed as one.
        $this->actingAsCustomer($owner);
        $this->postJson('/api/v1/mobile/subscriptions/trial', ['package_version_id' => $noTrialVersionId])
            ->assertStatus(422)->assertJsonPath('error.code', 'TRIAL_NOT_AVAILABLE');

        // An unpublished draft is not subscribable.
        $this->postJson('/api/v1/mobile/subscriptions/trial', ['package_version_id' => $draftVersionId])
            ->assertStatus(422)->assertJsonPath('error.code', 'PACKAGE_VERSION_NOT_PUBLISHED');

        // An unverified office cannot start a subscription.
        $organization->forceFill(['verification_status' => 'pending_review'])->save();
        $this->postJson('/api/v1/mobile/subscriptions/trial', ['package_version_id' => $trialVersionId])
            ->assertStatus(409)->assertJsonPath('error.code', 'ORGANIZATION_NOT_VERIFIED');

        // A suspended office hears about its suspension, not its verification.
        $organization->forceFill(['verification_status' => 'verified', 'account_status' => 'suspended'])->save();
        $this->postJson('/api/v1/mobile/subscriptions/trial', ['package_version_id' => $trialVersionId])
            ->assertForbidden()->assertJsonPath('error.code', 'ORGANIZATION_SUSPENDED');

        $this->assertDatabaseCount('subscriptions', 0);
    }

    public function test_counters_report_used_and_remaining_credit_from_the_frozen_snapshot(): void
    {
        $this->signInAdmin();
        $versionId = $this->publishedVersion(['trial_available' => true, 'featured_credit' => 3, 'social_publication_quota' => 2]);

        [$owner] = $this->verifiedOffice();
        $this->actingAsCustomer($owner);
        $subscriptionId = $this->postJson('/api/v1/mobile/subscriptions/trial', ['package_version_id' => $versionId])->assertCreated()->json('data.subscription.id');

        $subscription = Subscription::query()->findOrFail($subscriptionId);
        $lifecycle = app(SubscriptionLifecycle::class);
        $lifecycle->consumeFeature($subscription, Subscription::FEATURE_FEATURED_LISTING, 'listing-1');
        $lifecycle->consumeFeature($subscription, Subscription::FEATURE_FEATURED_LISTING, 'listing-2');

        $this->actingAsCustomer($owner);
        $this->getJson('/api/v1/mobile/subscriptions/me')->assertOk()
            ->assertJsonPath('data.subscription.counters.featured_credit.total', 3)
            ->assertJsonPath('data.subscription.counters.featured_credit.used', 2)
            ->assertJsonPath('data.subscription.counters.featured_credit.remaining', 1)
            ->assertJsonPath('data.subscription.counters.social_publication_quota.remaining', 2)
            ->assertJsonPath('data.subscription.features.verified_badge', false);
    }

    public function test_credit_consumption_is_idempotent_and_cannot_exceed_the_allowance(): void
    {
        $subscription = $this->activeTrial(['featured_credit' => 1]);
        $lifecycle = app(SubscriptionLifecycle::class);

        $first = $lifecycle->consumeFeature($subscription, Subscription::FEATURE_FEATURED_LISTING, 'retry-key');
        $retry = $lifecycle->consumeFeature($subscription, Subscription::FEATURE_FEATURED_LISTING, 'retry-key');

        // A retry returns the same usage instead of deducting twice.
        $this->assertSame($first->id, $retry->id);
        $this->assertDatabaseCount('subscription_feature_usages', 1);
        $this->assertSame(0, $subscription->refresh()->remainingUnits(Subscription::FEATURE_FEATURED_LISTING));

        // A distinct request beyond the allowance is refused.
        $this->expectException(SubscriptionException::class);
        $lifecycle->consumeFeature($subscription, Subscription::FEATURE_FEATURED_LISTING, 'another-key');
    }

    public function test_consumption_is_refused_once_the_subscription_no_longer_grants_entitlement(): void
    {
        $subscription = $this->activeTrial();
        $subscription->forceFill(['status' => Subscription::STATUS_EXPIRED, 'expired_at' => now()])->save();

        $this->expectException(SubscriptionException::class);
        app(SubscriptionLifecycle::class)->consumeFeature($subscription->refresh(), Subscription::FEATURE_FEATURED_LISTING, 'after-expiry');
    }

    public function test_unknown_feature_and_zero_quantity_are_refused(): void
    {
        $subscription = $this->activeTrial();
        $lifecycle = app(SubscriptionLifecycle::class);

        try {
            $lifecycle->consumeFeature($subscription, 'premium_support', 'key-1');
            $this->fail('An unknown feature must be refused.');
        } catch (SubscriptionException $exception) {
            $this->assertSame('UNKNOWN_FEATURE', $exception->errorCode());
        }

        try {
            $lifecycle->consumeFeature($subscription, Subscription::FEATURE_FEATURED_LISTING, 'key-2', 0);
            $this->fail('A zero quantity must be refused.');
        } catch (SubscriptionException $exception) {
            $this->assertSame('INVALID_QUANTITY', $exception->errorCode());
        }
    }

    public function test_expiry_marks_the_subscription_without_deleting_it_and_is_idempotent(): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-11-29T10:00:00Z'));
        $subscription = $this->activeTrial();
        $lifecycle = app(SubscriptionLifecycle::class);

        // Nothing is due before the end date.
        $this->assertSame(0, $lifecycle->expireDueSubscriptions());

        CarbonImmutable::setTestNow(CarbonImmutable::parse('2027-01-05T10:00:00Z'));
        $this->assertSame(1, $lifecycle->expireDueSubscriptions());
        // A rerun must not expire it a second time.
        $this->assertSame(0, $lifecycle->expireDueSubscriptions());

        $expired = $subscription->refresh();
        $this->assertSame(Subscription::STATUS_EXPIRED, $expired->status);
        $this->assertFalse($expired->grantsEntitlement());
        $this->assertDatabaseHas('subscriptions', ['id' => $subscription->id]);
        $this->assertDatabaseHas('subscription_events', ['subscription_id' => $subscription->id, 'event' => 'subscription.expired']);

        CarbonImmutable::setTestNow();
    }

    public function test_expiry_reminders_are_claimed_once_per_subscription_and_notice_kind(): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-11-29T10:00:00Z'));
        $subscription = $this->activeTrial();
        $endsAt = $subscription->ends_at;
        $this->assertNotNull($endsAt);
        $lifecycle = app(SubscriptionLifecycle::class);

        // Far from expiry: nothing is due.
        $this->assertSame([], $lifecycle->claimDueExpiryNotices());

        // Six days out: the seven-day reminder is due once (FR-OFC-04).
        CarbonImmutable::setTestNow($endsAt->subDays(6));
        $this->assertSame(
            [['subscription_id' => $subscription->id, 'notice_kind' => SubscriptionExpiryNotice::KIND_SEVEN_DAYS]],
            $lifecycle->claimDueExpiryNotices()
        );
        $this->assertSame([], $lifecycle->claimDueExpiryNotices());

        // Hours out: the one-day reminder is additionally due, still once.
        CarbonImmutable::setTestNow($endsAt->subHours(6));
        $this->assertSame(
            [['subscription_id' => $subscription->id, 'notice_kind' => SubscriptionExpiryNotice::KIND_ONE_DAY]],
            $lifecycle->claimDueExpiryNotices()
        );
        $this->assertSame([], $lifecycle->claimDueExpiryNotices());

        $this->assertDatabaseCount('subscription_expiry_notices', 2);

        CarbonImmutable::setTestNow();
    }

    /** @param array<string, mixed> $overrides */
    private function activeTrial(array $overrides = []): Subscription
    {
        $this->signInAdmin();
        $versionId = $this->publishedVersion($overrides + ['trial_available' => true]);
        [$owner] = $this->verifiedOffice();
        $this->actingAsCustomer($owner);
        $id = $this->postJson('/api/v1/mobile/subscriptions/trial', ['package_version_id' => $versionId])->assertCreated()->json('data.subscription.id');

        return Subscription::query()->findOrFail($id);
    }
}
