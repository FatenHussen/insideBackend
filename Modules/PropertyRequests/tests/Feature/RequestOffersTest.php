<?php

namespace Modules\PropertyRequests\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Identity\Infrastructure\Persistence\Models\StaffUser;
use Modules\Identity\Infrastructure\Persistence\Models\User;
use Modules\Listings\Infrastructure\Persistence\Models\Listing;
use Modules\PropertyRequests\Infrastructure\Persistence\Models\PropertyRequest;
use Tests\TestCase;

/**
 * FR-REQ-05 / FR-ADM-02 AC-3/5 / UC-14 / UC-38: batch offers, responses,
 * status transitions, notifications, analytics and retry safety.
 */
class RequestOffersTest extends TestCase
{
    use PropertyRequestTestHelpers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRequestFixtures();
    }

    /** @return array{0: string, 1: User, 2: StaffUser} */
    private function acceptedAndAssigned(): array
    {
        $seeker = $this->seeker();
        $id = $this->submitRequest($seeker);
        $followUp = $this->staffWithRole('follow_up');
        $this->acceptAsAdmin($id);
        $this->postJson('/api/v1/admin/requests/'.$id.'/assign', ['staff_id' => $followUp->id])->assertOk();

        return [$id, $seeker, $followUp];
    }

    public function test_assigned_follow_up_sends_a_batch_of_offers_once(): void
    {
        [$id, $seeker, $followUp] = $this->acceptedAndAssigned();
        $first = $this->listing();
        $second = $this->listing(['price_amount' => '90000.0000']);

        $this->signIn($followUp);
        $payload = ['listing_ids' => [$first->id, $second->id], 'note' => 'Both are near your work'];
        $this->postJson('/api/v1/admin/requests/'.$id.'/offers', $payload)->assertCreated()
            ->assertJsonCount(2, 'data.offers')
            ->assertJsonPath('data.offers.0.note', 'Both are near your work')
            ->assertJsonPath('data.request.status', PropertyRequest::STATUS_OFFERS_RECEIVED);

        $this->assertSame(1, $this->notificationCount($seeker->id, 'offer.received'));
        $notice = DB::table('notifications_inbox')->where('recipient_id', $seeker->id)->where('type', 'offer.received')->first();
        $this->assertNotNull($notice);
        $this->assertSame('وصلك عرضان جديدان على طلبك', $notice->title_ar);
        $this->assertSame('2 new offers for your request', $notice->title_en);
        $this->assertSame('شقة للشراء في المزة', $notice->body_ar);
        $this->assertSame('Apartment to buy in Mazzeh', $notice->body_en);
        $this->assertSame(2, $this->analyticsCount('offer.sent'));
        $this->assertSame(1, $this->analyticsCount('request.first_offer_sent', $id));
        $latency = json_decode((string) DB::table('analytics_events')->where('event_type', 'request.first_offer_sent')->value('dimensions'), true);
        $this->assertArrayHasKey('seconds_since_acceptance', $latency);

        // A retried batch changes nothing.
        $this->postJson('/api/v1/admin/requests/'.$id.'/offers', $payload)->assertCreated()->assertJsonCount(2, 'data.offers');
        $this->assertDatabaseCount('property_request_offers', 2);
        $this->assertSame(1, $this->notificationCount($seeker->id, 'offer.received'));
        $this->assertSame(2, $this->analyticsCount('offer.sent'));

        // A later offer does not record first-offer latency again.
        $third = $this->listing();
        $this->postJson('/api/v1/admin/requests/'.$id.'/offers', ['listing_ids' => [$third->id]])->assertCreated();
        $this->assertSame(1, $this->analyticsCount('request.first_offer_sent'));
        $this->assertSame(2, $this->notificationCount($seeker->id, 'offer.received'));
        $this->assertNotNull(PropertyRequest::query()->findOrFail($id)->first_offer_at);
    }

    public function test_offers_require_an_accepted_request_a_public_listing_and_the_record_scope(): void
    {
        $seeker = $this->seeker();
        $pending = $this->submitRequest($seeker);
        $listing = $this->listing();
        $hidden = $this->listing(['hidden_at' => now()]);

        $this->signInAs('admin');
        $this->postJson('/api/v1/admin/requests/'.$pending.'/offers', ['listing_ids' => [$listing->id]])->assertStatus(409)
            ->assertJsonPath('error.code', 'OFFERS_NOT_ALLOWED');
        $this->postJson('/api/v1/admin/requests/'.$pending.'/accept')->assertOk();
        $this->postJson('/api/v1/admin/requests/'.$pending.'/offers', ['listing_ids' => [$listing->id, $hidden->id]])->assertUnprocessable()
            ->assertJsonPath('error.code', 'LISTING_NOT_OFFERABLE');
        $this->assertDatabaseCount('property_request_offers', 0);
        $this->postJson('/api/v1/admin/requests/'.$pending.'/offers', ['listing_ids' => []])->assertUnprocessable();

        $this->signInAs('follow_up');
        $this->postJson('/api/v1/admin/requests/'.$pending.'/offers', ['listing_ids' => [$listing->id]])->assertNotFound();
    }

    public function test_want_viewing_moves_the_request_to_viewing_and_notifies_the_assignee(): void
    {
        [$id, $seeker, $followUp] = $this->acceptedAndAssigned();
        $listing = $this->listing();
        $this->signIn($followUp);
        $offerId = $this->postJson('/api/v1/admin/requests/'.$id.'/offers', ['listing_ids' => [$listing->id]])
            ->assertCreated()->json('data.offers.0.id');

        $this->actingAsSeeker($seeker);
        $this->getJson('/api/v1/mobile/requests/'.$id.'/offers')->assertOk()
            ->assertJsonPath('data.items.0.can_respond', true)
            ->assertJsonPath('data.items.0.listing.id', $listing->id);

        $this->postJson('/api/v1/mobile/requests/'.$id.'/offers/'.$offerId.'/response', ['response' => 'want_viewing', 'reason' => 'x'])
            ->assertUnprocessable();
        $this->postJson('/api/v1/mobile/requests/'.$id.'/offers/'.$offerId.'/response', ['response' => 'want_viewing'])->assertOk()
            ->assertJsonPath('data.offer.response', 'want_viewing')
            ->assertJsonPath('data.offer.can_respond', false)
            ->assertJsonPath('data.request.status', PropertyRequest::STATUS_VIEWING);

        $this->assertSame(1, $this->notificationCount($followUp->id, 'offer.want_viewing'));
        $this->assertSame(1, $this->analyticsCount('offer.responded', $offerId));

        // Repeating the same answer is harmless; changing it is refused.
        $this->postJson('/api/v1/mobile/requests/'.$id.'/offers/'.$offerId.'/response', ['response' => 'want_viewing'])->assertOk();
        $this->postJson('/api/v1/mobile/requests/'.$id.'/offers/'.$offerId.'/response', ['response' => 'not_suitable'])->assertStatus(409)
            ->assertJsonPath('error.code', 'OFFER_ALREADY_ANSWERED');
        $this->assertSame(1, $this->notificationCount($followUp->id, 'offer.want_viewing'));
        $this->assertSame(1, $this->analyticsCount('offer.responded'));

        // The response is on the dashboard timeline and counted for the assignee until opened.
        $this->signIn($followUp);
        $this->getJson('/api/v1/admin/notifications/counters')->assertOk()
            ->assertJsonPath('data.counters.property_requests_new_responses', 1);
        $timeline = $this->getJson('/api/v1/admin/requests/'.$id)->assertOk()->json('data.timeline');
        $this->assertContains('offer.responded', array_column($timeline, 'event_type'));
        $this->getJson('/api/v1/admin/notifications/counters')->assertOk()
            ->assertJsonPath('data.counters.property_requests_new_responses', 0);
    }

    public function test_not_suitable_keeps_the_status_and_records_the_optional_reason(): void
    {
        [$id, $seeker, $followUp] = $this->acceptedAndAssigned();
        $this->signIn($followUp);
        $offerId = $this->postJson('/api/v1/admin/requests/'.$id.'/offers', ['listing_ids' => [$this->listing()->id]])
            ->assertCreated()->json('data.offers.0.id');

        $this->actingAsSeeker($seeker);
        $this->postJson('/api/v1/mobile/requests/'.$id.'/offers/'.$offerId.'/response', ['response' => 'not_suitable', 'reason' => 'Too far from school'])
            ->assertOk()
            ->assertJsonPath('data.offer.response_reason', 'Too far from school')
            ->assertJsonPath('data.request.status', PropertyRequest::STATUS_OFFERS_RECEIVED);
        $this->assertSame(1, $this->notificationCount($followUp->id, 'offer.not_suitable'));
        $this->assertDatabaseHas('property_request_events', ['request_id' => $id, 'event_type' => 'offer.responded']);
    }

    public function test_an_offer_whose_listing_left_the_public_scope_shows_unavailable_without_actions(): void
    {
        [$id, $seeker, $followUp] = $this->acceptedAndAssigned();
        $listing = $this->listing();
        $this->signIn($followUp);
        $offerId = $this->postJson('/api/v1/admin/requests/'.$id.'/offers', ['listing_ids' => [$listing->id]])
            ->assertCreated()->json('data.offers.0.id');

        $listing->forceFill(['archived_at' => now(), 'archive_reason' => Listing::ARCHIVE_RENTED])->save();

        $this->actingAsSeeker($seeker);
        $this->getJson('/api/v1/mobile/requests/'.$id.'/offers')->assertOk()
            ->assertJsonPath('data.items.0.is_available', false)
            ->assertJsonPath('data.items.0.can_respond', false)
            ->assertJsonPath('data.items.0.listing', null);
        $this->postJson('/api/v1/mobile/requests/'.$id.'/offers/'.$offerId.'/response', ['response' => 'want_viewing'])->assertStatus(409)
            ->assertJsonPath('error.code', 'OFFER_UNAVAILABLE');

        // Another seeker cannot answer someone else's offer.
        $this->actingAsSeeker($this->seeker());
        $this->postJson('/api/v1/mobile/requests/'.$id.'/offers/'.$offerId.'/response', ['response' => 'want_viewing'])->assertNotFound();
    }
}
