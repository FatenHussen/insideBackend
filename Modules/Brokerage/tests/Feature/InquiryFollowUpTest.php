<?php

namespace Modules\Brokerage\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\AccessControl\Database\Seeders\AccessControlDatabaseSeeder;
use Modules\Brokerage\Infrastructure\Persistence\Models\BrokerageConsent;
use Modules\Brokerage\Infrastructure\Persistence\Models\BrokerageTermsVersion;
use Modules\Catalog\Database\Seeders\PropertyReferenceSeeder;
use Modules\Catalog\Infrastructure\Persistence\Models\PropertyPurpose;
use Modules\Identity\Infrastructure\Persistence\Models\User;
use Modules\Listings\Infrastructure\Persistence\Models\Listing;
use Tests\TestCase;

/**
 * FR-ADM-03 / UC-39: assignment and record scope, strictly sequential stages,
 * the deal with its exact value and accepted terms version, the manually
 * entered commission and its one-time offline collection, and the logged
 * number reveal (BR-34).
 */
class InquiryFollowUpTest extends TestCase
{
    use InquiryTestHelpers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(AccessControlDatabaseSeeder::class);
    }

    public function test_assignment_scopes_the_inquiry_to_the_assigned_follow_up_employee(): void
    {
        $inquiryId = $this->newInquiry();
        $assignee = $this->staffWithRole('follow_up');
        $colleague = $this->staffWithRole('follow_up');

        // The new inquiry waits in the unassigned queue (FR-SRCH-06 AC-3).
        $this->signInAdmin();
        $this->getJson('/api/v1/admin/inquiries?assignment=unassigned')->assertOk()
            ->assertJsonPath('data.items.data.0.id', $inquiryId)
            ->assertJsonPath('data.items.data.0.assigned_staff', null);
        $this->getJson('/api/v1/admin/notifications/counters')->assertOk()
            ->assertJsonPath('data.counters.inquiries_unassigned', 1);

        $this->postJson('/api/v1/admin/inquiries/'.$inquiryId.'/assign', ['staff_id' => $assignee->id])->assertOk()
            ->assertJsonPath('data.inquiry.assigned_staff.id', $assignee->id);
        // Repeating the same assignment neither duplicates the timeline nor re-notifies.
        $this->postJson('/api/v1/admin/inquiries/'.$inquiryId.'/assign', ['staff_id' => $assignee->id])->assertOk();
        $this->assertSame(1, DB::table('brokerage_inquiry_activities')->where('inquiry_id', $inquiryId)->where('type', 'assigned')->count());
        $this->assertSame(1, DB::table('notifications_inbox')->where('recipient_type', 'staff')->where('recipient_id', $assignee->id)->where('type', 'inquiry.assigned')->count());
        $this->assertDatabaseHas('audit_logs', ['event_type' => 'inquiry.assigned', 'target_id' => $inquiryId]);

        $this->signIn($assignee);
        $this->getJson('/api/v1/admin/inquiries')->assertOk()->assertJsonPath('data.items.data.0.id', $inquiryId);
        $this->getJson('/api/v1/admin/inquiries/'.$inquiryId)->assertOk()->assertJsonPath('data.inquiry.stage', 'new');
        $this->getJson('/api/v1/admin/notifications/counters')->assertOk()
            ->assertJsonPath('data.counters.inquiries_assigned_open', 1)
            ->assertJsonMissingPath('data.counters.inquiries_unassigned');

        // Another follow-up employee cannot see or act on it: not found, not forbidden.
        $this->signIn($colleague);
        $this->assertSame([], $this->getJson('/api/v1/admin/inquiries')->assertOk()->json('data.items.data'));
        $this->getJson('/api/v1/admin/inquiries/'.$inquiryId)->assertNotFound();
        $this->postJson('/api/v1/admin/inquiries/'.$inquiryId.'/stage', ['stage' => 'contacted'])->assertNotFound();
        $this->postJson('/api/v1/admin/inquiries/'.$inquiryId.'/seeker/reveal', ['purpose' => 'Call the seeker'])->assertNotFound();
        // Follow-up does not hold inquiries.assign.
        $this->postJson('/api/v1/admin/inquiries/'.$inquiryId.'/assign', ['staff_id' => $colleague->id])->assertForbidden();
    }

    public function test_roles_without_inquiry_permissions_are_forbidden_and_ineligible(): void
    {
        $inquiryId = $this->newInquiry();
        $reviewer = $this->staffWithRole('reviewer');
        $sales = $this->staffWithRole('sales');

        foreach ([$reviewer, $sales] as $staff) {
            $this->signIn($staff);
            $this->getJson('/api/v1/admin/inquiries')->assertForbidden();
            $this->getJson('/api/v1/admin/inquiries/'.$inquiryId)->assertForbidden();
            $this->postJson('/api/v1/admin/inquiries/'.$inquiryId.'/stage', ['stage' => 'contacted'])->assertForbidden();
            $this->getJson('/api/v1/admin/brokerage-reports/monthly?month='.now()->format('Y-m'))->assertForbidden();
        }

        // Only a staff member holding inquiries.view can be assigned.
        $this->signInAdmin();
        $this->postJson('/api/v1/admin/inquiries/'.$inquiryId.'/assign', ['staff_id' => $reviewer->id])
            ->assertStatus(422)->assertJsonPath('error.code', 'INQUIRY_ASSIGNEE_INELIGIBLE');
        $this->postJson('/api/v1/admin/inquiries/'.$inquiryId.'/assign', ['staff_id' => (string) Str::uuid()])
            ->assertStatus(422)->assertJsonPath('error.code', 'INQUIRY_ASSIGNEE_INELIGIBLE');

        // A customer token never reaches the staff queue.
        $this->actingAsCustomer(User::factory()->create());
        $this->getJson('/api/v1/admin/inquiries')->assertUnauthorized();
    }

    public function test_stages_advance_one_step_at_a_time_and_terminal_stages_are_final(): void
    {
        $inquiryId = $this->newInquiry();
        $admin = $this->signInAdmin();
        $stage = fn (array $payload) => $this->postJson('/api/v1/admin/inquiries/'.$inquiryId.'/stage', $payload);

        $stage(['stage' => 'viewing'])->assertStatus(409)->assertJsonPath('error.code', 'INQUIRY_INVALID_STAGE_TRANSITION');
        $stage(['stage' => 'contacted', 'note' => 'Called the seeker'])->assertOk()->assertJsonPath('data.inquiry.stage', 'contacted');
        $stage(['stage' => 'contacted'])->assertStatus(409)->assertJsonPath('error.code', 'INQUIRY_INVALID_STAGE_TRANSITION');
        $stage(['stage' => 'negotiation'])->assertStatus(409)->assertJsonPath('error.code', 'INQUIRY_INVALID_STAGE_TRANSITION');
        $stage(['stage' => 'viewing'])->assertOk();
        $stage(['stage' => 'deal'])->assertStatus(409)->assertJsonPath('error.code', 'INQUIRY_DEAL_REQUIRES_RECORD');
        $stage(['stage' => 'new'])->assertUnprocessable();
        $stage(['stage' => 'closed_without_deal'])->assertUnprocessable();

        $closed = $stage(['stage' => 'closed_without_deal', 'reason' => 'Seeker bought elsewhere'])->assertOk()
            ->assertJsonPath('data.inquiry.stage', 'closed_without_deal')
            ->assertJsonPath('data.inquiry.close_reason', 'Seeker bought elsewhere');

        $stage(['stage' => 'negotiation'])->assertStatus(409)->assertJsonPath('error.code', 'INQUIRY_CLOSED');
        $stage(['stage' => 'closed_without_deal', 'reason' => 'Again'])->assertStatus(409)->assertJsonPath('error.code', 'INQUIRY_CLOSED');

        // Every change is on the timeline with actor and time.
        $timeline = array_values(array_filter($closed->json('data.inquiry.timeline'), fn (array $entry): bool => $entry['type'] === 'stage_changed'));
        $this->assertSame([['new', 'contacted'], ['contacted', 'viewing'], ['viewing', 'closed_without_deal']],
            array_map(fn (array $entry): array => [$entry['from_stage'], $entry['to_stage']], $timeline));
        $this->assertSame($admin->id, $timeline[0]['actor_id']);
        $this->assertSame('Called the seeker', $timeline[0]['note']);
        $this->assertNotNull($timeline[0]['occurred_at']);
        $this->assertDatabaseHas('brokerage_inquiries', ['id' => $inquiryId, 'open_key' => null]);
    }

    public function test_deal_is_recorded_from_negotiation_with_exact_value_and_accepted_terms_version(): void
    {
        $listing = $this->ownerListing();
        $termsVersion = $this->consentedRevisionFor($listing);
        $inquiryId = $this->inquiryFor(User::factory()->create(), $listing);
        $followUp = $this->staffWithRole('follow_up');
        $this->signInAdmin();
        $this->postJson('/api/v1/admin/inquiries/'.$inquiryId.'/assign', ['staff_id' => $followUp->id])->assertOk();

        // The assigned follow-up employee works the inquiry through to the deal.
        $this->signIn($followUp);
        $this->postJson('/api/v1/admin/inquiries/'.$inquiryId.'/deal', $this->dealPayload())
            ->assertStatus(409)->assertJsonPath('error.code', 'DEAL_NOT_ALLOWED_AT_STAGE');
        $this->advanceToNegotiation($inquiryId);

        $this->postJson('/api/v1/admin/inquiries/'.$inquiryId.'/deal', $this->dealPayload(['deal_value' => 98765432.1234]))->assertUnprocessable();
        $this->postJson('/api/v1/admin/inquiries/'.$inquiryId.'/deal', $this->dealPayload(['deal_value' => '0']))->assertUnprocessable();
        $this->postJson('/api/v1/admin/inquiries/'.$inquiryId.'/deal', $this->dealPayload(['deal_value' => '1.23456']))->assertUnprocessable();
        $this->postJson('/api/v1/admin/inquiries/'.$inquiryId.'/deal', $this->dealPayload(['currency' => 'EUR']))->assertUnprocessable();
        $this->postJson('/api/v1/admin/inquiries/'.$inquiryId.'/deal', $this->dealPayload(['commission_percentage' => '2.5']))->assertUnprocessable();
        $this->postJson('/api/v1/admin/inquiries/'.$inquiryId.'/deal', $this->dealPayload(['deal_date' => now()->addDay()->toDateString()]))->assertUnprocessable();

        $response = $this->postJson('/api/v1/admin/inquiries/'.$inquiryId.'/deal', $this->dealPayload())->assertCreated()
            ->assertJsonPath('data.deal.deal_value', '98765432.1234')
            ->assertJsonPath('data.deal.currency', 'USD')
            ->assertJsonPath('data.deal.terms_version_id', $termsVersion->id)
            ->assertJsonPath('data.deal.terms_version_number', 1)
            ->assertJsonPath('data.deal.responsible_staff_id', $followUp->id)
            ->assertJsonPath('data.inquiry.stage', 'deal')
            ->assertJsonPath('data.inquiry.deal.deal_value', '98765432.1234');
        $response->assertJsonMissingPath('data.deal.commission_percentage');

        $this->postJson('/api/v1/admin/inquiries/'.$inquiryId.'/deal', $this->dealPayload())
            ->assertStatus(409)->assertJsonPath('error.code', 'DEAL_ALREADY_RECORDED');
        $this->postJson('/api/v1/admin/inquiries/'.$inquiryId.'/stage', ['stage' => 'closed_without_deal', 'reason' => 'Changed mind'])
            ->assertStatus(409)->assertJsonPath('error.code', 'INQUIRY_CLOSED');

        $this->assertDatabaseCount('brokerage_deals', 1);
        $this->assertSame(1, DB::table('analytics_events')->where('event_type', 'deal.recorded')->count());
        $this->assertDatabaseHas('audit_logs', ['event_type' => 'deal.recorded', 'actor_id' => $followUp->id]);
        // UC-39 step 7: a listing with no rent purpose leaves the market as sold.
        $this->assertDatabaseHas('listings', ['id' => $listing->id, 'archive_reason' => 'sold']);
        $this->assertNotNull($listing->fresh()?->archived_at);
        $this->assertDatabaseHas('audit_logs', ['event_type' => 'listing.archived', 'target_id' => $listing->id, 'actor_id' => $followUp->id]);
    }

    public function test_a_deal_on_a_rental_archives_it_as_rented_and_leaves_an_archived_listing_alone(): void
    {
        $this->seed(PropertyReferenceSeeder::class);
        $rental = $this->ownerListing(['purpose_id' => PropertyPurpose::query()->where('code', 'rent')->value('id')]);
        $rentalInquiry = $this->inquiryFor(User::factory()->create(), $rental);
        $alreadySold = $this->ownerListing();
        $soldInquiry = $this->inquiryFor(User::factory()->create(), $alreadySold);
        $this->signInAdmin();

        $this->advanceToNegotiation($rentalInquiry);
        $this->recordDeal($rentalInquiry);
        $this->assertDatabaseHas('listings', ['id' => $rental->id, 'archive_reason' => 'rented']);

        // The owner archived it after the inquiry; the deal is still recorded and the archive kept.
        $this->advanceToNegotiation($soldInquiry);
        $alreadySold->forceFill(['archived_at' => now()->subHour(), 'archive_reason' => 'sold'])->save();
        $this->recordDeal($soldInquiry);
        $this->assertDatabaseHas('listings', ['id' => $alreadySold->id, 'archive_reason' => 'sold']);
        $this->assertSame(0, DB::table('audit_logs')->where('event_type', 'listing.archived')->where('target_id', $alreadySold->id)->count());
    }

    public function test_deal_without_owner_consent_records_no_terms_version(): void
    {
        $inquiryId = $this->newInquiry();
        $this->signInAdmin();
        $this->advanceToNegotiation($inquiryId);

        $this->postJson('/api/v1/admin/inquiries/'.$inquiryId.'/deal', $this->dealPayload())->assertCreated()
            ->assertJsonPath('data.deal.terms_version_id', null)
            ->assertJsonPath('data.deal.terms_version_number', null);
    }

    public function test_commission_moves_from_due_to_collected_once(): void
    {
        $inquiryId = $this->newInquiry();
        $admin = $this->signInAdmin();

        $this->postJson('/api/v1/admin/inquiries/'.$inquiryId.'/commission', ['amount' => '1250.5000', 'currency' => 'SYP'])
            ->assertStatus(409)->assertJsonPath('error.code', 'COMMISSION_REQUIRES_DEAL');
        $this->postJson('/api/v1/admin/inquiries/'.$inquiryId.'/commission/collect', ['collected_at' => now()->toDateString(), 'method_note' => 'Cash at office'])
            ->assertStatus(409)->assertJsonPath('error.code', 'COMMISSION_NOT_RECORDED');

        $this->advanceToNegotiation($inquiryId);
        $this->recordDeal($inquiryId);

        $this->postJson('/api/v1/admin/inquiries/'.$inquiryId.'/commission', ['amount' => '1250.5', 'currency' => 'SYP', 'percentage' => '2'])->assertUnprocessable();
        $this->postJson('/api/v1/admin/inquiries/'.$inquiryId.'/commission', ['amount' => '1250.5', 'currency' => 'SYP', 'status' => 'collected'])->assertUnprocessable();
        $this->postJson('/api/v1/admin/inquiries/'.$inquiryId.'/commission', ['amount' => '1250.5', 'currency' => 'SYP'])->assertCreated()
            ->assertJsonPath('data.commission.status', 'due')
            ->assertJsonPath('data.commission.amount', '1250.5000')
            ->assertJsonPath('data.commission.currency', 'SYP')
            ->assertJsonPath('data.commission.collected_at', null);
        $this->postJson('/api/v1/admin/inquiries/'.$inquiryId.'/commission', ['amount' => '999', 'currency' => 'USD'])
            ->assertStatus(409)->assertJsonPath('error.code', 'COMMISSION_ALREADY_RECORDED');

        $collectedOn = now()->subDay()->toDateString();
        // Without an amount the whole balance is collected (instalments: CommissionLedgerTest).
        $this->postJson('/api/v1/admin/inquiries/'.$inquiryId.'/commission/collect', ['collected_at' => $collectedOn, 'method_note' => 'Cash at office'])->assertOk()
            ->assertJsonPath('data.commission.status', 'collected')
            ->assertJsonPath('data.commission.collected_at', $collectedOn)
            ->assertJsonPath('data.commission.collected_by', $admin->id)
            ->assertJsonPath('data.commission.collection_method_note', 'Cash at office');

        // A retry, even with different details, never records a second collection.
        $this->postJson('/api/v1/admin/inquiries/'.$inquiryId.'/commission/collect', ['collected_at' => now()->toDateString(), 'method_note' => 'Bank transfer'])
            ->assertStatus(409)->assertJsonPath('error.code', 'COMMISSION_ALREADY_COLLECTED');

        $this->assertDatabaseCount('brokerage_commissions', 1);
        $commission = DB::table('brokerage_commissions')->first();
        $this->assertNotNull($commission);
        $this->assertStringStartsWith($collectedOn, (string) $commission->collected_at);
        $this->assertSame('Cash at office', $commission->collection_method_note);
        $this->assertSame(1, DB::table('brokerage_inquiry_activities')->where('inquiry_id', $inquiryId)->where('type', 'commission_collected')->count());
        $this->assertSame(1, DB::table('analytics_events')->where('event_type', 'commission.collected')->count());
        $this->assertSame(1, DB::table('audit_logs')->where('event_type', 'commission.collected')->count());
    }

    public function test_staff_views_mask_numbers_and_reveal_requires_permission_assignment_and_purpose(): void
    {
        $listing = $this->ownerListing();
        $owner = User::query()->findOrFail($listing->owner_user_id);
        $seeker = User::factory()->create();
        $inquiryId = $this->inquiryFor($seeker, $listing);
        $followUp = $this->staffWithRole('follow_up');
        $this->signInAdmin();
        $this->postJson('/api/v1/admin/inquiries/'.$inquiryId.'/assign', ['staff_id' => $followUp->id])->assertOk();

        $this->signIn($followUp);
        $detail = $this->getJson('/api/v1/admin/inquiries/'.$inquiryId)->assertOk()
            ->assertJsonPath('data.inquiry.seeker.phone_masked', str_repeat('*', strlen($seeker->phone) - 3).substr($seeker->phone, -3))
            ->assertJsonPath('data.inquiry.owner.display_name', $owner->display_name);
        $this->assertStringNotContainsString($seeker->phone, (string) $detail->getContent());
        $this->assertStringNotContainsString($owner->phone, (string) $detail->getContent());

        $this->postJson('/api/v1/admin/inquiries/'.$inquiryId.'/seeker/reveal', [])->assertUnprocessable();
        $this->postJson('/api/v1/admin/inquiries/'.$inquiryId.'/seeker/reveal', ['purpose' => 'Arrange a viewing'])->assertOk()
            ->assertJsonPath('data.phone', $seeker->phone)
            ->assertHeader('Cache-Control', 'no-store, private');
        $this->postJson('/api/v1/admin/inquiries/'.$inquiryId.'/owner/reveal', ['purpose' => 'Confirm viewing time with owner'])->assertOk()
            ->assertJsonPath('data.phone', $owner->phone);

        $this->assertDatabaseHas('sensitive_access_logs', [
            'actor_id' => $followUp->id, 'target_type' => 'customer', 'target_id' => $seeker->id,
            'field' => 'phone', 'purpose' => 'Arrange a viewing',
        ]);
        $this->assertDatabaseHas('sensitive_access_logs', [
            'actor_id' => $followUp->id, 'target_id' => $owner->id, 'purpose' => 'Confirm viewing time with owner',
        ]);
        $this->assertSame(2, DB::table('sensitive_access_logs')->whereNotNull('request_id')->count());
        $this->assertDatabaseHas('audit_logs', ['event_type' => 'inquiry.seeker_phone_revealed', 'target_id' => $inquiryId]);
        $this->assertDatabaseHas('audit_logs', ['event_type' => 'inquiry.owner_phone_revealed', 'target_id' => $inquiryId]);

        // Without sensitive_data.reveal the endpoint is forbidden, and nothing is logged.
        $this->signIn($this->staffWithRole('reviewer'));
        $this->postJson('/api/v1/admin/inquiries/'.$inquiryId.'/seeker/reveal', ['purpose' => 'Curious'])->assertForbidden();
        // Another follow-up employee holds the permission but not the assignment.
        $this->signIn($this->staffWithRole('follow_up'));
        $this->postJson('/api/v1/admin/inquiries/'.$inquiryId.'/owner/reveal', ['purpose' => 'Curious'])->assertNotFound();
        $this->assertSame(2, DB::table('sensitive_access_logs')->count());
    }

    public function test_recontact_on_an_assigned_inquiry_notifies_the_assignee_once_per_contact(): void
    {
        $listing = $this->ownerListing();
        $seeker = User::factory()->create();
        $inquiryId = $this->inquiryFor($seeker, $listing);
        $followUp = $this->staffWithRole('follow_up');
        $this->signInAdmin();
        $this->postJson('/api/v1/admin/inquiries/'.$inquiryId.'/assign', ['staff_id' => $followUp->id])->assertOk();

        $this->actingAsCustomer($seeker);
        $this->postJson('/api/v1/mobile/inquiries', ['listing_id' => $listing->id, 'channel' => 'call'])->assertOk()->assertJsonPath('data.recontact', true);
        $this->postJson('/api/v1/mobile/inquiries', ['listing_id' => $listing->id, 'channel' => 'call'])->assertOk();

        $this->assertSame(2, DB::table('notifications_inbox')->where('recipient_id', $followUp->id)->where('type', 'inquiry.recontacted')->count());
        $this->assertDatabaseHas('brokerage_inquiries', ['id' => $inquiryId, 'contact_count' => 3]);
    }

    /**
     * A published terms version accepted by the listing owner and attached to
     * the listing's approved revision, as the Listings publication flow does.
     */
    private function consentedRevisionFor(Listing $listing): BrokerageTermsVersion
    {
        $author = $this->staffWithRole('admin');
        $version = new BrokerageTermsVersion;
        $version->forceFill([
            'version_number' => 1,
            'title_ar' => 'شروط الوساطة', 'title_en' => 'Brokerage terms',
            'body_ar' => 'نص شروط الوساطة', 'body_en' => 'Brokerage terms body',
            'status' => BrokerageTermsVersion::STATUS_PUBLISHED,
            'body_hash' => hash('sha256', 'terms'),
            'published_at' => now(),
            'created_by' => $author->id,
        ])->save();

        $consent = BrokerageConsent::query()->create([
            'terms_version_id' => $version->id,
            'user_id' => $listing->owner_user_id,
            'version_number' => 1,
            'accepted_body_hash' => $version->body_hash,
            'accepted_at' => now(),
        ]);

        $revisionId = (string) Str::uuid();
        DB::table('listing_revisions')->insert([
            'id' => $revisionId,
            'listing_id' => $listing->id,
            'revision_number' => 1,
            'status' => 'approved',
            'payload' => '{}',
            'created_by_user_id' => $listing->owner_user_id,
            'brokerage_consent_id' => $consent->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $listing->forceFill(['approved_revision_id' => $revisionId])->save();

        return $version;
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function dealPayload(array $overrides = []): array
    {
        return $overrides + [
            'deal_value' => '98765432.1234',
            'currency' => 'USD',
            'deal_date' => now()->toDateString(),
            'note' => 'Sale agreed offline',
        ];
    }
}
