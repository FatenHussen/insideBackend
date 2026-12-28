<?php

namespace Modules\Moderation\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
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
        $this->postJson('/api/v1/mobile/listing-reports', ['listing_id' => $id, 'reason' => 'incorrect_price'])->assertCreated();
        // AC-3: the same user, listing and reason does not create a second report.
        $this->postJson('/api/v1/mobile/listing-reports', ['listing_id' => $id, 'reason' => 'incorrect_price'])->assertOk()
            ->assertJsonPath('data.report.already_reported', true);
        $this->postJson('/api/v1/mobile/listing-reports', ['listing_id' => $id, 'reason' => 'other'])->assertUnprocessable();
        $this->assertDatabaseCount('moderation_listing_reports', 1);

        $this->signInStaff('reviewer');
        $this->getJson('/api/v1/admin/reviews/summary')->assertOk()->assertJsonPath('data.queues.reported', 1);
        $reportId = $this->getJson('/api/v1/admin/reviews/reports')->assertOk()->json('data.items.0.id');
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
