<?php

namespace Modules\Subscriptions\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Modules\AccessControl\Database\Seeders\AccessControlDatabaseSeeder;
use Modules\Notifications\Infrastructure\Persistence\Models\InboxNotification;
use Modules\Subscriptions\Infrastructure\Persistence\Models\Subscription;
use Tests\TestCase;

/** FR-OFC-04/05 and FR-NTF-03: scheduled expiry and its notices, sent once each. */
class LifecycleCommandTest extends TestCase
{
    use RefreshDatabase;
    use SubscriptionTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(AccessControlDatabaseSeeder::class);
    }

    public function test_expiry_notices_and_expiry_are_sent_once_to_the_office_owner(): void
    {
        $this->signInAdmin();
        [$owner, $organization] = $this->verifiedOffice();
        $versionId = $this->publishedVersion();
        $this->postJson('/api/v1/admin/subscriptions/manual-activation', [
            'organization_id' => $organization->id, 'package_version_id' => $versionId, 'duration_days' => 10, 'reason' => 'Pilot office onboarding',
        ])->assertCreated();
        $this->assertSame(1, InboxNotification::query()->where('recipient_id', $owner->id)->where('type', 'subscription.activated')->count());

        $this->travel(4)->days();
        Artisan::call('subscriptions:process-lifecycle');
        Artisan::call('subscriptions:process-lifecycle');
        $this->assertSame(1, InboxNotification::query()->where('recipient_id', $owner->id)->where('type', 'subscription.expiring_seven_days')->count());
        $this->assertSame('تنتهي باقتك خلال 7 أيام', InboxNotification::query()->where('recipient_id', $owner->id)->where('type', 'subscription.expiring_seven_days')->value('title_ar'));

        // Figma 1:16069: the last-day reminder.
        $this->travel(5)->days();
        Artisan::call('subscriptions:process-lifecycle');
        $lastDay = InboxNotification::query()->where('recipient_id', $owner->id)->where('type', 'subscription.expiring_one_day')->sole();
        $this->assertSame('اشتراكك بينتهي بعد يوم', $lastDay->title_ar);
        $this->assertSame('جدّد الآن حتى ما تنخفى عقاراتك', $lastDay->body_ar);

        $this->travel(2)->days();
        Artisan::call('subscriptions:process-lifecycle');
        Artisan::call('subscriptions:process-lifecycle');
        $this->assertSame(Subscription::STATUS_EXPIRED, Subscription::query()->where('organization_id', $organization->id)->value('status'));
        $this->assertSame(1, InboxNotification::query()->where('recipient_id', $owner->id)->where('type', 'subscription.expired')->count());
    }
}
