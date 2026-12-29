<?php

namespace Modules\Subscriptions\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Testing\TestResponse;
use Modules\AccessControl\Database\Seeders\AccessControlDatabaseSeeder;
use Modules\Identity\Infrastructure\Persistence\Models\StaffUser;
use Modules\Identity\Infrastructure\Persistence\Models\User;
use Modules\Notifications\Infrastructure\Persistence\Models\InboxNotification;
use Modules\Organizations\Infrastructure\Persistence\Models\Organization;
use Modules\Settings\Infrastructure\Persistence\Models\ExchangeRate;
use Modules\Subscriptions\Application\Services\SubscriptionLifecycle;
use Modules\Subscriptions\Infrastructure\Persistence\Models\Subscription;
use Modules\Subscriptions\Infrastructure\Persistence\Models\SubscriptionPackageVersion;
use Modules\Subscriptions\Infrastructure\Persistence\Models\SubscriptionScheduledChange;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

/**
 * D2 package changes (BR-30/UC-26) as the package screen shows them: the
 * upgrade difference for the remaining days with its gateway amount, the
 * renewal price, and a downgrade scheduled for renewal. Also the trial flag on
 * expiry notices and the trial guard for an office without a registration.
 */
class SubscriptionChangeTest extends TestCase
{
    use RefreshDatabase;
    use SubscriptionTestHelpers;

