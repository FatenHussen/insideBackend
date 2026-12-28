<?php

namespace Modules\Subscriptions\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\AccessControl\Database\Seeders\AccessControlDatabaseSeeder;
use Modules\Subscriptions\Infrastructure\Persistence\Models\Subscription;
use Tests\TestCase;

/**
 * FR-AUTH-07: an office owner's account deletion ends the office's
 * subscription, promotions and discounts and takes the office off the public
 * pages, once, without deleting anything.
 */
class OfficeAccountDeletionTest extends TestCase
{
    use RefreshDatabase;
    use SubscriptionTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(AccessControlDatabaseSeeder::class);
    }

    public function test_deleting_an_office_owner_ends_its_subscription_and_closes_the_office(): void
    {
        $this->signInAdmin();
        $versionId = $this->publishedVersion();
        [$owner, $office] = $this->verifiedOffice();
        [, $otherOffice] = $this->verifiedOffice('CR 200');

        $subscriptionId = $this->postJson('/api/v1/admin/subscriptions/manual-activation', [
            'organization_id' => $office->id, 'package_version_id' => $versionId, 'duration_days' => 30, 'reason' => 'Launch partner',
        ])->assertCreated()->json('data.subscription.id');
        $otherSubscriptionId = $this->postJson('/api/v1/admin/subscriptions/manual-activation', [
            'organization_id' => $otherOffice->id, 'package_version_id' => $versionId, 'duration_days' => 30, 'reason' => 'Launch partner',
        ])->assertCreated()->json('data.subscription.id');
        $promotionId = $this->postJson('/api/v1/admin/promotions', [
            'target_type' => 'organization', 'target_id' => $office->id, 'placement' => 'home', 'duration_days' => 7, 'reason' => 'Launch week',
        ])->assertCreated()->json('data.promotion.id');
        $discountId = $this->postJson('/api/v1/admin/discounts', [
            'organization_id' => $office->id, 'package_version_id' => $versionId, 'discount_type' => 'percentage', 'percentage' => '10',
            'valid_from' => now()->toDateString(), 'valid_until' => now()->addMonth()->toDateString(),
        ])->assertCreated()->json('data.special_discount.id');
        $this->getJson('/api/v1/public/offices/'.$office->slug)->assertOk();

        $requestId = (string) Str::uuid();
        DB::table('account_deletion_requests')->insert([
            'id' => $requestId, 'user_id' => $owner->id, 'status' => 'awaiting_integrations',
            'pending_integrations' => json_encode(['subscriptions.end_owned', 'organizations.close_owned']),
            'confirmed_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        Artisan::call('identity:process-deletions');
        Artisan::call('identity:process-deletions');

        $this->assertSame('integrations_completed', DB::table('account_deletion_requests')->where('id', $requestId)->value('status'));
        $this->assertSame(Subscription::STATUS_CANCELLED, Subscription::query()->findOrFail($subscriptionId)->status);
        $this->assertNotNull(Subscription::query()->findOrFail($subscriptionId)->cancelled_at);
        $this->assertSame(Subscription::STATUS_ACTIVE, Subscription::query()->findOrFail($otherSubscriptionId)->status);
        $this->assertSame(1, DB::table('subscription_events')->where('subscription_id', $subscriptionId)->where('event', 'subscription.cancelled')->count());
        $this->assertSame('account_deleted', DB::table('subscription_promotions')->where('id', $promotionId)->value('cancellation_reason'));
        $this->assertNotNull(DB::table('subscription_special_discounts')->where('id', $discountId)->value('revoked_at'));

        $this->assertDatabaseHas('organizations', ['id' => $office->id, 'account_status' => 'suspended', 'verification_status' => 'verified']);
        $this->assertDatabaseHas('organizations', ['id' => $otherOffice->id, 'account_status' => 'active']);
        $this->assertSame(1, DB::table('audit_logs')->where('event_type', 'organization.closed_by_account_deletion')->count());
        $this->app['auth']->forgetGuards();
        $this->withoutToken()->getJson('/api/v1/public/offices/'.$office->slug)->assertNotFound();
    }
}
