<?php

namespace Modules\Payments\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\AccessControl\Database\Seeders\AccessControlDatabaseSeeder;
use Modules\Identity\Infrastructure\Persistence\Models\User;
use Modules\Notifications\Infrastructure\Persistence\Models\InboxNotification;
use Modules\Payments\Infrastructure\Persistence\Models\Payment;
use Modules\Subscriptions\Infrastructure\Persistence\Models\Subscription;
use Modules\Subscriptions\Tests\Feature\SubscriptionTestHelpers;
use Tests\TestCase;

/**
 * UC-26 / FR-OFC-07 / FR-PAY-01..04 (D2): an office buys, renews and upgrades
 * its package online. Nothing is activated before the gateway confirms; a
 * confirmed payment gets one receipt and one account transaction; a repeated
 * confirmation changes nothing.
 */
class PackagePaymentTest extends TestCase
{
    use PaymentTestHelpers;
    use RefreshDatabase;
    use SubscriptionTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(AccessControlDatabaseSeeder::class);
    }

    public function test_payment_routes_stay_closed_until_the_d2_gate_opens(): void
    {
        [$owner] = $this->verifiedOffice();
        $this->actingAsCustomer($owner);

        $this->getJson('/api/v1/mobile/payments/methods')->assertNotFound();
        $this->postJson('/api/v1/mobile/payments/subscription-checkout', [])->assertNotFound();
        $this->withoutToken();
        $this->postJson('/api/v1/payments/callbacks/sham_cash', [])->assertNotFound();
        $this->signInAdmin();
        $this->getJson('/api/v1/admin/payments')->assertNotFound();
    }

    public function test_without_a_gateway_driver_checkout_refuses_and_records_nothing(): void
    {
        $this->openPayments(withFakeGateway: false);
        $this->usdRate();
        $this->signInAdmin();
        $versionId = $this->publishedVersion(['price_amount' => '50.0000']);
        [$owner] = $this->verifiedOffice();
        $this->actingAsCustomer($owner);

        $this->getJson('/api/v1/mobile/payments/methods')->assertOk()
            ->assertJsonPath('data.items.0.method', 'sham_cash')
            ->assertJsonPath('data.items.0.enabled', true)
            ->assertJsonPath('data.items.0.available', false)
            // A method that is switched off is listed greyed out («غير مفعّلة حالياً»).
            ->assertJsonPath('data.items.1.method', 'paymera')
            ->assertJsonPath('data.items.1.enabled', false)
            ->assertJsonPath('data.items.1.available', false)
            ->assertJsonCount(2, 'data.items');
        $this->postJson('/api/v1/mobile/payments/subscription-checkout', ['package_version_id' => $versionId, 'method' => 'sham_cash'])
            ->assertStatus(503)->assertJsonPath('error.code', 'PAYMENT_GATEWAY_UNAVAILABLE');
        $this->postJson('/api/v1/mobile/payments/subscription-checkout', ['package_version_id' => $versionId, 'method' => 'paymera'])
            ->assertUnprocessable()->assertJsonPath('error.code', 'PAYMENT_METHOD_NOT_ENABLED');
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_a_new_package_is_activated_only_after_the_gateway_confirms(): void
    {
        $this->openPayments();
        $this->usdRate('13000');
        $this->signInAdmin();
        $versionId = $this->publishedVersion(['price_amount' => '49.9900', 'duration_days' => 30, 'listing_limit' => 25]);
        [$owner, $organization] = $this->verifiedOffice();
        $this->actingAsCustomer($owner);

        $checkout = $this->postJson('/api/v1/mobile/payments/subscription-checkout', ['package_version_id' => $versionId, 'method' => 'sham_cash'])
            ->assertCreated()
            ->assertJsonPath('data.payment.status', 'pending')
            ->assertJsonPath('data.payment.purpose', 'subscription_new')
            ->assertJsonPath('data.payment.price.amount', '49.9900')
            ->assertJsonPath('data.payment.gateway_amount.amount', '649870.00')
            ->assertJsonPath('data.payment.gateway_amount.currency', 'SYP')
            ->assertJsonPath('data.payment.receipt', null);
        $this->assertStringStartsWith('https://pay.test/sham_cash/PAY-', (string) $checkout->json('data.payment.checkout_url'));
        $payment = Payment::query()->findOrFail($checkout->json('data.payment.id'));
        $this->assertSame(0, Subscription::query()->where('organization_id', $organization->id)->count());

        // A second tap while the first checkout is open points back to it.
        $this->postJson('/api/v1/mobile/payments/subscription-checkout', ['package_version_id' => $versionId, 'method' => 'sham_cash'])
            ->assertConflict()->assertJsonPath('error.code', 'PAYMENT_ALREADY_PENDING')
            ->assertJsonPath('error.details.payment_id', $payment->id);

        $this->gatewayCallback($payment, 'succeeded')->assertOk()->assertJsonPath('data.outcome', 'succeeded');
        $subscription = Subscription::query()->where('organization_id', $organization->id)->sole();
        $this->assertSame('active', $subscription->status);
        $this->assertSame('paid', $subscription->origin);
        $this->assertSame(25, $subscription->listing_limit);

        $this->actingAsCustomer($owner);
        $this->getJson('/api/v1/mobile/payments/'.$payment->id)->assertOk()
            ->assertJsonPath('data.payment.status', 'succeeded')
            ->assertJsonPath('data.payment.fulfilled', true)
            ->assertJsonPath('data.payment.checkout_url', null)
            ->assertJsonPath('data.payment.receipt.number', 'RCP-'.now()->format('Y').'-000001');
        $this->getJson('/api/v1/mobile/payments/'.$payment->id.'/receipt')->assertOk()
            ->assertJsonPath('data.receipt.price_usd', '49.9900')
            ->assertJsonPath('data.receipt.exchange_rate', '13000')
            ->assertJsonPath('data.receipt.amount_collected', ['amount' => '649870.00', 'currency' => 'SYP'])
            ->assertJsonPath('data.receipt.gateway_reference', $payment->gateway_reference);
        $this->assertDatabaseHas('account_transactions', ['payment_id' => $payment->id, 'organization_id' => $organization->id, 'type' => 'payment']);
        $this->assertSame(1, InboxNotification::query()->where('recipient_id', $owner->id)->where('type', 'payment.succeeded')->count());
        $this->assertDatabaseHas('payments', ['id' => $payment->id, 'reconciliation_status' => 'matched']);

        // UC-26 ر2: a repeated confirmation is logged once more and changes nothing.
        $this->gatewayCallback($payment, 'succeeded')->assertOk()->assertJsonPath('data.outcome', 'duplicate');
        $this->assertSame(1, Subscription::query()->where('organization_id', $organization->id)->count());
        $this->assertDatabaseCount('payment_receipts', 1);
        $this->assertSame(2, DB::table('payment_gateway_events')->where('payment_id', $payment->id)->count());
    }

    public function test_a_special_discount_lowers_the_price_and_is_redeemed_once_paid(): void
    {
        $this->openPayments();
        $this->usdRate('10000');
        $this->signInAdmin();
        $versionId = $this->publishedVersion(['price_amount' => '100.0000']);
        [$owner, $organization] = $this->verifiedOffice();
        $discountId = $this->postJson('/api/v1/admin/discounts', [
            'organization_id' => $organization->id, 'package_version_id' => $versionId,
            'discount_type' => 'percentage', 'percentage' => '20.00', 'max_uses' => 1,
            'valid_from' => now()->subDay()->toISOString(), 'valid_until' => now()->addMonth()->toISOString(),
        ])->assertCreated()->json('data.special_discount.id');

        $this->actingAsCustomer($owner);
        $payment = Payment::query()->findOrFail($this->postJson('/api/v1/mobile/payments/subscription-checkout', ['package_version_id' => $versionId, 'method' => 'sham_cash'])
            ->assertCreated()
            ->assertJsonPath('data.payment.price', ['price' => '100.0000', 'discount' => '20.0000', 'amount' => '80.0000', 'currency' => 'USD'])
            ->assertJsonPath('data.payment.gateway_amount.amount', '800000.00')
            ->json('data.payment.id'));

        $this->gatewayCallback($payment, 'succeeded')->assertOk();
        $this->assertDatabaseHas('subscription_special_discounts', ['id' => $discountId, 'used_count' => 1]);
        $this->assertDatabaseHas('payment_receipts', ['payment_id' => $payment->id, 'discount_usd' => '20.0000']);
    }

    public function test_a_renewal_is_the_next_period_and_an_upgrade_applies_at_once(): void
    {
        $this->openPayments();
        $this->usdRate('10000');
        $this->signInAdmin();
        $basic = $this->publishVersionFor($this->createPackage('basic'), ['name_en' => 'Basic', 'price_amount' => '30', 'duration_days' => 30, 'listing_limit' => 10]);
        $elite = $this->publishVersionFor($this->createPackage('elite'), ['name_en' => 'Elite', 'price_amount' => '90', 'duration_days' => 30, 'listing_limit' => 60]);
        [$owner, $organization] = $this->verifiedOffice();
        $this->postJson('/api/v1/admin/subscriptions/manual-activation', [
            'organization_id' => $organization->id, 'package_version_id' => $basic, 'duration_days' => 30, 'reason' => 'Pilot office',
        ])->assertCreated();
        $current = Subscription::query()->where('organization_id', $organization->id)->sole();

        $this->actingAsCustomer($owner);
        $renewal = Payment::query()->findOrFail($this->postJson('/api/v1/mobile/payments/subscription-checkout', ['package_version_id' => $basic, 'method' => 'sham_cash'])
            ->assertCreated()->assertJsonPath('data.payment.purpose', 'subscription_renewal')
            ->assertJsonPath('data.payment.price.amount', '30.0000')->json('data.payment.id'));
        $this->gatewayCallback($renewal, 'succeeded')->assertOk();
        $next = Subscription::query()->where('organization_id', $organization->id)->where('status', 'scheduled')->sole();
        $this->assertTrue($next->starts_at->equalTo($current->ends_at));
        $this->assertTrue($next->ends_at->equalTo($current->ends_at->addDays(30)));

        $this->actingAsCustomer($owner);
        $this->postJson('/api/v1/mobile/payments/subscription-checkout', ['package_version_id' => $basic, 'method' => 'sham_cash'])
            ->assertConflict()->assertJsonPath('error.code', 'RENEWAL_ALREADY_SCHEDULED');

        // BR-30: the upgrade costs the price difference for the remaining days and applies now.
        $upgrade = Payment::query()->findOrFail($this->postJson('/api/v1/mobile/payments/subscription-checkout', ['package_version_id' => $elite, 'method' => 'sham_cash'])
            ->assertCreated()->assertJsonPath('data.payment.purpose', 'subscription_upgrade')
            ->assertJsonPath('data.payment.price.amount', '60.0000')->json('data.payment.id'));
        $this->gatewayCallback($upgrade, 'succeeded')->assertOk();
        $current->refresh();
        $this->assertSame($elite, $current->package_version_id);
        $this->assertSame(60, $current->listing_limit);
        $this->assertTrue($current->ends_at->equalTo($next->starts_at));
        $this->assertDatabaseHas('subscription_events', ['subscription_id' => $current->id, 'event' => 'subscription.upgraded_by_payment']);

        // A lower package is scheduled for renewal without payment (BR-30).
        $this->actingAsCustomer($owner);
        $this->postJson('/api/v1/mobile/payments/subscription-checkout', ['package_version_id' => $basic, 'method' => 'sham_cash'])
            ->assertUnprocessable()->assertJsonPath('error.code', 'PACKAGE_CHANGE_NOT_PAYABLE');
    }

    public function test_a_failed_or_cancelled_checkout_activates_nothing(): void
    {
        $this->openPayments();
        $this->usdRate();
        $this->signInAdmin();
        $versionId = $this->publishedVersion();
        [$owner, $organization] = $this->verifiedOffice();
        $this->actingAsCustomer($owner);
        $payment = Payment::query()->findOrFail($this->postJson('/api/v1/mobile/payments/subscription-checkout', ['package_version_id' => $versionId, 'method' => 'sham_cash'])->json('data.payment.id'));

        $this->gatewayCallback($payment, 'failed')->assertOk()->assertJsonPath('data.outcome', 'failed');
        $this->assertDatabaseHas('payments', ['id' => $payment->id, 'status' => 'failed', 'failure_reason' => 'card_declined']);
        $this->assertSame(0, Subscription::query()->where('organization_id', $organization->id)->count());
        $this->assertSame(1, InboxNotification::query()->where('recipient_id', $owner->id)->where('type', 'payment.failed')->count());

        $this->actingAsCustomer($owner);
        $this->getJson('/api/v1/mobile/payments/'.$payment->id.'/receipt')->assertNotFound();
        $second = $this->postJson('/api/v1/mobile/payments/subscription-checkout', ['package_version_id' => $versionId, 'method' => 'sham_cash'])->assertCreated()->json('data.payment.id');
        $this->postJson('/api/v1/mobile/payments/'.$second.'/cancel')->assertOk()->assertJsonPath('data.payment.status', 'cancelled');
        $this->postJson('/api/v1/mobile/payments/'.$second.'/cancel')->assertConflict()->assertJsonPath('error.code', 'PAYMENT_NOT_PENDING');

        // A forged callback changes nothing.
        $this->withoutToken();
        $this->postJson('/api/v1/payments/callbacks/sham_cash', ['reference' => $payment->gateway_reference, 'status' => 'succeeded', 'amount' => '1', 'signature' => 'forged'])
            ->assertStatus(400)->assertJsonPath('error.code', 'PAYMENT_CALLBACK_INVALID');
        $this->assertSame(0, Subscription::query()->where('organization_id', $organization->id)->count());
    }

    public function test_checkout_needs_a_verified_office_and_an_exchange_rate(): void
    {
        $this->openPayments();
        $this->signInAdmin();
        $versionId = $this->publishedVersion();
        [$owner] = $this->verifiedOffice();
        $this->actingAsCustomer($owner);

        $this->postJson('/api/v1/mobile/payments/subscription-checkout', ['package_version_id' => $versionId, 'method' => 'sham_cash'])
            ->assertUnprocessable()->assertJsonPath('error.code', 'EXCHANGE_RATE_MISSING');

        $this->actingAsCustomer(User::factory()->create());
        $this->usdRate();
        $this->postJson('/api/v1/mobile/payments/subscription-checkout', ['package_version_id' => $versionId, 'method' => 'sham_cash'])
            ->assertForbidden()->assertJsonPath('error.code', 'OFFICE_REQUIRED');
        $this->assertDatabaseCount('payments', 0);
    }
}
