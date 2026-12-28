<?php

namespace Modules\Payments\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Modules\AccessControl\Database\Seeders\AccessControlDatabaseSeeder;
use Modules\Catalog\Database\Seeders\GeographySeeder;
use Modules\Catalog\Database\Seeders\PropertyReferenceSeeder;
use Modules\Catalog\Infrastructure\Persistence\Models\PropertyPurpose;
use Modules\Catalog\Infrastructure\Persistence\Models\PropertyType;
use Modules\Catalog\Infrastructure\Persistence\Models\Region;
use Modules\Identity\Infrastructure\Persistence\Models\StaffUser;
use Modules\Identity\Infrastructure\Persistence\Models\User;
use Modules\Listings\Infrastructure\Persistence\Models\Listing;
use Modules\Organizations\Infrastructure\Persistence\Models\Organization;
use Modules\Payments\Infrastructure\Persistence\Models\Payment;
use Modules\Subscriptions\Infrastructure\Persistence\Models\SubscriptionPromotion;
use Modules\Subscriptions\Tests\Feature\SubscriptionTestHelpers;
use Tests\TestCase;

/**
 * FR-OFC-09 / UC-28 (D3): an office with a live package buys a promoted
 * placement for its page or one of its listings at the administration's
 * price; it starts only after the gateway confirms and carries the
 * «promoted» tag. A full placement suggests the nearest free start (ر1).
 */
class PromotionPaymentTest extends TestCase
{
    use PaymentTestHelpers;
    use RefreshDatabase;
    use SubscriptionTestHelpers;

    private StaffUser $admin;

    private string $versionId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(AccessControlDatabaseSeeder::class);
        $this->seed(GeographySeeder::class);
        $this->seed(PropertyReferenceSeeder::class);
        $this->openPayments();
        config(['inside.features.paid_promotions' => true]);
        $this->usdRate('10000');

