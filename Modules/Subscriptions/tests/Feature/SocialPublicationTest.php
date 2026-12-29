<?php

namespace Modules\Subscriptions\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Identity\Infrastructure\Persistence\Models\User;
use Modules\Listings\Infrastructure\Persistence\Models\Listing;
use Modules\Listings\Tests\Feature\ListingTestHelpers;
use Modules\Notifications\Infrastructure\Persistence\Models\InboxNotification;
use Modules\Subscriptions\Infrastructure\Persistence\Models\SocialPublicationRequest;
use Modules\Subscriptions\Infrastructure\Persistence\Models\Subscription;
use Tests\TestCase;

/** D2 — FR-OFC-08 / UC-27 / UC-50: monthly quota, queue states and the D2 gate. */
class SocialPublicationTest extends TestCase
{
    use ListingTestHelpers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpListingWorld();
        config(['inside.features.social_publication' => true]);
    }

    public function test_the_feature_is_closed_until_the_d2_gate_opens(): void
    {
        config(['inside.features.social_publication' => false]);
        $this->actingAsCustomer(User::factory()->create());
        $this->getJson('/api/v1/mobile/social-publications')->assertNotFound();
        $this->signInStaff('admin');
        $this->getJson('/api/v1/admin/social-publications')->assertNotFound();
    }

    public function test_office_selects_within_the_monthly_quota_which_renews_without_carry_over(): void
    {
        [$owner, $organization] = $this->officeWithPackage();
        Subscription::query()->where('organization_id', $organization->id)->update(['social_publication_quota' => 2, 'ends_at' => now()->addMonths(3)]);
        $ids = [];
        foreach (['أ', 'ب', 'ج'] as $suffix) {
            $ids[] = $id = $this->submitListing($owner, Listing::PUBLISHER_OFFICE, ['title_ar' => 'عقار '.$suffix]);
            $this->approve($id);
        }

        $this->actingAsCustomer($owner);
        $this->getJson('/api/v1/mobile/social-publications')->assertOk()->assertJsonPath('data.quota.remaining', 2);
        // E1: a selection beyond the remaining quota is refused as a whole.
        $this->postJson('/api/v1/mobile/social-publications', ['listing_ids' => $ids])->assertConflict()->assertJsonPath('error.code', 'ALLOWANCE_EXHAUSTED');
        $this->postJson('/api/v1/mobile/social-publications', ['listing_ids' => [$ids[0], $ids[1]]])->assertCreated()
            ->assertJsonPath('data.quota.remaining', 0)->assertJsonPath('data.items.0.status', 'new');
        $this->postJson('/api/v1/mobile/social-publications', ['listing_ids' => [$ids[2]]])->assertConflict();

        // The package card counts the same requests (Figma 1:14471), and each row names its listing.
        $this->getJson('/api/v1/mobile/subscriptions/me')->assertOk()
            ->assertJsonPath('data.subscription.counters.social_publication_quota.used', 2)
            ->assertJsonPath('data.subscription.counters.social_publication_quota.remaining', 0);
        $rows = $this->getJson('/api/v1/mobile/social-publications')->assertOk()->json('data.items');
        $this->assertEqualsCanonicalizing(
            Listing::query()->whereIn('id', [$ids[0], $ids[1]])->pluck('reference')->all(),
            array_column(array_column($rows, 'listing'), 'reference'),
        );
        $this->assertNotNull($rows[0]['listing']['title_ar']);

        // AC-1: next month opens a full allowance; nothing carries over.
        $this->travel(32)->days();
        $this->getJson('/api/v1/mobile/social-publications')->assertJsonPath('data.quota.remaining', 2)->assertJsonPath('data.quota.used', 0);
        $this->postJson('/api/v1/mobile/social-publications', ['listing_ids' => [$ids[2]]])->assertCreated();
    }

    public function test_only_the_office_own_published_listings_can_be_selected(): void
    {
        [$owner, $organization] = $this->officeWithPackage();
        Subscription::query()->where('organization_id', $organization->id)->update(['social_publication_quota' => 5]);
        [$otherOwner] = $this->officeWithPackage();
        $foreign = $this->submitListing($otherOwner, Listing::PUBLISHER_OFFICE);
        $this->approve($foreign);
        $pending = $this->submitListing($owner, Listing::PUBLISHER_OFFICE);

        $this->actingAsCustomer($owner);
        $this->postJson('/api/v1/mobile/social-publications', ['listing_ids' => [$foreign]])->assertUnprocessable()->assertJsonPath('error.code', 'LISTING_NOT_PUBLISHABLE');
        $this->postJson('/api/v1/mobile/social-publications', ['listing_ids' => [$pending]])->assertUnprocessable();
    }

    public function test_support_schedules_and_publishes_with_a_link_and_the_office_is_notified(): void
    {
        [$owner, $organization] = $this->officeWithPackage();
        Subscription::query()->where('organization_id', $organization->id)->update(['social_publication_quota' => 1]);
        $id = $this->submitListing($owner, Listing::PUBLISHER_OFFICE);
        $this->approve($id);
        $this->actingAsCustomer($owner);
        $requestId = $this->postJson('/api/v1/mobile/social-publications', ['listing_ids' => [$id]])->json('data.items.0.id');

        $this->signInStaff('reviewer');
        $this->getJson('/api/v1/admin/social-publications')->assertForbidden();

        $this->signInStaff('support');
        $this->getJson('/api/v1/admin/social-publications?status=new')->assertOk()->assertJsonPath('data.items.0.id', $requestId);
        $support = $this->signInStaff('support');
        $this->postJson('/api/v1/admin/social-publications/'.$requestId.'/schedule', ['scheduled_for' => now()->addDay()->toIso8601String(), 'note' => 'بعد حملة الجمعة'])->assertOk()
            ->assertJsonPath('data.item.status', 'scheduled')
            ->assertJsonPath('data.item.staff_note', 'بعد حملة الجمعة')
            ->assertJsonPath('data.item.handled_by', $support->id);
        $this->getJson('/api/v1/admin/social-publications?status=scheduled')->assertOk()->assertJsonPath('data.items.0.staff_note', 'بعد حملة الجمعة');

        // The internal note is never shown to the office.
        $this->actingAsCustomer($owner);
        $mine = $this->getJson('/api/v1/mobile/social-publications')->assertOk();
        $this->assertArrayNotHasKey('staff_note', $mine->json('data.items.0'));
        $this->signInStaff('support');
        $this->postJson('/api/v1/admin/social-publications/'.$requestId.'/publish', ['post_url' => 'javascript:alert(1)'])->assertUnprocessable();
        $this->postJson('/api/v1/admin/social-publications/'.$requestId.'/publish', ['post_url' => 'https://www.instagram.com/p/abc123'])->assertOk()
            ->assertJsonPath('data.item.status', 'published');
        $this->postJson('/api/v1/admin/social-publications/'.$requestId.'/publish', ['post_url' => 'https://www.instagram.com/p/other'])->assertConflict();

        $published = InboxNotification::query()->where('recipient_id', $owner->id)->where('type', 'social_publication.published')->sole();
        $title = Listing::query()->whereKey(SocialPublicationRequest::query()->whereKey($requestId)->value('listing_id'))->value('title_ar');
        $this->assertSame('نشرنا «'.$title.'» على حسابات Inside', $published->title_ar);
        $this->assertSame('https://www.instagram.com/p/abc123', $published->data['post_url']);
        $this->assertSame('اضغط لفتح رابط المنشور', $published->body_ar);
        $this->assertSame(1, InboxNotification::query()->where('recipient_id', $owner->id)->where('type', 'social_publication.scheduled')->count());
    }

    public function test_a_new_request_can_be_withdrawn_and_its_unit_returns(): void
    {
        [$owner, $organization] = $this->officeWithPackage();
        Subscription::query()->where('organization_id', $organization->id)->update(['social_publication_quota' => 1]);
        $id = $this->submitListing($owner, Listing::PUBLISHER_OFFICE);
        $this->approve($id);
        $this->actingAsCustomer($owner);
        $requestId = $this->postJson('/api/v1/mobile/social-publications', ['listing_ids' => [$id]])->json('data.items.0.id');

        $this->actingAsCustomer(User::factory()->create());
        $this->postJson('/api/v1/mobile/social-publications/'.$requestId.'/cancel')->assertNotFound();

        $this->actingAsCustomer($owner);
        $this->postJson('/api/v1/mobile/social-publications/'.$requestId.'/cancel')->assertOk()->assertJsonPath('data.item.status', 'cancelled');
        $this->getJson('/api/v1/mobile/social-publications')->assertJsonPath('data.quota.remaining', 1);
    }
}
