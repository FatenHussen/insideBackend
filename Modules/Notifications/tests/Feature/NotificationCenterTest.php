<?php

namespace Modules\Notifications\Tests\Feature;

use App\Shared\Contracts\NotificationDispatcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Modules\AccessControl\Database\Seeders\AccessControlDatabaseSeeder;
use Modules\Identity\Infrastructure\Persistence\Models\StaffUser;
use Modules\Identity\Infrastructure\Persistence\Models\User;
use Modules\Notifications\Application\Services\NotificationTemplates;
use Modules\Notifications\Infrastructure\Persistence\Models\InboxNotification;
use Modules\Notifications\Infrastructure\Persistence\Models\NotificationDelivery;
use Tests\TestCase;

/** FR-NTF-05/06 inbox, preferences and devices; FR-ADM-09 campaigns. */
class NotificationCenterTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(AccessControlDatabaseSeeder::class);
        app(NotificationTemplates::class)->register(['test.event' => [
            'category' => 'operational', 'screen' => 'home',
            'title_ar' => 'مرحبا :name', 'title_en' => 'Hello :name', 'body_ar' => 'نص', 'body_en' => 'Body',
        ]]);
    }

    public function test_dispatch_is_deduplicated_rendered_and_private_to_its_recipient(): void
    {
        $user = User::factory()->create();
        $dispatcher = app(NotificationDispatcher::class);
        $dispatcher->toCustomer($user->id, 'test.event', ['name' => 'Sara'], 'key-1');
        $dispatcher->toCustomer($user->id, 'test.event', ['name' => 'Sara'], 'key-1');

        $this->assertSame(1, InboxNotification::query()->count());
        // No provider configured: the push channel is skipped, never faked as sent.
        $this->assertSame(NotificationDelivery::STATUS_SKIPPED, NotificationDelivery::query()->value('status'));

        Sanctum::actingAs($user, ['customer']);
        $id = $this->getJson('/api/v1/mobile/notifications')->assertOk()
            ->assertJsonPath('data.unread_count', 1)
            ->assertJsonPath('data.items.0.title.en', 'Hello Sara')->json('data.items.0.id');

        Sanctum::actingAs(User::factory()->create(), ['customer']);
        $this->postJson('/api/v1/mobile/notifications/'.$id.'/read')->assertNotFound();

        Sanctum::actingAs($user, ['customer']);
        $this->postJson('/api/v1/mobile/notifications/'.$id.'/read')->assertOk();
        $this->getJson('/api/v1/mobile/notifications')->assertJsonPath('data.unread_count', 0);
    }

    public function test_marketing_can_be_switched_off_but_operational_cannot(): void
    {
        $user = User::factory()->create(['marketing_opt_in' => true]);
        Sanctum::actingAs($user, ['customer']);

        $this->putJson('/api/v1/mobile/notifications/preferences', ['marketing_enabled' => false])->assertOk()
            ->assertJsonPath('data.preferences.marketing_enabled', false)
            ->assertJsonPath('data.preferences.operational_enabled', true);
        $this->putJson('/api/v1/mobile/notifications/preferences', ['marketing_enabled' => true, 'operational_enabled' => false])->assertUnprocessable();

        $this->postJson('/api/v1/mobile/notifications/devices', ['token' => str_repeat('a', 40), 'platform' => 'android'])->assertCreated();
        $this->assertDatabaseCount('notification_device_tokens', 1);
        $this->deleteJson('/api/v1/mobile/notifications/devices', ['token' => str_repeat('a', 40)])->assertOk();
    }

    public function test_campaign_preview_excludes_marketing_opt_outs_at_preview_and_send(): void
    {
        $optedIn = User::factory()->create(['marketing_opt_in' => true]);
        $laterOptOut = User::factory()->create(['marketing_opt_in' => true]);
        User::factory()->create(['marketing_opt_in' => false]);

        $this->signIn('admin');
        $this->postJson('/api/v1/admin/campaigns/preview', ['category' => 'marketing', 'audience' => []])->assertOk()
            ->assertJsonPath('data.recipients_count', 2);

        $id = $this->postJson('/api/v1/admin/campaigns', [
            'category' => 'marketing', 'title_ar' => 'عرض', 'title_en' => 'Offer', 'body_ar' => 'نص العرض', 'body_en' => 'Offer body', 'audience' => [],
        ])->assertCreated()->json('data.campaign.id');

        // AC-2: an opt-out after the preview is honoured at send time.
        $laterOptOut->forceFill(['marketing_opt_in' => false])->save();
        $this->postJson('/api/v1/admin/campaigns/'.$id.'/send')->assertOk()->assertJsonPath('data.campaign.status', 'sent')
            ->assertJsonPath('data.campaign.statistics.recipients', 1);
        $this->assertSame(1, InboxNotification::query()->where('campaign_id', $id)->where('recipient_id', $optedIn->id)->count());

        // Re-running the dispatcher never notifies twice.
        Artisan::call('notifications:dispatch-campaigns');
        $this->assertSame(1, InboxNotification::query()->where('campaign_id', $id)->count());
        $this->postJson('/api/v1/admin/campaigns/'.$id.'/send')->assertConflict();
    }

    /**
     * Statistics separate the customers resolved at send time from those
     * actually notified, and a resumed dispatch counts a notification the
     * interrupted run already created as delivered.
     */
    public function test_campaign_statistics_separate_delivered_from_skipped_recipients(): void
    {
        $received = User::factory()->create(['marketing_opt_in' => true]);
        $interrupted = User::factory()->create(['marketing_opt_in' => true]);
        $optsOutMidSend = User::factory()->create(['marketing_opt_in' => true]);

        $this->signIn('admin');
        $id = $this->postJson('/api/v1/admin/campaigns', [
            'category' => 'marketing', 'title_ar' => 'عرض', 'title_en' => 'Offer', 'body_ar' => 'نص العرض', 'body_en' => 'Offer body', 'audience' => [],
        ])->assertCreated()->json('data.campaign.id');

        // An earlier dispatch notified this customer, then stopped before recording them.
        app(NotificationDispatcher::class)->deliverContent((string) $interrupted->id, 'campaign', [
            'category' => 'marketing', 'screen' => 'notifications',
            'title_ar' => 'عرض', 'title_en' => 'Offer', 'body_ar' => 'نص العرض', 'body_en' => 'Offer body',
        ], ['campaign_id' => $id], 'campaign:'.$id, $id);

        // The audience is resolved before this customer opts out; delivery re-checks and refuses.
        User::retrieved(function (User $user) use ($optsOutMidSend): void {
            if ($user->id === $optsOutMidSend->id) {
                $user->marketing_opt_in = false;
            }
        });

        $this->postJson('/api/v1/admin/campaigns/'.$id.'/send')->assertOk()
            ->assertJsonPath('data.campaign.statistics', ['recipients' => 3, 'delivered' => 2, 'skipped' => 1, 'opened' => 0]);
        $this->assertSame(1, InboxNotification::query()->where('campaign_id', $id)->where('recipient_id', $received->id)->count());
        $this->assertSame(1, InboxNotification::query()->where('campaign_id', $id)->where('recipient_id', $interrupted->id)->count());
        $this->assertSame(0, InboxNotification::query()->where('campaign_id', $id)->where('recipient_id', $optsOutMidSend->id)->count());
    }

    public function test_scheduled_campaigns_send_when_due_and_only_admins_manage_them(): void
    {
        User::factory()->create(['marketing_opt_in' => true]);
        $this->signIn('reviewer');
        $this->getJson('/api/v1/admin/campaigns')->assertForbidden();

        $this->signIn('admin');
        $id = $this->postJson('/api/v1/admin/campaigns', [
            'category' => 'operational', 'title_ar' => 'صيانة', 'title_en' => 'Maintenance', 'body_ar' => 'نص', 'body_en' => 'Body', 'audience' => [],
        ])->json('data.campaign.id');
        $this->postJson('/api/v1/admin/campaigns/'.$id.'/send', ['scheduled_at' => now()->addHour()->toIso8601String()])->assertOk()
            ->assertJsonPath('data.campaign.status', 'scheduled');

        Artisan::call('notifications:dispatch-campaigns');
        $this->assertDatabaseCount('notifications_inbox', 0);
        $this->travel(2)->hours();
        Artisan::call('notifications:dispatch-campaigns');
        $this->assertDatabaseCount('notifications_inbox', 1);
    }

    public function test_an_immediate_send_carries_only_its_own_campaign(): void
    {
        User::factory()->create(['marketing_opt_in' => true]);
        $this->signIn('admin');
        $content = ['category' => 'operational', 'title_ar' => 'صيانة', 'title_en' => 'Maintenance', 'body_ar' => 'نص', 'body_en' => 'Body', 'audience' => []];
        $waiting = $this->postJson('/api/v1/admin/campaigns', $content)->json('data.campaign.id');
        $this->postJson('/api/v1/admin/campaigns/'.$waiting.'/send', ['scheduled_at' => now()->addMinute()->toIso8601String()])->assertOk();
        $this->travel(2)->minutes();

        // The scheduled campaign is now due, but only the scheduled run sends it.
        $now = $this->postJson('/api/v1/admin/campaigns', $content)->json('data.campaign.id');
        $this->postJson('/api/v1/admin/campaigns/'.$now.'/send')->assertOk()->assertJsonPath('data.campaign.status', 'sent');
        $this->getJson('/api/v1/admin/campaigns/'.$waiting)->assertOk()->assertJsonPath('data.campaign.status', 'scheduled');

        Artisan::call('notifications:dispatch-campaigns');
        $this->getJson('/api/v1/admin/campaigns/'.$waiting)->assertOk()->assertJsonPath('data.campaign.status', 'sent');
        $this->assertDatabaseCount('notifications_inbox', 2);
    }

    public function test_unsent_campaigns_can_be_deleted_and_inactive_catalog_rows_are_not_an_audience(): void
    {
        User::factory()->create(['marketing_opt_in' => true]);
        $this->signIn('admin');
        $inactiveRegion = (string) Str::uuid();
        DB::table('catalog_regions')->insert(['id' => $inactiveRegion, 'code' => 'closed-area', 'name_ar' => 'منطقة مغلقة', 'name_en' => 'Closed area',
            'kind' => 'region', 'display_order' => 0, 'is_active' => false, 'created_at' => now(), 'updated_at' => now()]);
        $content = ['category' => 'operational', 'title_ar' => 'صيانة', 'title_en' => 'Maintenance', 'body_ar' => 'نص', 'body_en' => 'Body', 'audience' => []];

        $this->postJson('/api/v1/admin/campaigns', ['audience' => ['region_ids' => [$inactiveRegion]]] + $content)
            ->assertUnprocessable()->assertJsonValidationErrors(['audience.region_ids.0'], 'error.details');

        $draft = $this->postJson('/api/v1/admin/campaigns', $content)->assertCreated()->json('data.campaign.id');
        $this->deleteJson('/api/v1/admin/campaigns/'.$draft)->assertOk()->assertJsonPath('data.deleted', true);
        $this->assertDatabaseMissing('notification_campaigns', ['id' => $draft]);
        $this->assertDatabaseHas('audit_logs', ['event_type' => 'campaign.deleted', 'target_id' => $draft]);

        $scheduled = $this->postJson('/api/v1/admin/campaigns', $content)->json('data.campaign.id');
        $this->postJson('/api/v1/admin/campaigns/'.$scheduled.'/send', ['scheduled_at' => now()->addHour()->toIso8601String()])->assertOk();
        $this->deleteJson('/api/v1/admin/campaigns/'.$scheduled)->assertConflict()->assertJsonPath('error.code', 'CAMPAIGN_NOT_DELETABLE');
        $this->postJson('/api/v1/admin/campaigns/'.$scheduled.'/cancel')->assertOk();
        $this->deleteJson('/api/v1/admin/campaigns/'.$scheduled)->assertOk();

        // A campaign that reached anyone keeps its record and statistics.
        $sent = $this->postJson('/api/v1/admin/campaigns', $content)->json('data.campaign.id');
        $this->postJson('/api/v1/admin/campaigns/'.$sent.'/send')->assertOk()->assertJsonPath('data.campaign.status', 'sent');
        $this->deleteJson('/api/v1/admin/campaigns/'.$sent)->assertConflict();
        $this->assertDatabaseHas('notification_campaigns', ['id' => $sent]);
    }

    public function test_staff_counters_aggregate_module_queues(): void
    {
        $this->signIn('reviewer');
        $this->getJson('/api/v1/admin/notifications/counters')->assertOk()
            ->assertJsonPath('data.counters.unread_notifications', 0)
            ->assertJsonPath('data.counters.reviews_pending', 0);
    }

    private function signIn(string $role): void
    {
        $staff = StaffUser::factory()->create(['mfa_confirmed_at' => now()]);
        $staff->assignRole($role);
        $this->app['auth']->forgetGuards();
        $this->actingAsStaff($staff);
    }
}