        $this->admin = StaffUser::factory()->create(['mfa_confirmed_at' => now()]);
        $this->admin->assignRole('admin');
        $this->asAdmin();
        $this->versionId = $this->publishedVersion(['price_amount' => '30', 'duration_days' => 30]);
    }

    public function test_promotion_routes_stay_closed_until_the_d3_gate_opens(): void
    {
        config(['inside.features.paid_promotions' => false]);
        [$owner] = $this->subscribedOffice();
        $this->asCustomer($owner);

        $this->getJson('/api/v1/mobile/payments/promotion-options')->assertNotFound();
        $this->getJson('/api/v1/mobile/payments/promotion-quote?placement=home&target_type=organization&days=7')->assertNotFound();
        $this->postJson('/api/v1/mobile/payments/promotion-checkout', [])->assertNotFound();
    }

    public function test_an_office_buys_a_home_promotion_that_starts_after_the_gateway_confirms(): void
    {
        $this->priceOptions(['home' => 1, 'search' => null]);
        [$unsubscribedOwner] = $this->verifiedOffice('CR 900');
        $this->asCustomer($unsubscribedOwner);
        $this->getJson('/api/v1/mobile/payments/promotion-quote?placement=home&target_type=organization&days=7')
            ->assertConflict()->assertJsonPath('error.code', 'ACTIVE_SUBSCRIPTION_REQUIRED');

        [$owner, $organization] = $this->subscribedOffice('CR 901');
        $this->asCustomer($owner);
        $this->getJson('/api/v1/mobile/payments/promotion-options')->assertOk()
            ->assertJsonCount(2, 'data.items')
            ->assertJsonPath('data.items.0.placement', 'home')
            ->assertJsonPath('data.items.0.price_per_day_usd', '3.57')
            ->assertJsonPath('data.items.0.total', ['amount' => '24.99', 'currency' => 'USD'])
            ->assertJsonPath('data.items.0.price', ['amount' => '24.99', 'currency' => 'USD'])
            ->assertJsonPath('data.items.0.gateway_amount.amount', '249900.00');
        $this->getJson('/api/v1/mobile/payments/promotion-quote?placement=home&target_type=organization&days=7')->assertOk()
            ->assertJsonPath('data.quote.target_id', $organization->id)
            ->assertJsonPath('data.quote.available', true)
            ->assertJsonPath('data.quote.price_per_day_usd', '3.57')
            ->assertJsonPath('data.quote.total.amount', '24.99')
            ->assertJsonPath('data.quote.price.amount', '24.99');
        $this->getJson('/api/v1/mobile/payments/promotion-quote?placement=home&target_type=organization&days=3')
            ->assertUnprocessable()->assertJsonPath('error.code', 'PROMOTION_OPTION_UNKNOWN');

        $payment = Payment::query()->findOrFail($this->postJson('/api/v1/mobile/payments/promotion-checkout', [
            'placement' => 'home', 'target_type' => 'organization', 'days' => 7, 'method' => 'sham_cash',
        ])->assertCreated()
            ->assertJsonPath('data.payment.purpose', 'promotion')
            ->assertJsonPath('data.payment.gateway_amount.amount', '249900.00')
            ->assertJsonPath('data.payment.subject.price_per_day_usd', '3.57')
            ->json('data.payment.id'));
        $this->postJson('/api/v1/mobile/payments/promotion-checkout', [
            'placement' => 'home', 'target_type' => 'organization', 'days' => 7, 'method' => 'sham_cash',
        ])->assertConflict()->assertJsonPath('error.code', 'PAYMENT_ALREADY_PENDING');
        $this->assertDatabaseCount('subscription_promotions', 0);

        $this->gatewayCallback($payment, 'succeeded')->assertOk();
        $promotion = SubscriptionPromotion::query()->where('payment_id', $payment->id)->sole();
        $this->assertSame('paid', $promotion->source);
        $this->assertSame($owner->id, $promotion->purchased_by_user_id);
        $this->assertNull($promotion->created_by);
        $this->assertSame(7, (int) round($promotion->starts_at->diffInDays($promotion->ends_at)));
        $this->assertDatabaseHas('audit_logs', ['event_type' => 'promotion.activated_by_payment', 'target_id' => $promotion->id]);
        $this->getJson('/api/v1/public/promotions?placement=home')->assertOk()
            ->assertJsonPath('data.items.0.organization.id', $organization->id)
            ->assertJsonPath('data.items.0.promoted', true);

        // The administration tells bought promotions from manual ones.
        $this->asAdmin();
        $this->getJson('/api/v1/admin/promotions?source=paid&target_type=organization')->assertOk()
            ->assertJsonPath('data.pagination.total', 1)
            ->assertJsonPath('data.items.0.payment_id', $payment->id)
            ->assertJsonPath('data.items.0.purchased_by_user_id', $owner->id)
            ->assertJsonPath('data.items.0.created_by', null);
        $this->getJson('/api/v1/admin/promotions?payment_id='.$payment->id)->assertOk()->assertJsonPath('data.pagination.total', 1);
        $this->getJson('/api/v1/admin/promotions?source=manual')->assertOk()->assertJsonPath('data.pagination.total', 0);

        // UC-28 ر1: the home placement holds one promotion, so a second office is offered its end.
        [$secondOwner] = $this->subscribedOffice('CR 902');
        $this->asCustomer($secondOwner);
        $this->getJson('/api/v1/mobile/payments/promotion-quote?placement=home&target_type=organization&days=7')->assertOk()
            ->assertJsonPath('data.quote.available', false)
            ->assertJsonPath('data.quote.starts_at', $promotion->ends_at->toISOString());
        $this->postJson('/api/v1/mobile/payments/promotion-checkout', [
            'placement' => 'home', 'target_type' => 'organization', 'days' => 7, 'method' => 'sham_cash',
        ])->assertConflict()
            ->assertJsonPath('error.code', 'PROMOTION_SLOT_UNAVAILABLE')
            ->assertJsonPath('error.details.earliest_starts_at', $promotion->ends_at->toISOString());
        $this->postJson('/api/v1/mobile/payments/promotion-checkout', [
            'placement' => 'home', 'target_type' => 'organization', 'days' => 7, 'method' => 'sham_cash',
            'starts_at' => $promotion->ends_at->toISOString(),
        ])->assertCreated();
    }

    public function test_a_listing_promoted_to_the_top_of_search_leads_the_results_with_the_tag(): void
    {
        $this->priceOptions(['home' => null, 'search' => null]);
        [$owner, $organization] = $this->subscribedOffice('CR 910');
        $promotedListing = $this->officeListing($organization, now()->subDays(3));
        $newerListing = $this->officeListing($organization, now());
        [, $otherOffice] = $this->subscribedOffice('CR 911');
        $foreignListing = $this->officeListing($otherOffice, now());

        $this->asCustomer($owner);
        $this->postJson('/api/v1/mobile/payments/promotion-checkout', [
            'placement' => 'search', 'target_type' => 'listing', 'target_id' => $foreignListing->id, 'days' => 7, 'method' => 'sham_cash',
        ])->assertNotFound();
        $this->postJson('/api/v1/mobile/payments/promotion-checkout', [
            'placement' => 'search', 'target_type' => 'listing', 'days' => 7, 'method' => 'sham_cash',
        ])->assertUnprocessable();

        $payment = Payment::query()->findOrFail($this->postJson('/api/v1/mobile/payments/promotion-checkout', [
            'placement' => 'search', 'target_type' => 'listing', 'target_id' => $promotedListing->id, 'days' => 7, 'method' => 'sham_cash',
        ])->assertCreated()->assertJsonPath('data.payment.price.amount', '14.0000')->json('data.payment.id'));
        $this->getJson('/api/v1/public/listings')->assertOk()->assertJsonPath('data.items.0.id', $newerListing->id);

        $this->gatewayCallback($payment, 'succeeded')->assertOk();
        $this->getJson('/api/v1/public/listings')->assertOk()
            ->assertJsonPath('data.items.0.id', $promotedListing->id)
            ->assertJsonPath('data.items.0.is_promoted', true)
            ->assertJsonPath('data.items.1.is_promoted', false);
        $this->getJson('/api/v1/public/listings/home')->assertOk()->assertJsonCount(0, 'data.promoted');

        // A retried fulfilment changes nothing.
        $this->asAdmin();
        $this->postJson('/api/v1/admin/payments/'.$payment->id.'/fulfil')->assertConflict()->assertJsonPath('error.code', 'PAYMENT_NOT_FULFILLABLE');
        $this->assertSame(1, SubscriptionPromotion::query()->where('payment_id', $payment->id)->count());
    }

    /** @param array{home: int|null, search: int|null} $capacity */
    private function priceOptions(array $capacity): void
    {
        $this->asAdmin();
        $this->putJson('/api/v1/admin/payments/settings', [
            'featuring_options' => [],
            'promotion_options' => [
                ['placement' => 'search', 'target_type' => 'listing', 'days' => 7, 'price_per_day_usd' => '2'],
                ['placement' => 'home', 'target_type' => 'organization', 'days' => 7, 'price_per_day_usd' => '3.57'],
                ['placement' => 'home', 'target_type' => 'organization', 'days' => 7, 'price_per_day_usd' => '3.57'],
            ],
            'promotion_capacity' => $capacity,
        ])->assertUnprocessable()->assertJsonStructure(['error' => ['details' => ['promotion_options']]]);

        $this->putJson('/api/v1/admin/payments/settings', [
            'featuring_options' => [],
            'promotion_options' => [
                ['placement' => 'search', 'target_type' => 'listing', 'days' => 7, 'price_per_day_usd' => '2'],
                ['placement' => 'home', 'target_type' => 'organization', 'days' => 7, 'price_per_day_usd' => '3.57'],
            ],
            'promotion_capacity' => $capacity,
        ])->assertOk()
            ->assertJsonPath('data.promotion_options.0', ['placement' => 'home', 'target_type' => 'organization', 'days' => 7, 'price_per_day_usd' => '3.57', 'price_usd' => '24.99'])
            ->assertJsonPath('data.promotion_capacity', $capacity);
    }

    /** @return array{0: User, 1: Organization} */
    private function subscribedOffice(string $registration = 'CR 100'): array
    {
        [$owner, $organization] = $this->verifiedOffice($registration);
        $this->asAdmin();
        $this->postJson('/api/v1/admin/subscriptions/manual-activation', [
            'organization_id' => $organization->id, 'package_version_id' => $this->versionId, 'duration_days' => 30, 'reason' => 'Pilot office',
        ])->assertCreated();

        return [$owner, $organization];
    }

    private function officeListing(Organization $organization, \DateTimeInterface $publishedAt): Listing
    {
        $listing = new Listing;
        $listing->forceFill([
            'reference' => 'LST-'.random_int(10000000, 99999999), 'owner_user_id' => $organization->owner_user_id,
            'organization_id' => $organization->id, 'publisher_type' => Listing::PUBLISHER_OFFICE,
            'property_type_id' => PropertyType::query()->where('code', 'apartment')->valueOrFail('id'),
            'purpose_id' => PropertyPurpose::query()->where('code', 'sale')->valueOrFail('id'),
            'region_id' => Region::query()->valueOrFail('id'),
            'title_ar' => 'شقة مكتب', 'price_amount' => '90000.0000', 'price_currency' => 'USD',
            'area_sqm' => 110, 'status' => Listing::STATUS_PUBLISHED, 'published_at' => $publishedAt,
        ])->save();

        return $listing;
    }

    private function asAdmin(): void
    {
        $this->withoutToken();
        $this->app['auth']->forgetGuards();
        $this->actingAsStaff($this->admin);
    }

    private function asCustomer(User $user): void
    {
        $this->withoutToken();
        $this->app['auth']->forgetGuards();
        Sanctum::actingAs($user, ['customer']);
    }
}
