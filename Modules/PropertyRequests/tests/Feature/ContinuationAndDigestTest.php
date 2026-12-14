<?php

namespace Modules\PropertyRequests\Tests\Feature;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Listings\Domain\Events\ListingPublished;
use Modules\Listings\Infrastructure\Persistence\Models\Listing;
use Modules\PropertyRequests\Infrastructure\Persistence\Models\PropertyRequest;
use Tests\TestCase;

/**
 * FR-REQ-06 / UC-15 "still searching?" job and the BR-32 / UC-53 daily
 * new-match digest; both are scheduled and must be idempotent.
 */
class ContinuationAndDigestTest extends TestCase
{
    use PropertyRequestTestHelpers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRequestFixtures();
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-05T09:00:00Z'));
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    public function test_an_inactive_request_is_asked_once_and_yes_restarts_the_clock(): void
    {
        $seeker = $this->seeker();
        $id = $this->submitRequest($seeker);
        $this->acceptAsAdmin($id);

        CarbonImmutable::setTestNow(CarbonImmutable::parse('2027-01-03T09:00:00Z'));
        $this->artisan('property-requests:ask-continuation')->assertSuccessful();
        $this->assertSame(0, $this->notificationCount($seeker->id, 'request.continuation_question'));

        CarbonImmutable::setTestNow(CarbonImmutable::parse('2027-01-05T09:00:00Z'));
        $this->artisan('property-requests:ask-continuation')->assertSuccessful();
        $this->artisan('property-requests:ask-continuation')->assertSuccessful();
        $this->assertSame(1, $this->notificationCount($seeker->id, 'request.continuation_question'));

        $this->actingAsSeeker($seeker);
        $this->getJson('/api/v1/mobile/requests/'.$id)->assertOk()->assertJsonPath('data.request.pending_continuation_question', true);
        $this->postJson('/api/v1/mobile/requests/'.$id.'/continuation', ['still_searching' => true])->assertOk()
            ->assertJsonPath('data.request.pending_continuation_question', false)
            ->assertJsonPath('data.request.status', PropertyRequest::STATUS_SEARCHING);
        $this->assertTrue(PropertyRequest::query()->findOrFail($id)->last_activity_at->equalTo(CarbonImmutable::now()));

        // Answering again with no pending question is refused.
        $this->postJson('/api/v1/mobile/requests/'.$id.'/continuation', ['still_searching' => true])->assertStatus(409)
            ->assertJsonPath('error.code', 'NO_PENDING_CONTINUATION_QUESTION');

        // The restarted clock means no new question the following day.
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2027-01-06T09:00:00Z'));
        $this->artisan('property-requests:ask-continuation')->assertSuccessful();
        $this->assertSame(1, $this->notificationCount($seeker->id, 'request.continuation_question'));
    }

    public function test_answering_no_closes_the_request_as_no_longer_searching(): void
    {
        $seeker = $this->seeker();
        $id = $this->submitRequest($seeker);
        $this->acceptAsAdmin($id);

        CarbonImmutable::setTestNow(CarbonImmutable::parse('2027-01-10T09:00:00Z'));
        $this->artisan('property-requests:ask-continuation')->assertSuccessful();

        $this->actingAsSeeker($seeker);
        $this->postJson('/api/v1/mobile/requests/'.$id.'/continuation', ['still_searching' => false])->assertOk()
            ->assertJsonPath('data.request.status', PropertyRequest::STATUS_CLOSED)
            ->assertJsonPath('data.request.closure.reason', PropertyRequest::CLOSURE_NO_LONGER_SEARCHING);
    }

    public function test_seven_days_of_silence_marks_no_response_for_the_assignee_without_closing(): void
    {
        $seeker = $this->seeker();
        $id = $this->submitRequest($seeker);
        $followUp = $this->staffWithRole('follow_up');
        $this->acceptAsAdmin($id);
        $this->postJson('/api/v1/admin/requests/'.$id.'/assign', ['staff_id' => $followUp->id])->assertOk();

        CarbonImmutable::setTestNow(CarbonImmutable::parse('2027-01-05T09:00:00Z'));
        $this->artisan('property-requests:ask-continuation')->assertSuccessful();

        CarbonImmutable::setTestNow(CarbonImmutable::parse('2027-01-11T09:00:00Z'));
        $this->artisan('property-requests:ask-continuation')->assertSuccessful();
        $this->assertNull(PropertyRequest::query()->findOrFail($id)->no_response_flagged_at);

        CarbonImmutable::setTestNow(CarbonImmutable::parse('2027-01-12T09:00:00Z'));
        $this->artisan('property-requests:ask-continuation')->assertSuccessful();
        $this->artisan('property-requests:ask-continuation')->assertSuccessful();

        $request = PropertyRequest::query()->findOrFail($id);
        $this->assertNotNull($request->no_response_flagged_at);
        $this->assertSame(PropertyRequest::STATUS_SEARCHING, $request->status);
        $this->assertSame(1, $this->notificationCount($followUp->id, 'request.no_response'));
        $this->assertSame(1, $this->notificationCount($seeker->id, 'request.continuation_question'));

        $this->signIn($followUp);
        $this->getJson('/api/v1/admin/requests?no_response=1')->assertOk()
            ->assertJsonCount(1, 'data.items')->assertJsonPath('data.items.0.no_response', true);
        $this->getJson('/api/v1/admin/notifications/counters')->assertOk()
            ->assertJsonPath('data.counters.property_requests_no_response', 1);

        // A seeker edit is activity: the question and the mark are cleared.
        $this->actingAsSeeker($seeker);
        $this->patchJson('/api/v1/mobile/requests/'.$id, ['description' => 'Still looking'])->assertOk()
            ->assertJsonPath('data.request.pending_continuation_question', false);
        $this->assertNull(PropertyRequest::query()->findOrFail($id)->no_response_flagged_at);
    }

    public function test_new_matches_are_announced_at_most_once_a_day_per_seeker(): void
    {
        $seeker = $this->seeker();
        $first = $this->submitRequest($seeker);
        $second = $this->submitRequest($seeker, ['region_id' => $this->regionId('damascus')]);
        $this->acceptAsAdmin($first);
        $this->postJson('/api/v1/admin/requests/'.$second.'/accept')->assertOk();

        $this->publish($this->listing());
        $this->artisan('property-requests:send-match-digests')->assertSuccessful();
        $this->artisan('property-requests:send-match-digests')->assertSuccessful();
        $this->assertSame(1, $this->notificationCount($seeker->id, 'request.matches_digest'));

        // A match found later the same day waits for tomorrow's digest.
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-05T15:00:00Z'));
        $this->publish($this->listing(['price_amount' => '95000.0000']));
        $this->artisan('property-requests:send-match-digests')->assertSuccessful();
        $this->assertSame(1, $this->notificationCount($seeker->id, 'request.matches_digest'));

        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-06T09:00:00Z'));
        $this->artisan('property-requests:send-match-digests')->assertSuccessful();
        $this->assertSame(2, $this->notificationCount($seeker->id, 'request.matches_digest'));
        $this->assertDatabaseCount('property_request_match_digests', 2);

        // Nothing new: nothing sent.
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-07T09:00:00Z'));
        $this->artisan('property-requests:send-match-digests')->assertSuccessful();
        $this->assertSame(2, $this->notificationCount($seeker->id, 'request.matches_digest'));
    }

    private function publish(Listing $listing): void
    {
        event(new ListingPublished($listing->id, (string) $listing->id, true));
    }
}
