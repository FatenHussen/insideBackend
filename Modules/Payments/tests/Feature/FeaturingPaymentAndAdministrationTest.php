<?php

namespace Modules\Payments\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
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
use Modules\Listings\Infrastructure\Persistence\Models\ListingFeaturing;
use Modules\Payments\Infrastructure\Persistence\Models\Payment;
use Modules\Payments\Tests\Support\FakePaymentGateway;
use Tests\TestCase;

/**
 * UC-20 / FR-LST-09 AC-3 (D2): an owner pays to feature a listing at the
 * administration's price; and UC-49 / FR-ADM-13: staff search, export and
 * reconcile payments, read account transactions and set featuring prices.
 */
class FeaturingPaymentAndAdministrationTest extends TestCase
{
    use PaymentTestHelpers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(AccessControlDatabaseSeeder::class);
        $this->seed(GeographySeeder::class);
        $this->seed(PropertyReferenceSeeder::class);
        $this->openPayments();
        $this->usdRate('12000');
    }

    public function test_an_owner_pays_to_feature_a_listing_at_the_administration_price(): void
    {
        $owner = User::factory()->create();
        $listing = $this->publishedListing($owner);

        $this->actingAsCustomer($owner);
        $this->postJson('/api/v1/mobile/payments/featuring-checkout', ['listing_id' => $listing->id, 'days' => 7, 'method' => 'sham_cash'])
            ->assertUnprocessable()->assertJsonPath('error.code', 'FEATURING_OPTION_UNKNOWN');

        $this->signInStaff('admin');
        $this->putJson('/api/v1/admin/payments/settings', ['featuring_options' => [['days' => 14, 'price_usd' => '18.50'], ['days' => 7, 'price_usd' => '10']]])
            ->assertOk()->assertJsonPath('data.featuring_options', [['days' => 7, 'price_usd' => '10.00'], ['days' => 14, 'price_usd' => '18.50']]);
        $this->assertDatabaseHas('audit_logs', ['event_type' => 'payment.settings_updated']);

        $this->actingAsCustomer($owner);
        $this->getJson('/api/v1/mobile/payments/featuring-options')->assertOk()
            ->assertJsonPath('data.items.0.price', ['amount' => '10.00', 'currency' => 'USD'])
            ->assertJsonPath('data.items.0.gateway_amount.amount', '120000.00');
        $payment = Payment::query()->findOrFail($this->postJson('/api/v1/mobile/payments/featuring-checkout', ['listing_id' => $listing->id, 'days' => 7, 'method' => 'sham_cash'])
            ->assertCreated()->assertJsonPath('data.payment.purpose', 'listing_featuring')
            ->assertJsonPath('data.payment.gateway_amount.amount', '120000.00')->json('data.payment.id'));
        $this->assertNull($listing->refresh()->featured_until);

        $this->gatewayCallback($payment, 'succeeded')->assertOk();
        $featuring = ListingFeaturing::query()->where('payment_id', $payment->id)->sole();
        $this->assertNull($featuring->subscription_id);
        $this->assertTrue($listing->refresh()->isFeatured());
        $this->assertTrue($listing->featured_until->equalTo($featuring->ends_at));
        $this->assertSame(7, (int) round($featuring->starts_at->diffInDays($featuring->ends_at)));

        // Paid days are not refunded, so the publisher cannot cancel them.
        $this->actingAsCustomer($owner);
        $this->deleteJson('/api/v1/mobile/listings/'.$listing->id.'/feature')->assertConflict()->assertJsonPath('error.code', 'FEATURING_PAID_NOT_CANCELLABLE');
        $this->postJson('/api/v1/mobile/payments/featuring-checkout', ['listing_id' => $listing->id, 'days' => 7, 'method' => 'sham_cash'])
            ->assertConflict()->assertJsonPath('error.code', 'LISTING_ALREADY_FEATURED');

        // Nobody else can pay for or read this owner's listing and payment.
        $this->actingAsCustomer(User::factory()->create());
        $this->postJson('/api/v1/mobile/payments/featuring-checkout', ['listing_id' => $listing->id, 'days' => 7, 'method' => 'sham_cash'])->assertNotFound();
        $this->getJson('/api/v1/mobile/payments/'.$payment->id)->assertNotFound();
    }

    public function test_staff_search_export_and_reconcile_payments(): void
    {
        $owner = User::factory()->create();
        $listing = $this->publishedListing($owner);
        $this->signInStaff('admin');
        $this->putJson('/api/v1/admin/payments/settings', ['featuring_options' => [['days' => 7, 'price_usd' => '10']]])->assertOk();
        $this->actingAsCustomer($owner);
        $payment = Payment::query()->findOrFail($this->postJson('/api/v1/mobile/payments/featuring-checkout', ['listing_id' => $listing->id, 'days' => 7, 'method' => 'sham_cash'])->json('data.payment.id'));

        $this->signInStaff('reviewer');
        $this->getJson('/api/v1/admin/payments')->assertForbidden();

        $this->signInStaff('admin');
        $this->getJson('/api/v1/admin/payments?status=pending&method=sham_cash&search='.substr($payment->reference, 0, 10))->assertOk()
            ->assertJsonPath('data.pagination.total', 1)
            ->assertJsonPath('data.items.0.reference', $payment->reference)
            ->assertJsonPath('data.items.0.payer.id', $owner->id)
            ->assertJsonPath('data.items.0.reconciliation_status', 'unmatched');

        // UC-49 A1: the gateway is asked and its answer applied.
        FakePaymentGateway::$statuses[(string) $payment->gateway_reference] = ['status' => 'succeeded', 'amount' => (string) $payment->amount_gateway];
        $this->postJson('/api/v1/admin/payments/'.$payment->id.'/reconcile')->assertOk()
            ->assertJsonPath('data.payment.status', 'succeeded')
            ->assertJsonPath('data.payment.reconciliation_status', 'matched')
            ->assertJsonPath('data.payment.fulfillment.type', 'listing_featuring');
        $this->getJson('/api/v1/admin/payments/'.$payment->id)->assertOk()
            ->assertJsonPath('data.gateway_events.0.source', 'status_query')
            ->assertJsonPath('data.gateway_events.0.outcome', 'succeeded')
            ->assertJsonPath('data.account_transactions.0.amount_usd', '10.0000');
        $this->postJson('/api/v1/admin/payments/'.$payment->id.'/fulfil')->assertConflict()->assertJsonPath('error.code', 'PAYMENT_NOT_FULFILLABLE');

        $this->getJson('/api/v1/admin/account-transactions?payer_user_id='.$owner->id)->assertOk()->assertJsonPath('data.pagination.total', 1);
        $export = $this->get('/api/v1/admin/payments/export?status=succeeded')->assertOk()
            ->assertHeader('X-Export-Row-Count', '1')->assertHeader('X-Export-Truncated', 'false');
        $this->assertStringContainsString($payment->reference, $export->streamedContent());
        $this->assertDatabaseHas('audit_logs', ['event_type' => 'payment.exported']);
    }

    public function test_an_unconfirmed_checkout_expires_and_a_late_success_is_honoured_and_flagged(): void
    {
        $owner = User::factory()->create();
        $listing = $this->publishedListing($owner);
        $this->signInStaff('admin');
        $this->putJson('/api/v1/admin/payments/settings', ['featuring_options' => [['days' => 7, 'price_usd' => '10']]])->assertOk();
        $this->actingAsCustomer($owner);
        $payment = Payment::query()->findOrFail($this->postJson('/api/v1/mobile/payments/featuring-checkout', ['listing_id' => $listing->id, 'days' => 7, 'method' => 'sham_cash'])->json('data.payment.id'));

        $this->travel(25)->minutes();
        Artisan::call('payments:expire-pending');
        $this->assertDatabaseHas('payments', ['id' => $payment->id, 'status' => 'expired', 'failure_reason' => 'not_confirmed_in_time']);
        $this->assertFalse($listing->refresh()->isFeatured());

        // The payer was charged after all: the payment is honoured and flagged for reconciliation.
        $this->gatewayCallback($payment, 'succeeded')->assertOk()->assertJsonPath('data.outcome', 'late_success');
        $this->assertDatabaseHas('payments', ['id' => $payment->id, 'status' => 'succeeded', 'reconciliation_status' => 'mismatch']);
        $this->assertTrue($listing->refresh()->isFeatured());

        $this->signInStaff('admin');
        $this->getJson('/api/v1/admin/payments?needs_attention=1')->assertOk()->assertJsonPath('data.items.0.id', $payment->id);
    }

    private function publishedListing(User $owner): Listing
    {
        $listing = new Listing;
        $listing->forceFill([
            'reference' => 'LST-'.random_int(10000000, 99999999), 'owner_user_id' => $owner->id,
            'publisher_type' => Listing::PUBLISHER_OWNER,
            'property_type_id' => PropertyType::query()->where('code', 'apartment')->valueOrFail('id'),
            'purpose_id' => PropertyPurpose::query()->where('code', 'sale')->valueOrFail('id'),
            'region_id' => Region::query()->valueOrFail('id'),
            'title_ar' => 'شقة للبيع', 'price_amount' => '90000.0000', 'price_currency' => 'USD',
            'area_sqm' => 110, 'status' => Listing::STATUS_PUBLISHED, 'published_at' => now(),
        ])->save();

        return $listing;
    }

    private function actingAsCustomer(User $user): void
    {
        $this->withoutToken();
        $this->app['auth']->forgetGuards();
        Sanctum::actingAs($user, ['customer']);
    }

    private function signInStaff(string $role): void
    {
        $staff = StaffUser::factory()->create(['mfa_confirmed_at' => now()]);
        $staff->assignRole($role);
        $this->withoutToken();
        $this->app['auth']->forgetGuards();
        $this->actingAsStaff($staff);
    }
}
