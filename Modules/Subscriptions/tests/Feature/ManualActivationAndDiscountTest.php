<?php

namespace Modules\Subscriptions\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\AccessControl\Database\Seeders\AccessControlDatabaseSeeder;
use Modules\Audit\Infrastructure\Persistence\Models\AuditLog;
use Modules\Identity\Infrastructure\Persistence\Models\StaffUser;
use Modules\Notifications\Domain\NotificationDates;
use Modules\Notifications\Infrastructure\Persistence\Models\InboxNotification;
use Tests\TestCase;

/**
 * FR-ADM-07 manual activation (package, duration and reason recorded) and
 * FR-ADM-06 special discount offers visible to the targeted office only.
 */
class ManualActivationAndDiscountTest extends TestCase
{
    use RefreshDatabase;
    use SubscriptionTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(AccessControlDatabaseSeeder::class);
    }

    public function test_manual_activation_records_package_duration_and_reason(): void
    {
        $this->signInAdmin();
        $versionId = $this->publishedVersion();
        [$owner, $organization] = $this->verifiedOffice();

        $response = $this->postJson('/api/v1/admin/subscriptions/manual-activation', [
            'organization_id' => $organization->id,
            'package_version_id' => $versionId,
            'duration_days' => 90,
            'reason' => 'Negotiated pilot agreement',
        ])->assertCreated();

        $subscriptionId = $response->json('data.subscription.id');
        $this->assertSame('manual', $response->json('data.subscription.origin'));
        $this->assertSame('active', $response->json('data.subscription.status'));
        $this->assertTrue($response->json('data.subscription.grants_entitlement'));

        $this->assertDatabaseHas('subscriptions', [
            'id' => $subscriptionId,
            'organization_id' => $organization->id,
            'activation_reason' => 'Negotiated pilot agreement',
        ]);
        $this->assertDatabaseHas('subscription_events', ['subscription_id' => $subscriptionId, 'event' => 'subscription.activated_manually']);
        $this->assertDatabaseHas('audit_logs', ['event_type' => 'subscription.activated_manually']);

        // The manual activation did not consume the office's free trial.
        $this->assertDatabaseCount('subscription_trial_eligibilities', 0);

        $this->actingAsCustomer($owner);
        $this->getJson('/api/v1/mobile/subscriptions/me')->assertOk()
            ->assertJsonPath('data.subscription.id', $subscriptionId);
    }

    public function test_manual_activation_requires_a_reason_and_a_duration(): void
    {
        $this->signInAdmin();
        $versionId = $this->publishedVersion();
        [, $organization] = $this->verifiedOffice();

        $base = ['organization_id' => $organization->id, 'package_version_id' => $versionId];
        $this->postJson('/api/v1/admin/subscriptions/manual-activation', $base + ['duration_days' => 30])->assertUnprocessable();
        $this->postJson('/api/v1/admin/subscriptions/manual-activation', $base + ['reason' => 'Agreed'])->assertUnprocessable();
        $this->postJson('/api/v1/admin/subscriptions/manual-activation', $base + ['duration_days' => 0, 'reason' => 'Agreed'])->assertUnprocessable();
        // The client may not dictate the frozen entitlement.
        $this->postJson('/api/v1/admin/subscriptions/manual-activation', $base + ['duration_days' => 30, 'reason' => 'Agreed', 'listing_limit' => 9999])->assertUnprocessable();

        $this->assertDatabaseCount('subscriptions', 0);
    }

    public function test_only_one_live_subscription_exists_per_office_at_a_time(): void
    {
        $this->signInAdmin();
        $versionId = $this->publishedVersion();
        [, $organization] = $this->verifiedOffice();

        $payload = [
            'organization_id' => $organization->id,
            'package_version_id' => $versionId,
            'duration_days' => 30,
            'reason' => 'First activation',
        ];
        $this->postJson('/api/v1/admin/subscriptions/manual-activation', $payload)->assertCreated();
        $this->postJson('/api/v1/admin/subscriptions/manual-activation', $payload)
            ->assertStatus(409)->assertJsonPath('error.code', 'ACTIVE_SUBSCRIPTION_EXISTS');

        $this->assertDatabaseCount('subscriptions', 1);
    }

    public function test_manual_activation_requires_a_published_package_version(): void
    {
        $this->signInAdmin();
        $draftVersionId = $this->postJson('/api/v1/admin/packages/'.$this->createPackage().'/versions', $this->versionPayload())
            ->assertCreated()->json('data.package_version.id');
        [, $organization] = $this->verifiedOffice();

        $this->postJson('/api/v1/admin/subscriptions/manual-activation', [
            'organization_id' => $organization->id,
            'package_version_id' => $draftVersionId,
            'duration_days' => 30,
            'reason' => 'Attempted on a draft',
        ])->assertStatus(422)->assertJsonPath('error.code', 'PACKAGE_VERSION_NOT_PUBLISHED');
    }

    public function test_special_discount_is_visible_only_to_the_targeted_office(): void
    {
        $this->signInAdmin();
        $versionId = $this->publishedVersion();
        [$targetOwner, $targetOrganization] = $this->verifiedOffice('CR 700');
        [$otherOwner] = $this->verifiedOffice('CR 800');

        $this->postJson('/api/v1/admin/discounts', [
            'organization_id' => $targetOrganization->id,
            'package_version_id' => $versionId,
            'discount_type' => 'percentage',
            'percentage' => '15.00',
            'max_uses' => 1,
            'valid_from' => now()->subDay()->toISOString(),
            'valid_until' => now()->addMonth()->toISOString(),
            'note' => 'Negotiated by sales',
        ])->assertCreated()->assertJsonPath('data.special_discount.is_redeemable', true);

        // UC-42 step 4: the office owner hears about the offer.
        $notice = InboxNotification::query()->where('recipient_id', $targetOwner->id)->where('type', 'subscription.special_discount_offered')->sole();
        $this->assertSame('إلك عرض خاص: خصم 15% على باقة '.$notice->data['package_ar'], $notice->title_ar);
        $this->assertSame('ساري لحد '.NotificationDates::dayMonth(now()->addMonth())['ar'], $notice->body_ar);
        $this->assertSame(0, InboxNotification::query()->where('recipient_id', $otherOwner->id)->count());

        // AC-2: the targeted office sees the offer; another office does not.
        $this->actingAsCustomer($targetOwner);
        $this->getJson('/api/v1/mobile/subscriptions/discounts')->assertOk()->assertJsonCount(1, 'data.items');

        $this->actingAsCustomer($otherOwner);
        $this->getJson('/api/v1/mobile/subscriptions/discounts')->assertOk()->assertJsonCount(0, 'data.items');
    }

    public function test_a_discount_needs_a_published_version_and_admin_lists_name_the_office(): void
    {
        $this->signInAdmin();
        $versionId = $this->publishedVersion();
        $draftVersionId = $this->postJson('/api/v1/admin/packages/'.$this->createPackage('silver').'/versions', $this->versionPayload())
            ->assertCreated()->json('data.package_version.id');
        [, $organization] = $this->verifiedOffice();
        $offer = [
            'organization_id' => $organization->id, 'discount_type' => 'percentage', 'percentage' => '10.00',
            'valid_from' => now()->subDay()->toISOString(), 'valid_until' => now()->addMonth()->toISOString(),
        ];

        $this->postJson('/api/v1/admin/discounts', $offer + ['package_version_id' => $draftVersionId])
            ->assertUnprocessable()->assertJsonValidationErrors(['package_version_id'], 'error.details');
        $this->postJson('/api/v1/admin/discounts', $offer + ['package_version_id' => $versionId])->assertCreated();
        $this->postJson('/api/v1/admin/subscriptions/manual-activation', [
            'organization_id' => $organization->id, 'package_version_id' => $versionId, 'duration_days' => 30, 'reason' => 'Agreed',
        ])->assertCreated();

        $office = ['id' => $organization->id, 'commercial_name' => $organization->commercial_name];
        $this->getJson('/api/v1/admin/discounts')->assertOk()->assertJsonPath('data.items.data.0.organization', $office);
        $this->getJson('/api/v1/admin/subscriptions')->assertOk()->assertJsonPath('data.items.data.0.organization', $office);
    }

    public function test_discount_requires_exactly_one_value_shape_and_a_valid_window(): void
    {
        $this->signInAdmin();
        $versionId = $this->publishedVersion();
        [, $organization] = $this->verifiedOffice();

        $base = [
            'organization_id' => $organization->id,
            'package_version_id' => $versionId,
            'valid_from' => now()->toISOString(),
            'valid_until' => now()->addMonth()->toISOString(),
        ];

        // A percentage offer may not also carry a fixed amount.
        $this->postJson('/api/v1/admin/discounts', $base + ['discount_type' => 'percentage', 'percentage' => '10.00', 'amount' => '5.0000'])->assertUnprocessable();
        // A fixed amount needs its currency.
        $this->postJson('/api/v1/admin/discounts', $base + ['discount_type' => 'fixed_amount', 'amount' => '5.0000'])->assertUnprocessable();
        // Percentages are bounded and positive.
        $this->postJson('/api/v1/admin/discounts', $base + ['discount_type' => 'percentage', 'percentage' => '120.00'])->assertUnprocessable();
        $this->postJson('/api/v1/admin/discounts', $base + ['discount_type' => 'percentage', 'percentage' => '0'])->assertUnprocessable();
        // The window must move forward.
        $this->postJson('/api/v1/admin/discounts', [
            'organization_id' => $organization->id, 'package_version_id' => $versionId,
            'discount_type' => 'percentage', 'percentage' => '10.00',
            'valid_from' => now()->addMonth()->toISOString(), 'valid_until' => now()->toISOString(),
        ])->assertUnprocessable();
        // The use counter is server-owned.
        $this->postJson('/api/v1/admin/discounts', $base + ['discount_type' => 'percentage', 'percentage' => '10.00', 'used_count' => 5])->assertUnprocessable();

        $this->assertDatabaseCount('subscription_special_discounts', 0);
    }

    public function test_expired_and_revoked_discounts_are_not_offered(): void
    {
        $this->signInAdmin();
        $versionId = $this->publishedVersion();
        [$owner, $organization] = $this->verifiedOffice();

        $activeId = $this->postJson('/api/v1/admin/discounts', [
            'organization_id' => $organization->id, 'package_version_id' => $versionId,
            'discount_type' => 'fixed_amount', 'amount' => '25.0000', 'amount_currency' => 'USD',
            'valid_from' => now()->subDay()->toISOString(), 'valid_until' => now()->addMonth()->toISOString(),
        ])->assertCreated()->json('data.special_discount.id');

        $this->actingAsCustomer($owner);
        $this->getJson('/api/v1/mobile/subscriptions/discounts')->assertOk()->assertJsonCount(1, 'data.items');

        $this->signInAdmin();
        $this->getJson('/api/v1/admin/discounts/'.$activeId)->assertOk()
            ->assertJsonPath('data.special_discount.id', $activeId)
            ->assertJsonPath('data.special_discount.is_redeemable', true);
        $this->postJson('/api/v1/admin/discounts/'.$activeId.'/revoke')->assertOk()
            ->assertJsonPath('data.special_discount.is_redeemable', false);
        $this->assertDatabaseHas('audit_logs', ['event_type' => 'special_discount.revoked']);
        $revoked = AuditLog::query()->where('event_type', 'special_discount.revoked')->where('target_id', $activeId)->firstOrFail();
        $this->assertSame(['revoked_at' => null], $revoked->before_values);
        $this->assertNotNull($revoked->after_values['revoked_at']);
        $this->getJson('/api/v1/admin/discounts/'.$activeId)->assertOk()->assertJsonPath('data.special_discount.is_redeemable', false);

        $this->actingAsCustomer($owner);
        $this->getJson('/api/v1/mobile/subscriptions/discounts')->assertOk()->assertJsonCount(0, 'data.items');
    }

    public function test_a_created_discount_returns_its_stored_defaults_and_needs_an_existing_package_version(): void
    {
        $this->signInAdmin();
        $versionId = $this->publishedVersion();
        [, $organization] = $this->verifiedOffice();
        $payload = [
            'organization_id' => $organization->id, 'package_version_id' => $versionId,
            'discount_type' => 'percentage', 'percentage' => '15.00',
            'valid_from' => now()->subDay()->toISOString(), 'valid_until' => now()->addMonth()->toISOString(),
        ];

        $this->postJson('/api/v1/admin/discounts', $payload)->assertCreated()
            ->assertJsonPath('data.special_discount.max_uses', 1)
            ->assertJsonPath('data.special_discount.used_count', 0)
            ->assertJsonPath('data.special_discount.is_redeemable', true);
        $this->postJson('/api/v1/admin/discounts', ['package_version_id' => fake()->uuid()] + $payload)
            ->assertUnprocessable()->assertJsonValidationErrors(['package_version_id'], 'error.details');
    }

    public function test_sales_creates_discounts_but_reviewer_cannot(): void
    {
        $this->signInAdmin();
        $versionId = $this->publishedVersion();
        [, $organization] = $this->verifiedOffice();
        $payload = [
            'organization_id' => $organization->id, 'package_version_id' => $versionId,
            'discount_type' => 'percentage', 'percentage' => '10.00',
            'valid_from' => now()->subDay()->toISOString(), 'valid_until' => now()->addMonth()->toISOString(),
        ];

        $sales = StaffUser::factory()->create(['mfa_confirmed_at' => now()]);
        $sales->assignRole('sales');
        $this->signIn($sales);
        $this->postJson('/api/v1/admin/discounts', $payload)->assertCreated();

        $reviewer = StaffUser::factory()->create(['mfa_confirmed_at' => now()]);
        $reviewer->assignRole('reviewer');
        $this->signIn($reviewer);
        $this->postJson('/api/v1/admin/discounts', $payload)->assertForbidden();
        $this->getJson('/api/v1/admin/discounts')->assertForbidden();
    }
}
