<?php

namespace Modules\PropertyRequests\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\PropertyRequests\Infrastructure\Persistence\Models\PropertyRequest;
use Tests\TestCase;

/**
 * FR-ADM-02 / UC-37 / UC-38: accept, reject, merge, assign, internal notes,
 * permissions and the assignment record scope.
 */
class RequestInboxTest extends TestCase
{
    use PropertyRequestTestHelpers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRequestFixtures();
    }

    public function test_acceptance_starts_searching_notifies_the_seeker_and_counts_one_genuine_request(): void
    {
        $seeker = $this->seeker();
        $id = $this->submitRequest($seeker);
        $admin = $this->acceptAsAdmin($id);

        $request = PropertyRequest::query()->findOrFail($id);
        $this->assertSame(PropertyRequest::STATUS_SEARCHING, $request->status);
        $this->assertSame($admin->id, $request->accepted_by);
        $this->assertSame(1, $this->notificationCount($seeker->id, 'request.accepted'));
        $this->assertSame(1, $this->analyticsCount('request.accepted', $id));
        $this->assertDatabaseHas('audit_logs', ['event_type' => 'property_request.accepted', 'target_id' => $id, 'actor_id' => $admin->id]);

        // A second acceptance is an invalid transition.
        $this->postJson('/api/v1/admin/requests/'.$id.'/accept')->assertStatus(409)
            ->assertJsonPath('error.code', 'INVALID_REQUEST_TRANSITION');
        $this->postJson('/api/v1/admin/requests/'.$id.'/reject', ['reason_code' => 'not_serious'])->assertStatus(409);

        // Edited back to review and accepted again: still one genuine request.
        $this->actingAsSeeker($seeker);
        $this->patchJson('/api/v1/mobile/requests/'.$id, ['budget_min' => '70000'])->assertOk()
            ->assertJsonPath('data.request.status', PropertyRequest::STATUS_PENDING_REVIEW);
        $this->acceptAsAdmin($id);
        $this->assertSame(1, $this->analyticsCount('request.accepted', $id));
        $this->assertSame(2, $this->notificationCount($seeker->id, 'request.accepted'));
    }

    public function test_rejection_needs_a_reason_and_notifies_the_seeker_with_it(): void
    {
        $seeker = $this->seeker();
        $id = $this->submitRequest($seeker);
        $this->signInAs('admin');

        $this->postJson('/api/v1/admin/requests/'.$id.'/reject', [])->assertUnprocessable()
            ->assertJsonValidationErrors(['reason_code'], 'error.details');
        $this->postJson('/api/v1/admin/requests/'.$id.'/reject', ['reason_code' => 'other'])->assertUnprocessable()
            ->assertJsonValidationErrors(['note'], 'error.details');

        $this->postJson('/api/v1/admin/requests/'.$id.'/reject', ['reason_code' => 'other', 'note' => 'Budget is unrealistic for the area'])->assertOk()
            ->assertJsonPath('data.request.status', PropertyRequest::STATUS_REJECTED)
            ->assertJsonPath('data.request.rejection.reason_code', 'other');

        $notification = DB::table('notifications_inbox')->where('recipient_id', $seeker->id)->where('type', 'request.rejected')->first();
        $this->assertNotNull($notification);
        $this->assertStringContainsString('Budget is unrealistic for the area', (string) json_decode((string) $notification->data, true)['reason_en']);
        $this->assertSame(0, $this->analyticsCount('request.accepted', $id));
        $this->postJson('/api/v1/admin/requests/'.$id.'/accept')->assertStatus(409);
    }

    public function test_an_unrealistic_budget_is_a_rejection_reason_with_its_own_wording(): void
    {
        $seeker = $this->seeker();
        $id = $this->submitRequest($seeker);
        $this->signInAs('admin');

        $this->postJson('/api/v1/admin/requests/'.$id.'/reject', ['reason_code' => 'unrealistic_budget'])->assertOk()
            ->assertJsonPath('data.request.status', PropertyRequest::STATUS_REJECTED)
            ->assertJsonPath('data.request.rejection.reason_code', 'unrealistic_budget');

        $notification = DB::table('notifications_inbox')->where('recipient_id', $seeker->id)->where('type', 'request.rejected')->first();
        $this->assertNotNull($notification);
        $data = json_decode((string) $notification->data, true);
        $this->assertSame('الميزانية أقل بكثير من أسعار المنطقة', $data['reason_ar']);
        $this->assertSame('Budget far below prices in the area', $data['reason_en']);
    }

    public function test_merge_joins_a_pending_duplicate_of_the_same_seeker_and_keeps_both_timelines(): void
    {
        $seeker = $this->seeker();
        $target = $this->submitRequest($seeker);
        $duplicate = $this->submitRequest($seeker);
        $otherSeekerRequest = $this->submitRequest($this->seeker());
        $this->signInAs('admin');

        $this->postJson('/api/v1/admin/requests/'.$duplicate.'/merge', ['target_request_id' => $duplicate])->assertUnprocessable()
            ->assertJsonPath('error.code', 'MERGE_SAME_REQUEST');
        $this->postJson('/api/v1/admin/requests/'.$duplicate.'/merge', ['target_request_id' => $otherSeekerRequest])->assertUnprocessable()
            ->assertJsonPath('error.code', 'MERGE_DIFFERENT_SEEKER');

        $this->postJson('/api/v1/admin/requests/'.$target.'/accept')->assertOk();
        // An accepted request already counted as genuine; it cannot be the merged duplicate.
        $this->postJson('/api/v1/admin/requests/'.$target.'/merge', ['target_request_id' => $duplicate])->assertStatus(409)
            ->assertJsonPath('error.code', 'MERGE_SOURCE_NOT_PENDING');

        $this->postJson('/api/v1/admin/requests/'.$duplicate.'/merge', ['target_request_id' => $target])->assertOk()
            ->assertJsonPath('data.request.id', $target)
            ->assertJsonPath('data.merged_request.status', PropertyRequest::STATUS_CLOSED)
            ->assertJsonPath('data.merged_request.closure.reason', PropertyRequest::CLOSURE_MERGED)
            ->assertJsonPath('data.merged_request.closure.merged_into_id', $target);

        $this->getJson('/api/v1/admin/requests/'.$target)->assertOk()
            ->assertJsonPath('data.merged_requests.0.id', $duplicate);
        $this->assertDatabaseHas('property_request_events', ['request_id' => $duplicate, 'event_type' => 'request.submitted']);
        $this->assertDatabaseHas('property_request_events', ['request_id' => $duplicate, 'event_type' => 'request.merged_into']);
        $this->assertDatabaseHas('property_request_events', ['request_id' => $target, 'event_type' => 'request.merged_from']);
        $this->assertDatabaseHas('audit_logs', ['event_type' => 'property_request.merged', 'target_id' => $duplicate]);

        // The merged duplicate never becomes a genuine request.
        $this->postJson('/api/v1/admin/requests/'.$duplicate.'/accept')->assertStatus(409);
        $this->assertSame(0, $this->analyticsCount('request.accepted', $duplicate));
        $this->assertSame(1, $this->analyticsCount('request.accepted'));

        $this->actingAsSeeker($seeker);
        $this->getJson('/api/v1/mobile/requests/'.$duplicate)->assertOk()
            ->assertJsonPath('data.request.status', PropertyRequest::STATUS_CLOSED)
            ->assertJsonPath('data.request.closure.merged_into_reference', PropertyRequest::query()->findOrFail($target)->reference);
    }

    /**
     * GAP-018 decision (2026-12-21): follow-up reviews new unassigned requests
     * and works the ones assigned to them; another employee's request stays
     * invisible, and post-review work needs the assignment.
     */
    public function test_follow_up_reviews_new_unassigned_requests_and_works_only_their_own(): void
    {
        $seeker = $this->seeker();
        $id = $this->submitRequest($seeker);
        $othersId = $this->submitRequest($seeker);
        $followUp = $this->staffWithRole('follow_up');
        $colleague = $this->staffWithRole('follow_up');

        $admin = $this->signInAs('admin');
        $this->postJson('/api/v1/admin/requests/'.$othersId.'/assign', ['staff_id' => $colleague->id])->assertOk();
        $this->assertDatabaseHas('notifications_inbox', ['recipient_type' => 'staff', 'recipient_id' => $colleague->id, 'type' => 'request.assigned']);
        $this->assertDatabaseHas('audit_logs', ['event_type' => 'property_request.assigned', 'actor_id' => $admin->id, 'target_id' => $othersId]);
        // Repeating the same assignment notifies nobody again.
        $this->postJson('/api/v1/admin/requests/'.$othersId.'/assign', ['staff_id' => $colleague->id])->assertOk();
        $this->assertSame(1, $this->notificationCount($colleague->id, 'request.assigned'));

        $this->signIn($followUp);
        // The new unassigned request is in the review queue; the colleague's is not.
        $this->getJson('/api/v1/admin/requests')->assertOk()->assertJsonCount(1, 'data.items')->assertJsonPath('data.items.0.id', $id);
        $this->getJson('/api/v1/admin/requests/'.$othersId)->assertNotFound();
        $this->postJson('/api/v1/admin/requests/'.$othersId.'/accept')->assertNotFound();
        // Assignment needs requests.assign, which follow-up does not hold.
        $this->postJson('/api/v1/admin/requests/'.$id.'/assign', ['staff_id' => $followUp->id])->assertForbidden();
        // Post-review work and the phone reveal need the assignment.
        $this->postJson('/api/v1/admin/requests/'.$id.'/seeker-phone/reveal', ['purpose' => 'follow up the request'])->assertNotFound();

        // Accepting a new unassigned request makes the reviewer its assignee.
        $this->getJson('/api/v1/admin/requests/'.$id)->assertOk()->assertJsonPath('data.request.id', $id);
        $this->postJson('/api/v1/admin/requests/'.$id.'/accept')->assertOk()
            ->assertJsonPath('data.request.status', PropertyRequest::STATUS_SEARCHING)
            ->assertJsonPath('data.request.assigned_staff.id', $followUp->id);
        $this->getJson('/api/v1/admin/requests/'.$id)->assertOk();
        $this->assertSame(0, $this->notificationCount($followUp->id, 'request.assigned'));
    }

    public function test_only_staff_able_to_work_requests_can_be_assigned(): void
    {
        $id = $this->submitRequest($this->seeker());
        $sales = $this->staffWithRole('sales');
        $this->signInAs('admin');

        $this->postJson('/api/v1/admin/requests/'.$id.'/assign', ['staff_id' => $sales->id])->assertUnprocessable()
            ->assertJsonPath('error.code', 'ASSIGNEE_NOT_ELIGIBLE');
        $this->postJson('/api/v1/admin/requests/'.$id.'/assign', ['staff_id' => '00000000-0000-4000-8000-000000000000'])->assertUnprocessable()
            ->assertJsonPath('error.code', 'ASSIGNEE_NOT_ELIGIBLE');
    }

    public function test_roles_without_request_permissions_cannot_read_a_seekers_request(): void
    {
        $seeker = $this->seeker();
        $id = $this->submitRequest($seeker);

        foreach (['sales', 'reviewer', 'support'] as $role) {
            $this->signInAs($role);
            $this->getJson('/api/v1/admin/requests')->assertForbidden();
            $this->getJson('/api/v1/admin/requests/'.$id)->assertForbidden();
            $this->getJson('/api/v1/admin/requests/'.$id.'/matches')->assertForbidden();
            $this->postJson('/api/v1/admin/requests/'.$id.'/accept')->assertForbidden();
            $this->postJson('/api/v1/admin/requests/'.$id.'/offers', ['listing_ids' => [$this->listing()->id]])->assertForbidden();
        }

        // Support may reveal numbers in general, but this request is outside its scope.
        $this->signInAs('support');
        $this->postJson('/api/v1/admin/requests/'.$id.'/seeker-phone/reveal', ['purpose' => 'Follow up call'])->assertNotFound();
        $this->assertDatabaseCount('sensitive_access_logs', 0);
    }

    public function test_internal_notes_and_the_seeker_number_stay_inside_the_dashboard(): void
    {
        $seeker = $this->seeker();
        $id = $this->submitRequest($seeker);
        $followUp = $this->staffWithRole('follow_up');
        $this->signInAs('admin');
        $this->postJson('/api/v1/admin/requests/'.$id.'/assign', ['staff_id' => $followUp->id])->assertOk();

        $this->signIn($followUp);
        $this->postJson('/api/v1/admin/requests/'.$id.'/notes', ['body' => 'Seeker sounded hesitant on the phone'])->assertCreated()
            ->assertJsonPath('data.event.visible_to_seeker', false);

        $detail = $this->getJson('/api/v1/admin/requests/'.$id)->assertOk();
        $content = (string) $detail->getContent();
        $this->assertStringContainsString('Seeker sounded hesitant on the phone', $content);
        $this->assertStringNotContainsString($seeker->phone, $content);
        // NFR-PRV-02: the number is shown masked by default, so a nameless seeker is still recognisable.
        $masked = (string) $detail->json('data.request.seeker.phone_masked');
        $this->assertStringStartsWith(substr($seeker->phone, 0, 4), $masked);
        $this->assertStringEndsWith(substr($seeker->phone, -2), $masked);
        $this->assertStringContainsString('*', $masked);
        $this->getJson('/api/v1/admin/requests')->assertOk()->assertJsonPath('data.items.0.seeker.phone_masked', $masked);

        // UC-38 A1: an assigned follow-up employee reveals the number with an access record.
        $this->postJson('/api/v1/admin/requests/'.$id.'/seeker-phone/reveal', ['purpose' => 'Arrange a viewing'])->assertOk()
            ->assertJsonPath('data.phone', $seeker->phone);
        $this->assertDatabaseHas('sensitive_access_logs', ['actor_id' => $followUp->id, 'target_id' => $seeker->id, 'field' => 'phone']);

        $this->actingAsSeeker($seeker);
        $seekerView = (string) $this->getJson('/api/v1/mobile/requests/'.$id)->assertOk()->getContent();
        $this->assertStringNotContainsString('hesitant', $seekerView);
        $this->assertStringNotContainsString('note.added', $seekerView);
        $this->assertStringNotContainsString('request.assigned', $seekerView);
        $this->assertStringNotContainsString($followUp->id, $seekerView);
    }

    public function test_follow_up_closes_an_assigned_request_with_a_reason(): void
    {
        $seeker = $this->seeker();
        $id = $this->submitRequest($seeker);
        $followUp = $this->staffWithRole('follow_up');
        $this->acceptAsAdmin($id);
        $this->postJson('/api/v1/admin/requests/'.$id.'/assign', ['staff_id' => $followUp->id])->assertOk();

        $this->signIn($followUp);
        $this->postJson('/api/v1/admin/requests/'.$id.'/close', ['reason' => 'found_via_inside'])->assertOk()
            ->assertJsonPath('data.request.status', PropertyRequest::STATUS_CLOSED)
            ->assertJsonPath('data.request.closure.closed_by', 'staff');
        $this->assertSame(1, $this->notificationCount($seeker->id, 'request.closed'));
        $this->postJson('/api/v1/admin/requests/'.$id.'/accept')->assertStatus(409);
    }

    public function test_inbox_filters_and_staff_counters_follow_the_record_scope(): void
    {
        $seeker = $this->seeker();
        $pending = $this->submitRequest($seeker);
        $assigned = $this->submitRequest($seeker);
        $followUp = $this->staffWithRole('follow_up');
        $this->signInAs('admin');
        $this->postJson('/api/v1/admin/requests/'.$assigned.'/assign', ['staff_id' => $followUp->id])->assertOk();

        $this->getJson('/api/v1/admin/requests?status=pending_review')->assertOk()->assertJsonCount(2, 'data.items');
        $this->getJson('/api/v1/admin/requests?unassigned=1')->assertOk()->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.id', $pending);
        $this->getJson('/api/v1/admin/requests?assigned_staff_id='.$followUp->id)->assertOk()->assertJsonCount(1, 'data.items');
        $this->getJson('/api/v1/admin/requests?status=bogus')->assertUnprocessable();
        $this->getJson('/api/v1/admin/notifications/counters')->assertOk()
            ->assertJsonPath('data.counters.property_requests_pending_review', 2);

        // Follow-up counts its assigned request plus the new unassigned one it can review.
        $this->signIn($followUp);
        $this->getJson('/api/v1/admin/notifications/counters')->assertOk()
            ->assertJsonPath('data.counters.property_requests_pending_review', 2)
            ->assertJsonPath('data.counters.property_requests_new_responses', 0);

        $this->signInAs('sales');
        $this->getJson('/api/v1/admin/notifications/counters')->assertOk()
            ->assertJsonMissingPath('data.counters.property_requests_pending_review');
    }

    public function test_the_matching_margin_is_an_audited_administrator_setting(): void
    {
        $this->signInAs('follow_up');
        $this->getJson('/api/v1/admin/requests/settings')->assertForbidden();
        $this->putJson('/api/v1/admin/requests/settings', ['match_budget_margin_percent' => 20])->assertForbidden();

        $admin = $this->signInAs('admin');
        $this->getJson('/api/v1/admin/requests/settings')->assertOk()
            ->assertJsonPath('data.settings.match_budget_margin_percent', 10);
        $this->putJson('/api/v1/admin/requests/settings', ['match_budget_margin_percent' => 80])->assertUnprocessable();
        $this->putJson('/api/v1/admin/requests/settings', ['match_budget_margin_percent' => 20])->assertOk()
            ->assertJsonPath('data.settings.match_budget_margin_percent', 20);
        $this->assertDatabaseHas('audit_logs', ['event_type' => 'property_request_settings.updated', 'actor_id' => $admin->id]);
    }
}
