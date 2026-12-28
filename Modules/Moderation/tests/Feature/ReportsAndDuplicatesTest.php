<?php

namespace Modules\Moderation\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Audit\Infrastructure\Persistence\Models\AuditLog;
use Modules\Identity\Infrastructure\Persistence\Models\User;
use Modules\Listings\Infrastructure\Persistence\Models\Listing;
use Modules\Listings\Infrastructure\Persistence\Models\ListingImage;
use Modules\Listings\Tests\Feature\ListingTestHelpers;
use Modules\Moderation\Application\Services\DuplicateDetector;
use Tests\TestCase;

/** FR-SRCH-09 reports, FR-LST-10 duplicates and FR-LST-04 AC-2 rejection reasons. */
class ReportsAndDuplicatesTest extends TestCase
{
    use ListingTestHelpers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpListingWorld();
    }

    public function test_a_user_reports_a_listing_once_per_reason_and_staff_can_hide_it(): void
    {
        $id = $this->submitListing(User::factory()->create());
        $this->approve($id);

        $reporter = User::factory()->create();
        $this->actingAsCustomer($reporter);
        $created = $this->postJson('/api/v1/mobile/listing-reports', ['listing_id' => $id, 'reason' => 'incorrect_price'])->assertCreated();
        $created->assertJsonPath('data.report.already_reported', false)
            ->assertJsonPath('data.report.reference', 'RPT-0001')
            ->assertJsonPath('data.report.description', null);
        $this->assertNotNull($created->json('data.report.created_at'));
        // AC-3: the same user, listing and reason does not create a second open report;
        // a description the first one lacked is kept, an existing one is never replaced.
        $this->postJson('/api/v1/mobile/listing-reports', ['listing_id' => $id, 'reason' => 'incorrect_price', 'description' => 'السعر أعلى بكثير'])->assertOk()
            ->assertJsonPath('data.report.already_reported', true)
            ->assertJsonPath('data.report.reference', 'RPT-0001')
            ->assertJsonPath('data.report.description', 'السعر أعلى بكثير');
        $this->postJson('/api/v1/mobile/listing-reports', ['listing_id' => $id, 'reason' => 'incorrect_price', 'description' => 'نص آخر'])->assertOk()
            ->assertJsonPath('data.report.description', 'السعر أعلى بكثير');
        // The design marks the description optional, including for "other".
        $this->postJson('/api/v1/mobile/listing-reports', ['listing_id' => $id, 'reason' => 'other'])->assertCreated()
            ->assertJsonPath('data.report.reference', 'RPT-0002');
        $this->assertDatabaseCount('moderation_listing_reports', 2);

        $this->signInStaff('reviewer');
        $this->getJson('/api/v1/admin/reviews/summary')->assertOk()->assertJsonPath('data.queues.reported', 1);
        $reportId = $this->getJson('/api/v1/admin/reviews/reports?reference=rpt-0001')->assertOk()
            ->assertJsonCount(1, 'data.items')->assertJsonPath('data.items.0.reference', 'RPT-0001')->json('data.items.0.id');
        $this->postJson('/api/v1/admin/reviews/reports/'.$reportId.'/resolve', ['action' => 'listing_hidden', 'note' => 'سعر مضلل'])->assertOk();
        $this->postJson('/api/v1/admin/reviews/reports/'.$reportId.'/resolve', ['action' => 'dismissed', 'note' => 'again'])->assertConflict();
        $resolved = AuditLog::query()->where('event_type', 'listing.reports_resolved')->firstOrFail();
        $this->assertSame(['reports_status' => 'open'], $resolved->before_values);
        $this->assertSame('listing_hidden', $resolved->after_values['resolution']);
        $this->assertTrue($resolved->after_values['listing_hidden_for_moderation']);

        $this->getJson('/api/v1/public/listings/'.$id)->assertNotFound();

        // Staff can restore a moderation hide.
        $this->signInStaff('admin');
        $this->postJson('/api/v1/admin/listings/'.$id.'/unhide', ['reason' => 'تم تصحيح السعر'])->assertOk();
        $this->getJson('/api/v1/public/listings/'.$id)->assertOk();

        // After the first report is closed the same user may report the same reason again.
        $this->actingAsCustomer($reporter);
        $this->postJson('/api/v1/mobile/listing-reports', ['listing_id' => $id, 'reason' => 'incorrect_price'])->assertCreated()
            ->assertJsonPath('data.report.already_reported', false)
            ->assertJsonPath('data.report.reference', 'RPT-0003');
        $this->assertDatabaseCount('moderation_listing_reports', 3);
        // A resolved report stays findable by its number.
        $this->signInStaff('reviewer');
        $this->getJson('/api/v1/admin/reviews/reports?reference=RPT-0001')->assertOk()->assertJsonPath('data.items.0.status', 'resolved');
    }

    public function test_reports_require_sign_in_and_a_public_listing(): void
    {
        $id = $this->submitListing(User::factory()->create());

        $this->app['auth']->forgetGuards();
        $this->postJson('/api/v1/mobile/listing-reports', ['listing_id' => $id, 'reason' => 'duplicate'])->assertUnauthorized();
        $this->actingAsCustomer(User::factory()->create());
        $this->postJson('/api/v1/mobile/listing-reports', ['listing_id' => $id, 'reason' => 'duplicate'])->assertNotFound();
    }

    public function test_a_resubmitted_copy_becomes_a_duplicate_candidate_without_automatic_action(): void
    {
        $original = $this->submitListing(User::factory()->create());
        $this->approve($original);

        $copy = $this->submitListing(User::factory()->create());
        // Make the copy share an image with the original, as a re-upload would.
        $originalHash = ListingImage::query()->where('listing_id', $original)->value('content_hash');
        DB::table('moderation_duplicate_candidates')->delete();
        ListingImage::query()->where('listing_id', $copy)->limit(1)->update(['content_hash' => $originalHash]);
        app(DuplicateDetector::class)
            ->detect((string) Listing::query()->findOrFail($copy)->pending_revision_id);

        $this->assertDatabaseHas('moderation_duplicate_candidates', ['listing_id' => $copy, 'similar_listing_id' => $original, 'status' => 'open']);
        // Detection never hides or rejects by itself.
        $this->assertDatabaseHas('listings', ['id' => $copy, 'status' => 'pending_review', 'hidden_at' => null]);

        $this->signInStaff('reviewer');
        $taskId = $this->getJson('/api/v1/admin/reviews?queue=new')->collect('data.items')->firstWhere('listing_id', $copy)['id'];
        // AC-2: the reviewer sees the score and the similar listing side by side.
        $this->getJson('/api/v1/admin/reviews/'.$taskId)->assertOk()->assertJsonPath('data.duplicates.0.similar_listing_id', $original);

        $candidateId = $this->getJson('/api/v1/admin/reviews/duplicates')->assertOk()->json('data.items.0.id');
        $this->postJson('/api/v1/admin/reviews/duplicates/'.$candidateId.'/decision', ['decision' => 'dismissed'])->assertOk();
        $this->postJson('/api/v1/admin/reviews/duplicates/'.$candidateId.'/decision', ['decision' => 'confirmed'])->assertConflict();
        $decided = AuditLog::query()->where('event_type', 'listing.duplicate_decided')->firstOrFail();
        $this->assertSame(['candidate_status' => 'open'], $decided->before_values);
        $this->assertSame(['candidate_status' => 'dismissed', 'listing_hidden_for_moderation' => false], $decided->after_values);
    }

    /** FR-ADM-01 AC-3/AC-4: one claim covers every open report on the listing. */
    public function test_opening_a_report_locks_the_listings_reports_for_other_reviewers(): void
    {
        $id = $this->submitListing(User::factory()->create());
        $this->approve($id);
        foreach (['incorrect_price', 'unavailable'] as $reason) {
            $this->actingAsCustomer(User::factory()->create());
            $this->postJson('/api/v1/mobile/listing-reports', ['listing_id' => $id, 'reason' => $reason])->assertCreated();
        }

        $first = $this->signInStaff('reviewer');
        $reportIds = $this->getJson('/api/v1/admin/reviews/reports')->assertOk()
            ->assertJsonPath('data.items.0.claimed_by', null)->collect('data.items')->pluck('id');
        $this->postJson('/api/v1/admin/reviews/reports/'.$reportIds[0].'/claim')->assertOk()
            ->assertJsonPath('data.report.claimed_by', $first->id)
            ->assertJsonPath('data.report.read_only', false);

        $second = $this->signInStaff('reviewer');
        $this->getJson('/api/v1/admin/reviews/reports')->assertOk()
            ->assertJsonPath('data.items.1.claimed_by', $first->id)
            ->assertJsonPath('data.items.1.read_only', true);
        $this->postJson('/api/v1/admin/reviews/reports/'.$reportIds[1].'/claim')->assertConflict()->assertJsonPath('error.code', 'REVIEW_TASK_LOCKED');
        $this->postJson('/api/v1/admin/reviews/reports/'.$reportIds[1].'/resolve', ['action' => 'dismissed', 'note' => 'Price is right'])
            ->assertConflict()->assertJsonPath('error.code', 'REVIEW_TASK_LOCKED');
        $this->postJson('/api/v1/admin/reviews/reports/'.$reportIds[1].'/release')->assertOk()->assertJsonPath('data.report.claimed_by', $first->id);

        // An expired claim keeps nobody out.
        DB::table('moderation_listing_reports')->update(['claim_expires_at' => now()->subMinute(), 'created_at' => now()->subHour()]);
        $this->postJson('/api/v1/admin/reviews/reports/'.$reportIds[1].'/claim')->assertOk()->assertJsonPath('data.report.claimed_by', $second->id);
        $this->postJson('/api/v1/admin/reviews/reports/'.$reportIds[1].'/resolve', ['action' => 'dismissed', 'note' => 'Price is right'])
            ->assertOk()->assertJsonPath('data.resolved_reports', 2);
        $this->assertDatabaseMissing('moderation_listing_reports', ['status' => 'open']);
        $this->assertSame(0, DB::table('moderation_listing_reports')->whereNotNull('claimed_by')->count());
        $resolved = $this->getJson('/api/v1/admin/reviews/reports?status=resolved')->assertOk()
            ->assertJsonPath('data.items.0.read_only', true);
        $this->assertEqualsWithDelta(3600, $resolved->json('data.items.0.review_seconds'), 60);
        $this->postJson('/api/v1/admin/reviews/reports/'.$reportIds[0].'/claim')->assertConflict()->assertJsonPath('error.code', 'REPORT_ALREADY_RESOLVED');
    }

    public function test_opening_a_duplicate_candidate_locks_it_until_released(): void
    {
        $original = $this->submitListing(User::factory()->create());
        $copy = $this->submitListing(User::factory()->create());
        DB::table('moderation_duplicate_candidates')->delete();
        $candidateId = (string) Str::uuid();
        DB::table('moderation_duplicate_candidates')->insert([
            'id' => $candidateId, 'listing_id' => $copy, 'similar_listing_id' => $original, 'score' => 0.9,
            'signals' => json_encode(['image_hash' => true]), 'status' => 'open',
            'created_at' => now()->subHour(), 'updated_at' => now()->subHour(),
        ]);
        $url = '/api/v1/admin/reviews/duplicates/'.$candidateId;

        $first = $this->signInStaff('reviewer');
        $this->postJson($url.'/claim')->assertOk()
            ->assertJsonPath('data.candidate.claimed_by', $first->id)
            ->assertJsonPath('data.candidate.read_only', false);

        $this->signInStaff('reviewer');
        $this->getJson('/api/v1/admin/reviews/duplicates')->assertOk()->assertJsonPath('data.items.0.read_only', true);
        $this->postJson($url.'/claim')->assertConflict()->assertJsonPath('error.code', 'REVIEW_TASK_LOCKED');
        $this->postJson($url.'/decision', ['decision' => 'dismissed'])->assertConflict()->assertJsonPath('error.code', 'REVIEW_TASK_LOCKED');

        $this->app['auth']->forgetGuards();
        $this->actingAsStaff($first);
        $this->postJson($url.'/release')->assertOk()->assertJsonPath('data.candidate.claimed_by', null);

        $this->signInStaff('reviewer');
        $this->postJson($url.'/decision', ['decision' => 'dismissed'])->assertOk();
        $this->postJson($url.'/claim')->assertConflict()->assertJsonPath('error.code', 'DUPLICATE_ALREADY_DECIDED');
        $dismissed = $this->getJson('/api/v1/admin/reviews/duplicates?status=dismissed')->assertOk()
            ->assertJsonPath('data.items.0.claimed_by', null)
            ->assertJsonPath('data.items.0.read_only', true);
        $this->assertEqualsWithDelta(3600, $dismissed->json('data.items.0.review_seconds'), 60);

        $this->signInStaff('support');
        $this->postJson($url.'/claim')->assertForbidden();
    }

    public function test_rejection_reasons_are_managed_by_the_administrator_only(): void
    {
        $this->signInStaff('reviewer');
        $this->getJson('/api/v1/admin/reviews/rejection-reasons')->assertOk()->assertJsonFragment(['code' => 'incorrect_price']);
        $this->postJson('/api/v1/admin/reviews/rejection-reasons', ['code' => 'blurry', 'label_ar' => 'صور غير واضحة', 'label_en' => 'Blurry'])->assertForbidden();

        $this->signInStaff('admin');
        $id = $this->postJson('/api/v1/admin/reviews/rejection-reasons', ['code' => 'blurry', 'label_ar' => 'صور غير واضحة', 'label_en' => 'Blurry'])
            ->assertCreated()->json('data.reason.id');
        $this->patchJson('/api/v1/admin/reviews/rejection-reasons/'.$id, ['is_active' => false])->assertOk()->assertJsonPath('data.reason.is_active', false);
    }
}
