<?php

namespace Modules\Listings\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Identity\Infrastructure\Persistence\Models\User;
use Tests\TestCase;

/** FR-AUTH-07: deletion archives listings and removes push devices, once. */
class AccountDeletionIntegrationTest extends TestCase
{
    use ListingTestHelpers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpListingWorld();
    }

    public function test_deletion_steps_run_once_and_unhandled_steps_stay_pending(): void
    {
        $owner = User::factory()->create();
        $id = $this->submitListing($owner);
        $this->approve($id);
        $this->actingAsCustomer($owner);
        $this->postJson('/api/v1/mobile/notifications/devices', ['token' => str_repeat('t', 40), 'platform' => 'ios'])->assertCreated();

        $requestId = (string) Str::uuid();
        DB::table('account_deletion_requests')->insert([
            'id' => $requestId, 'user_id' => $owner->id, 'status' => 'awaiting_integrations',
            'pending_integrations' => json_encode(['listings.archive', 'notifications.deregister', 'privacy_policy.retention', 'unregistered.step']),
            'confirmed_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);

        Artisan::call('identity:process-deletions');
        Artisan::call('identity:process-deletions');

        $this->assertDatabaseHas('listings', ['id' => $id, 'archive_reason' => 'account_deleted']);
        $this->assertDatabaseCount('notification_device_tokens', 0);
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/public/listings/'.$id)->assertNotFound();

        // The retention purge waits for its period; a step nobody handles stays pending.
        $request = DB::table('account_deletion_requests')->where('id', $requestId)->first();
        $this->assertSame('awaiting_integrations', $request->status);
        $this->assertSame(['privacy_policy.retention', 'unregistered.step'], json_decode($request->pending_integrations, true));
        $this->assertSame(2, DB::table('audit_logs')->where('event_type', 'customer.deletion_step_completed')->count());

        $this->travel(31)->days();
        Artisan::call('identity:process-deletions');
        $request = DB::table('account_deletion_requests')->where('id', $requestId)->first();
        $this->assertSame(['unregistered.step'], json_decode($request->pending_integrations, true));
        $this->assertSame(3, DB::table('audit_logs')->where('event_type', 'customer.deletion_step_completed')->count());
    }
}