    /** @var array<string, string> */
    private array $versions = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(AccessControlDatabaseSeeder::class);
        config(['inside.features.subscription_changes' => true]);
    }

    public function test_the_gate_keeps_package_changes_unreachable(): void
    {
        config(['inside.features.subscription_changes' => false]);
        [$owner] = $this->verifiedOffice();
        $this->actingAsCustomer($owner);

        $this->getJson('/api/v1/mobile/subscriptions/change-quote?package_version_id='.fake()->uuid())->assertNotFound();
        $this->postJson('/api/v1/mobile/subscriptions/scheduled-change', ['package_version_id' => fake()->uuid()])->assertNotFound();
        $this->deleteJson('/api/v1/mobile/subscriptions/scheduled-change')->assertNotFound();
    }

    public function test_the_quote_matches_the_package_screen(): void
    {
        [$owner] = $this->officeOnProfessional();
        $this->usdToSypRate('13000');
        $this->travel(23)->days();
        $this->actingAsCustomer($owner);

        // Upgrade: (99 − 59) × 7 ÷ 30 = 9.33 USD, × 13,000 = 121,290 SYP, effective now.
        $upgrade = $this->quoteFor('elite')->assertOk()
            ->assertJsonPath('data.quote.kind', 'upgrade')
            ->assertJsonPath('data.quote.remaining_days', 7)
            ->assertJsonPath('data.quote.period_days', 30)
            ->assertJsonPath('data.quote.amount', ['amount' => '9.33', 'currency' => 'USD'])
            ->assertJsonPath('data.quote.gateway_amount.amount', '121290')
            ->assertJsonPath('data.quote.gateway_amount.currency', 'SYP')
            ->assertJsonPath('data.quote.gateway_amount.rate', '13000')
            ->assertJsonPath('data.quote.current.price', ['amount' => '59.00', 'currency' => 'USD'])
            ->assertJsonPath('data.quote.target.price', ['amount' => '99.00', 'currency' => 'USD'])
            ->assertJsonPath('data.quote.listing_limit_after', 60)
            ->assertJsonPath('data.quote.payment_required', true);
        $this->assertEqualsWithDelta(now()->getTimestamp(), strtotime((string) $upgrade->json('data.quote.effective_at')), 5);

        // Renewal of the same package: its price, starting when the period ends.
        $endsAt = $this->getJson('/api/v1/mobile/subscriptions/me')->json('data.subscription.ends_at');
        $this->quoteFor('professional')->assertOk()
            ->assertJsonPath('data.quote.kind', 'renewal')
            ->assertJsonPath('data.quote.amount', ['amount' => '59.00', 'currency' => 'USD'])
            ->assertJsonPath('data.quote.gateway_amount.amount', '767000')
            ->assertJsonPath('data.quote.effective_at', $endsAt);

        // Downgrade: nothing to pay now; the lower limit applies from renewal.
        $this->quoteFor('basic')->assertOk()
            ->assertJsonPath('data.quote.kind', 'downgrade')
            ->assertJsonPath('data.quote.amount', null)
            ->assertJsonPath('data.quote.gateway_amount', null)
            ->assertJsonPath('data.quote.payment_required', false)
            ->assertJsonPath('data.quote.listing_limit_after', 10)
            ->assertJsonPath('data.quote.effective_at', $endsAt);

        // Server-owned fields cannot be sent; an unknown version is refused.
        $this->getJson('/api/v1/mobile/subscriptions/change-quote?package_version_id='.$this->versions['elite'].'&amount=1')
            ->assertUnprocessable()->assertJsonStructure(['error' => ['details' => ['amount']]]);
        $this->getJson('/api/v1/mobile/subscriptions/change-quote?package_version_id='.fake()->uuid())
            ->assertUnprocessable()->assertJsonPath('error.code', 'PACKAGE_VERSION_NOT_PUBLISHED');
    }

    public function test_a_quote_without_a_subscription_or_a_rate_and_prices_only_in_dollars(): void
    {
        $this->signInAdmin();
        $this->publishPackages();
        // BR-31: packages and fixed discounts are priced in dollars only.
        $this->postJson('/api/v1/admin/packages/'.$this->createPackage('local').'/versions', $this->versionPayload(['price_amount' => '500000', 'price_currency' => 'SYP']))
            ->assertUnprocessable()->assertJsonValidationErrors(['price_currency'], 'error.details');
        [$owner, $organization] = $this->verifiedOffice();
        $this->postJson('/api/v1/admin/discounts', [
            'organization_id' => $organization->id, 'package_version_id' => $this->versions['basic'],
            'discount_type' => 'fixed_amount', 'amount' => '5000', 'amount_currency' => 'SYP',
            'valid_from' => now()->subDay()->toISOString(), 'valid_until' => now()->addMonth()->toISOString(),
        ])->assertUnprocessable()->assertJsonValidationErrors(['amount_currency'], 'error.details');
        $this->actingAsCustomer($owner);

        // No subscription yet: the full price, and no gateway figure without a rate.
        $this->quoteFor('basic')->assertOk()
            ->assertJsonPath('data.quote.kind', 'new')
            ->assertJsonPath('data.quote.current', null)
            ->assertJsonPath('data.quote.amount', ['amount' => '29.00', 'currency' => 'USD'])
            ->assertJsonPath('data.quote.discount', null)
            ->assertJsonPath('data.quote.gateway_amount', null);

        // A customer without an office has nothing to change.
        $this->actingAsCustomer(User::factory()->create());
        $this->quoteFor('basic')->assertNotFound();
    }

    public function test_the_quote_takes_off_the_office_special_discount_but_never_from_an_upgrade(): void
    {
        [$owner, $organization] = $this->officeOnProfessional();
        $this->usdToSypRate('13000');
        foreach (['professional', 'elite'] as $package) {
            $this->postJson('/api/v1/admin/discounts', [
                'organization_id' => $organization->id, 'package_version_id' => $this->versions[$package],
                'discount_type' => 'percentage', 'percentage' => '15.00',
                'valid_from' => now()->subDay()->toISOString(), 'valid_until' => now()->addMonth()->toISOString(),
            ])->assertCreated();
        }
        $this->actingAsCustomer($owner);

        // Renewal: 59 − 15% = 50.15 USD, × 13,000 = 651,950 SYP, what the checkout charges.
        $this->quoteFor('professional')->assertOk()
            ->assertJsonPath('data.quote.kind', 'renewal')
            ->assertJsonPath('data.quote.target.price', ['amount' => '59.00', 'currency' => 'USD'])
            ->assertJsonPath('data.quote.discount.discount_type', 'percentage')
            ->assertJsonPath('data.quote.discount.percentage', '15.00')
            ->assertJsonPath('data.quote.discount.amount', ['amount' => '8.85', 'currency' => 'USD'])
            ->assertJsonPath('data.quote.discount.max_uses', 1)
            ->assertJsonPath('data.quote.discount.uses_remaining', 1)
            ->assertJsonPath('data.quote.amount', ['amount' => '50.15', 'currency' => 'USD'])
            ->assertJsonPath('data.quote.gateway_amount.amount', '651950')
            ->assertJsonPath('data.quote.payment_required', true);

        // An upgrade pays the price difference without the offer.
        $this->quoteFor('elite')->assertOk()
            ->assertJsonPath('data.quote.kind', 'upgrade')
            ->assertJsonPath('data.quote.discount', null);
    }

    public function test_paying_for_the_package_of_a_pending_downgrade_is_its_renewal(): void
    {
        [$owner] = $this->officeOnProfessional();
        $this->actingAsCustomer($owner);
        $endsAt = $this->getJson('/api/v1/mobile/subscriptions/me')->json('data.subscription.ends_at');
        $this->postJson('/api/v1/mobile/subscriptions/scheduled-change', ['package_version_id' => $this->versions['basic']])->assertCreated();

        $this->quoteFor('basic')->assertOk()
            ->assertJsonPath('data.quote.kind', 'renewal')
            ->assertJsonPath('data.quote.amount', ['amount' => '29.00', 'currency' => 'USD'])
            ->assertJsonPath('data.quote.payment_required', true)
            ->assertJsonPath('data.quote.listing_limit_after', 10)
            ->assertJsonPath('data.quote.effective_at', $endsAt);
        // Asking for the same downgrade again still replaces it.
        $this->postJson('/api/v1/mobile/subscriptions/scheduled-change', ['package_version_id' => $this->versions['basic']])->assertCreated();
    }

    public function test_an_office_that_renewed_keeps_its_package_and_hears_nothing_about_expiry(): void
    {
        [$owner, $organization] = $this->officeOnProfessional();
        $current = Subscription::query()->where('organization_id', $organization->id)->firstOrFail();
        $renewal = app(SubscriptionLifecycle::class)->renewPaid($current, SubscriptionPackageVersion::query()->findOrFail($this->versions['professional']), 'payment-1');
        $this->actingAsCustomer($owner);

        // The running period comes first; the paid renewal is next.
        $this->getJson('/api/v1/mobile/subscriptions/me')->assertOk()
            ->assertJsonPath('data.subscription.id', $current->id)
            ->assertJsonPath('data.next_subscription.id', $renewal->id)
            ->assertJsonPath('data.next_subscription.status', 'scheduled');

        $this->travel(25)->days();
        Artisan::call('subscriptions:process-lifecycle');
        $this->travel(5)->days();
        $this->travel(1)->minutes();
        // Between the end and the next hourly run the renewal already counts.
        $this->getJson('/api/v1/mobile/subscriptions/me')->assertOk()
            ->assertJsonPath('data.subscription.id', $renewal->id)
            ->assertJsonPath('data.subscription.status', 'active')
            ->assertJsonPath('data.next_subscription', null);
        Artisan::call('subscriptions:process-lifecycle');

        $this->assertSame(0, InboxNotification::query()->where('recipient_id', $owner->id)
            ->whereIn('type', ['subscription.expiring_seven_days', 'subscription.expiring_one_day', 'subscription.expired'])->count());
        $this->assertSame(Subscription::STATUS_EXPIRED, $current->fresh()?->status);
    }

    public function test_an_office_schedules_and_cancels_a_downgrade_for_renewal(): void
    {
        [$owner] = $this->officeOnProfessional();
        $this->actingAsCustomer($owner);
        $endsAt = $this->getJson('/api/v1/mobile/subscriptions/me')->assertOk()
            ->assertJsonPath('data.subscription.scheduled_change', null)
            ->json('data.subscription.ends_at');

        // Only a cheaper package waits for renewal.
        $this->postJson('/api/v1/mobile/subscriptions/scheduled-change', ['package_version_id' => $this->versions['elite']])
            ->assertUnprocessable()->assertJsonPath('error.code', 'PACKAGE_CHANGE_NOT_DOWNGRADE');
        $this->postJson('/api/v1/mobile/subscriptions/scheduled-change', ['package_version_id' => $this->versions['professional']])
            ->assertUnprocessable()->assertJsonPath('error.code', 'PACKAGE_CHANGE_NOT_DOWNGRADE');

        $this->postJson('/api/v1/mobile/subscriptions/scheduled-change', ['package_version_id' => $this->versions['basic']])->assertCreated()
            ->assertJsonPath('data.subscription.package.name_en', 'Professional')
            ->assertJsonPath('data.subscription.counters.listing_limit', 25)
            ->assertJsonPath('data.subscription.scheduled_change.kind', 'downgrade')
            ->assertJsonPath('data.subscription.scheduled_change.package_version_id', $this->versions['basic'])
            ->assertJsonPath('data.subscription.scheduled_change.name_en', 'Basic')
            ->assertJsonPath('data.subscription.scheduled_change.listing_limit', 10)
            ->assertJsonPath('data.subscription.scheduled_change.effective_at', $endsAt);

        // A second request replaces the first, so one stays pending.
        $this->postJson('/api/v1/mobile/subscriptions/scheduled-change', ['package_version_id' => $this->versions['basic']])->assertCreated();
        $this->assertSame(1, SubscriptionScheduledChange::query()->where('status', SubscriptionScheduledChange::STATUS_PENDING)->count());
        $this->assertSame(1, SubscriptionScheduledChange::query()->where('status', SubscriptionScheduledChange::STATUS_CANCELLED)->count());
        $this->getJson('/api/v1/mobile/subscriptions/me')->assertJsonPath('data.subscription.scheduled_change.name_en', 'Basic');
        $this->assertDatabaseHas('audit_logs', ['event_type' => 'subscription.downgrade_scheduled']);

        $this->deleteJson('/api/v1/mobile/subscriptions/scheduled-change')->assertOk()
            ->assertJsonPath('data.subscription.scheduled_change', null);
        $this->deleteJson('/api/v1/mobile/subscriptions/scheduled-change')
            ->assertNotFound()->assertJsonPath('error.code', 'SCHEDULED_CHANGE_NOT_FOUND');
        $this->assertDatabaseHas('audit_logs', ['event_type' => 'subscription.downgrade_cancelled']);
    }

    public function test_staff_see_the_subscription_timeline_and_cancel_a_scheduled_downgrade(): void
    {
        [$owner, $organization] = $this->officeOnProfessional();
        $this->travel(5)->minutes();
        $this->actingAsCustomer($owner);
        $subscriptionId = $this->postJson('/api/v1/mobile/subscriptions/scheduled-change', ['package_version_id' => $this->versions['basic']])
            ->assertCreated()->json('data.subscription.id');
        $path = '/api/v1/admin/subscriptions/'.$subscriptionId;

        $this->signInAdmin();
        $this->getJson($path)->assertOk()
            ->assertJsonPath('data.subscription.scheduled_change.name_en', 'Basic')
            ->assertJsonPath('data.organization.id', $organization->id)
            ->assertJsonPath('data.events.0.event', 'subscription.downgrade_scheduled')
            ->assertJsonPath('data.events.0.actor_type', 'customer')
            ->assertJsonPath('data.events.0.actor_id', $owner->id)
            ->assertJsonPath('data.events.1.event', 'subscription.activated_manually');

        $this->travel(5)->minutes();
        $this->deleteJson($path.'/scheduled-change')->assertUnprocessable();
        $this->deleteJson($path.'/scheduled-change', ['reason' => 'The office asked by phone'])->assertOk()
            ->assertJsonPath('data.subscription.scheduled_change', null);
        $this->deleteJson($path.'/scheduled-change', ['reason' => 'Again'])
            ->assertNotFound()->assertJsonPath('error.code', 'SCHEDULED_CHANGE_NOT_FOUND');
        $this->getJson($path)->assertOk()
            ->assertJsonPath('data.events.0.event', 'subscription.downgrade_cancelled')
            ->assertJsonPath('data.events.0.actor_type', 'staff');
        $this->assertDatabaseHas('audit_logs', ['event_type' => 'subscription.downgrade_cancelled', 'actor_type' => (new StaffUser)->getMorphClass()]);

        config(['inside.features.subscription_changes' => false]);
        $this->deleteJson($path.'/scheduled-change', ['reason' => 'Gate closed'])->assertNotFound();
        $this->getJson($path)->assertOk();
    }

    public function test_a_downgrade_left_pending_is_not_shown_once_the_package_ends(): void
    {
        [$owner] = $this->officeOnProfessional();
        $this->actingAsCustomer($owner);
        $this->postJson('/api/v1/mobile/subscriptions/scheduled-change', ['package_version_id' => $this->versions['basic']])->assertCreated();

        $this->travelTo(now()->addDays(31));
        Artisan::call('subscriptions:process-lifecycle');

        $this->actingAsCustomer($owner);
        $this->getJson('/api/v1/mobile/subscriptions/me')->assertOk()
            ->assertJsonPath('data.subscription.status', 'expired')
            ->assertJsonPath('data.subscription.scheduled_change', null);
    }

    public function test_an_office_without_a_running_package_cannot_schedule_a_downgrade(): void
    {
        $this->signInAdmin();
        $this->publishPackages();
        [$owner] = $this->verifiedOffice();
        $this->actingAsCustomer($owner);

        $this->postJson('/api/v1/mobile/subscriptions/scheduled-change', ['package_version_id' => $this->versions['basic']])
            ->assertConflict()->assertJsonPath('error.code', 'SUBSCRIPTION_NOT_ACTIVE');
        $this->deleteJson('/api/v1/mobile/subscriptions/scheduled-change')
            ->assertNotFound()->assertJsonPath('error.code', 'SCHEDULED_CHANGE_NOT_FOUND');
    }

    public function test_expiry_notices_say_whether_the_package_is_a_trial(): void
    {
        $this->signInAdmin();
        $trialVersion = $this->publishedVersion(['trial_available' => true]);
        [$owner] = $this->verifiedOffice();
        $this->actingAsCustomer($owner);
        $this->postJson('/api/v1/mobile/subscriptions/trial', ['package_version_id' => $trialVersion])->assertCreated();

        $this->travelTo(now()->addMonth()->subDays(5));
        Artisan::call('subscriptions:process-lifecycle');

        $notice = InboxNotification::query()->where('recipient_id', $owner->id)->where('type', 'subscription.expiring_seven_days')->firstOrFail();
        $this->assertTrue($notice->data['is_trial']);
        // The approved notification screen: «تنتهي تجربة المكتب خلال 7 أيام».
        $this->assertSame('تنتهي تجربة المكتب خلال 7 أيام', $notice->title_ar);
        $this->assertSame('Your office trial ends in 7 days', $notice->title_en);
        $this->assertStringContainsString('اشترك في باقة', $notice->body_ar);
    }

    public function test_an_office_without_a_registration_number_gets_one_trial_per_owner_account(): void
    {
        $this->signInAdmin();
        $trialVersion = $this->publishedVersion(['trial_available' => true]);
        [$owner, $organization] = $this->verifiedOffice();
        $organization->forceFill(['commercial_registration_number' => null, 'commercial_registration_hash' => null])->save();
        [$otherOwner, $otherOrganization] = $this->verifiedOffice('CR 200');
        $otherOrganization->forceFill(['commercial_registration_number' => null, 'commercial_registration_hash' => null])->save();

        $this->actingAsCustomer($owner);
        $this->postJson('/api/v1/mobile/subscriptions/trial', ['package_version_id' => $trialVersion])->assertCreated();
        $this->assertDatabaseHas('subscription_trial_eligibilities', [
            'owner_user_id' => $owner->id, 'organization_id' => $organization->id, 'commercial_registration_hash' => null,
        ]);
        Subscription::query()->where('organization_id', $organization->id)->update(['status' => Subscription::STATUS_EXPIRED]);
        $this->postJson('/api/v1/mobile/subscriptions/trial', ['package_version_id' => $trialVersion])
            ->assertStatus(409)->assertJsonPath('error.code', 'TRIAL_ALREADY_CLAIMED');

        // Another owner without a number is a different account, so a different trial.
        $this->actingAsCustomer($otherOwner);
        $this->postJson('/api/v1/mobile/subscriptions/trial', ['package_version_id' => $trialVersion])->assertCreated();
        $this->assertDatabaseCount('subscription_trial_eligibilities', 2);
    }

    /** @return array{0: User, 1: Organization} */
    private function officeOnProfessional(): array
    {
        $this->signInAdmin();
        $this->publishPackages();
        [$owner, $organization] = $this->verifiedOffice();
        $this->activate($organization, $this->versions['professional']);

        return [$owner, $organization];
    }

    /** The three packages of the approved package screen. */
    private function publishPackages(): void
    {
        $this->versions['basic'] = $this->publishVersionFor($this->createPackage('basic'), ['name_en' => 'Basic', 'price_amount' => '29', 'listing_limit' => 10]);
        $this->versions['professional'] = $this->publishVersionFor($this->createPackage('professional'), ['name_en' => 'Professional', 'price_amount' => '59', 'listing_limit' => 25]);
        $this->versions['elite'] = $this->publishVersionFor($this->createPackage('elite'), ['name_en' => 'Elite', 'price_amount' => '99', 'listing_limit' => 60]);
    }

    private function activate(Organization $organization, string $versionId): void
    {
        $this->signInAdmin();
        $this->postJson('/api/v1/admin/subscriptions/manual-activation', [
            'organization_id' => $organization->id, 'package_version_id' => $versionId, 'duration_days' => 30, 'reason' => 'Pilot office onboarding',
        ])->assertCreated();
    }

    private function usdToSypRate(string $rate): void
    {
        ExchangeRate::query()->create([
            'base_currency' => 'USD', 'quote_currency' => 'SYP', 'rate' => $rate,
            'effective_at' => now()->subDay(), 'created_by' => StaffUser::factory()->create()->id, 'reason' => 'Daily rate',
        ]);
    }

    /** @return TestResponse<Response> */
    private function quoteFor(string $package): TestResponse
    {
        return $this->getJson('/api/v1/mobile/subscriptions/change-quote?package_version_id='.$this->versions[$package]);
    }
}
