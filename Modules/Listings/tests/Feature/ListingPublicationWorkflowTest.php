<?php

namespace Modules\Listings\Tests\Feature;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\Catalog\Infrastructure\Persistence\Models\PropertyPurpose;
use Modules\Catalog\Infrastructure\Persistence\Models\PropertyType;
use Modules\Identity\Infrastructure\Persistence\Models\User;
use Modules\Listings\Infrastructure\Persistence\Models\Listing;
use Modules\Listings\Infrastructure\Persistence\Models\ListingImage;
use Modules\Listings\Infrastructure\Persistence\Models\ListingRevision;
use Modules\Notifications\Infrastructure\Persistence\Models\InboxNotification;
use Tests\TestCase;

/**
 * FR-LST-01/02/04/05/07/08 and FR-ADM-01: owner wizard, review, edits that
 * keep the approved content public, archive and the owner quota.
 */
class ListingPublicationWorkflowTest extends TestCase
{
    use ListingTestHelpers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpListingWorld();
    }

    public function test_owner_wizard_submission_enters_review_and_approval_publishes_it(): void
    {
        $owner = User::factory()->create(['phone' => '+963944555666', 'display_name' => 'Hidden Owner']);
        $id = $this->submitListing($owner);

        $this->assertDatabaseHas('listings', ['id' => $id, 'status' => Listing::STATUS_PENDING_REVIEW]);
        $this->assertDatabaseHas('moderation_review_tasks', ['listing_id' => $id, 'queue' => 'new', 'status' => 'open']);
        $this->assertDatabaseHas('brokerage_consents', ['user_id' => $owner->id, 'terms_version_id' => $this->terms->id]);
        // Not public before approval.
        $this->getJson('/api/v1/public/listings/'.$id)->assertNotFound();

        $this->approve($id);

        $listing = Listing::query()->findOrFail($id);
        $this->assertSame(Listing::STATUS_PUBLISHED, $listing->status);
        $this->assertSame('120000.0000', $listing->price_amount);
        $this->assertNotNull($listing->availability_due_at);

        $content = (string) $this->getJson('/api/v1/public/listings/'.$id)->assertOk()
            ->assertJsonCount(3, 'data.listing.images')->getContent();
        // FR-LST-02 AC-2: the owner is never exposed publicly.
        $this->assertStringNotContainsString('+963944555666', $content);
        $this->assertStringNotContainsString('Hidden Owner', $content);
        $this->assertStringNotContainsString($owner->id, $content);

        $this->assertDatabaseHas('notifications_inbox', ['recipient_id' => $owner->id, 'type' => 'listing.approved']);
        $this->assertDatabaseHas('analytics_events', ['event_type' => 'listing.published', 'subject_id' => $id]);
        $this->assertDatabaseHas('moderation_review_tasks', ['listing_id' => $id, 'status' => 'decided', 'decision' => 'approve']);
    }

    public function test_owner_images_are_watermarked_while_originals_stay_private(): void
    {
        $id = $this->submitListing(User::factory()->create());

        foreach (ListingImage::query()->where('listing_id', $id)->get() as $image) {
            Storage::disk('local')->assertExists($image->path);
            Storage::disk('public')->assertExists((string) $image->display_path);
            $this->assertNotSame(Storage::disk('local')->get($image->path), Storage::disk('public')->get((string) $image->display_path));
        }
    }

    public function test_submission_requires_the_current_terms_version_and_complete_content(): void
    {
        $owner = User::factory()->create();
        $this->actingAsCustomer($owner);
        $id = $this->postJson('/api/v1/mobile/listings', [
            'publisher_type' => 'owner',
            'property_type_id' => PropertyType::query()->where('code', 'apartment')->value('id'),
            'purpose_id' => PropertyPurpose::query()->where('code', 'sale')->value('id'),
        ])->assertCreated()->json('data.listing.id');

        $this->patchJson('/api/v1/mobile/listings/'.$id.'/draft', $this->details())->assertOk();
        // Two images only: FR-LST-02 requires at least three.
        for ($i = 0; $i < 2; $i++) {
            $this->post('/api/v1/mobile/listings/'.$id.'/images', ['image' => UploadedFile::fake()->image('p'.$i.'.jpg', 800, 600)], ['Accept' => 'application/json'])->assertCreated();
        }
        $this->postJson('/api/v1/mobile/listings/'.$id.'/submit', ['accepted_terms_version_id' => $this->terms->id])
            ->assertUnprocessable()->assertJsonPath('error.code', 'LISTING_INCOMPLETE');

        $this->post('/api/v1/mobile/listings/'.$id.'/images', ['image' => UploadedFile::fake()->image('p3.jpg', 800, 600)], ['Accept' => 'application/json'])->assertCreated();
        // FR-LST-01 AC-3: no submission without accepting the version in force.
        $this->postJson('/api/v1/mobile/listings/'.$id.'/submit')->assertUnprocessable()->assertJsonPath('error.code', 'TERMS_VERSION_MISMATCH');
        $this->postJson('/api/v1/mobile/listings/'.$id.'/submit', ['accepted_terms_version_id' => $this->terms->id])->assertOk();
        // A second submission while one is pending is refused.
        $this->postJson('/api/v1/mobile/listings/'.$id.'/submit', ['accepted_terms_version_id' => $this->terms->id])->assertConflict();
    }

    public function test_owner_is_limited_to_three_active_listings_and_archived_ones_free_a_slot(): void
    {
        $owner = User::factory()->create();
        $first = $this->submitListing($owner);
        $this->submitListing($owner, details: ['title_ar' => 'عقار ثان']);
        $this->submitListing($owner, details: ['title_ar' => 'عقار ثالث']);

        $this->actingAsCustomer($owner);
        $this->getJson('/api/v1/mobile/listings/eligibility?publisher_type=owner')->assertOk()
            ->assertJsonPath('data.eligibility.allowed', false)
            ->assertJsonPath('data.eligibility.upgrade', 'office_account');
        $this->postJson('/api/v1/mobile/listings', [
            'publisher_type' => 'owner',
            'property_type_id' => PropertyType::query()->where('code', 'apartment')->value('id'),
            'purpose_id' => PropertyPurpose::query()->where('code', 'sale')->value('id'),
        ])->assertConflict()->assertJsonPath('error.code', 'LISTING_LIMIT_REACHED')->assertJsonPath('error.details.limit', 3);

        $this->approve($first);
        $this->actingAsCustomer($owner);
        $this->postJson('/api/v1/mobile/listings/'.$first.'/archive', ['reason' => 'sold'])->assertOk()
            ->assertJsonPath('data.listing.archived.reason', 'sold');
        $this->getJson('/api/v1/mobile/listings/eligibility?publisher_type=owner')->assertJsonPath('data.eligibility.allowed', true);

        // FR-LST-07: archived is out of search but visible in the owner's archive.
        $this->getJson('/api/v1/public/listings/'.$first)->assertNotFound();
        $this->getJson('/api/v1/mobile/listings?section=archived')->assertOk()->assertJsonPath('data.items.0.id', $first);
    }

    public function test_an_edit_is_reviewed_while_the_approved_version_stays_public(): void
    {
        $owner = User::factory()->create();
        $id = $this->submitListing($owner);
        $this->approve($id);

        $this->actingAsCustomer($owner);
        $this->patchJson('/api/v1/mobile/listings/'.$id.'/draft', ['price_amount' => '99000', 'title_ar' => 'عنوان معدّل'])->assertOk();
        $this->postJson('/api/v1/mobile/listings/'.$id.'/submit', ['accepted_terms_version_id' => $this->terms->id])->assertOk();

        // FR-LST-05 AC-1: the approved version is still the public one.
        $this->getJson('/api/v1/public/listings/'.$id)->assertOk()
            ->assertJsonPath('data.listing.price.amount', '120000.0000')
            ->assertJsonPath('data.listing.title', 'شقة واسعة في المزة');
        $this->assertDatabaseHas('moderation_review_tasks', ['listing_id' => $id, 'queue' => 'edited', 'status' => 'open']);

        $this->approve($id);
        $this->getJson('/api/v1/public/listings/'.$id)->assertOk()
            ->assertJsonPath('data.listing.price.amount', '99000.0000')
            ->assertJsonPath('data.listing.title', 'عنوان معدّل');

        // FR-LST-05 AC-2: the price change is in the listing history.
        $this->actingAsCustomer($owner);
        $history = $this->getJson('/api/v1/mobile/listings/'.$id.'/price-history')->assertOk()->json('data.items');
        $this->assertCount(2, $history);
        $this->assertSame('99000.0000', $history[1]['new']['amount']);
        $this->assertSame('120000.0000', $history[1]['old']['amount']);
    }

    public function test_rejection_carries_a_reason_and_the_listing_can_be_resubmitted(): void
    {
        $owner = User::factory()->create();
        $id = $this->submitListing($owner);
        $this->decide($id, 'reject', 'incorrect_price', 'السعر غير واقعي');

        $this->actingAsCustomer($owner);
        $this->getJson('/api/v1/mobile/listings/'.$id)->assertOk()
            ->assertJsonPath('data.listing.status', Listing::STATUS_REJECTED)
            ->assertJsonPath('data.listing.last_review.reason_code', 'incorrect_price');
        $this->assertDatabaseHas('notifications_inbox', ['recipient_id' => $owner->id, 'type' => 'listing.rejected']);
        // The publisher reads the administrator's label for the reason, not its code.
        $notice = DB::table('notifications_inbox')->where('recipient_id', $owner->id)->where('type', 'listing.rejected')->first();
        $this->assertStringContainsString('السعر غير صحيح — السعر غير واقعي', (string) $notice->body_ar);
        $this->assertStringContainsString('Incorrect price', (string) $notice->body_en);
        $this->assertStringNotContainsString('incorrect_price', (string) $notice->body_ar);
        $this->assertSame('incorrect_price', json_decode((string) $notice->data, true)['reason_code']);

        // FR-LST-04 AC-1: corrected and sent again.
        $this->patchJson('/api/v1/mobile/listings/'.$id.'/draft', ['price_amount' => '80000'])->assertOk();
        $this->postJson('/api/v1/mobile/listings/'.$id.'/submit', ['accepted_terms_version_id' => $this->terms->id])->assertOk();
        $this->assertSame(2, ListingRevision::query()->where('listing_id', $id)->count());
        // The corrected revision keeps the images of the rejected one.
        $pending = Listing::query()->findOrFail($id)->pending_revision_id;
        $this->assertSame(3, ListingImage::query()->where('revision_id', $pending)->count());
    }

    public function test_review_claims_are_exclusive_and_a_stale_claim_cannot_decide(): void
    {
        $id = $this->submitListing(User::factory()->create());
        $first = $this->signInStaff('reviewer');
        $taskId = $this->getJson('/api/v1/admin/reviews')->json('data.items.0.id');
        $firstToken = $this->postJson('/api/v1/admin/reviews/'.$taskId.'/claim')->assertOk()->json('data.claim_token');

        $this->signInStaff('reviewer');
        // TS-35-05: locked for the second reviewer.
        $this->getJson('/api/v1/admin/reviews/'.$taskId)->assertOk()->assertJsonPath('data.task.read_only', true);
        $this->postJson('/api/v1/admin/reviews/'.$taskId.'/claim')->assertConflict()->assertJsonPath('error.code', 'REVIEW_TASK_LOCKED');

        // After the claim expires the second reviewer takes over...
        $this->travel(16)->minutes();
        $secondToken = $this->postJson('/api/v1/admin/reviews/'.$taskId.'/claim')->assertOk()->json('data.claim_token');

        // ...and the first reviewer's stale claim can no longer decide.
        $this->app['auth']->forgetGuards();
        $this->actingAsStaff($first);
        $this->postJson('/api/v1/admin/reviews/'.$taskId.'/decision', ['decision' => 'approve', 'claim_token' => $firstToken])
            ->assertConflict()->assertJsonPath('error.code', 'REVIEW_CLAIM_REQUIRED');
        $this->assertNotSame($firstToken, $secondToken);
        $this->assertDatabaseHas('listings', ['id' => $id, 'status' => Listing::STATUS_PENDING_REVIEW]);
    }

    public function test_review_requires_reviewer_permissions_and_a_valid_reason(): void
    {
        $id = $this->submitListing(User::factory()->create());

        $this->signInStaff('sales');
        $this->getJson('/api/v1/admin/reviews')->assertForbidden();

        $this->signInStaff('reviewer');
        $taskId = $this->getJson('/api/v1/admin/reviews')->json('data.items.0.id');
        $token = $this->postJson('/api/v1/admin/reviews/'.$taskId.'/claim')->json('data.claim_token');
        $this->postJson('/api/v1/admin/reviews/'.$taskId.'/decision', ['decision' => 'reject', 'claim_token' => $token, 'reason_code' => 'not_a_reason'])
            ->assertUnprocessable()->assertJsonPath('error.code', 'UNKNOWN_REJECTION_REASON');
        $this->assertDatabaseHas('listings', ['id' => $id, 'status' => Listing::STATUS_PENDING_REVIEW]);

        // Customers cannot reach the review API at all.
        $this->actingAsCustomer(User::factory()->create());
        $this->getJson('/api/v1/admin/reviews')->assertUnauthorized();
    }

    public function test_another_customer_cannot_see_or_change_a_listing(): void
    {
        $id = $this->submitListing(User::factory()->create());

        $this->actingAsCustomer(User::factory()->create());
        $this->getJson('/api/v1/mobile/listings/'.$id)->assertNotFound();
        $this->patchJson('/api/v1/mobile/listings/'.$id.'/draft', ['title_ar' => 'اختراق'])->assertNotFound();
        $this->postJson('/api/v1/mobile/listings/'.$id.'/archive', ['reason' => 'sold'])->assertNotFound();
    }

    public function test_availability_question_creates_a_contact_task_for_unanswered_owner_listings(): void
    {
        $owner = User::factory()->create();
        $id = $this->submitListing($owner);
        $this->approve($id);

        $this->travel(31)->days();
        Artisan::call('listings:run-lifecycle');
        Artisan::call('listings:run-lifecycle');
        $this->assertDatabaseCount('listing_availability_checks', 1);
        $this->assertSame(1, InboxNotification::query()
            ->where('recipient_id', $owner->id)->where('type', 'listing.availability_question')->count());
        // The card in the notification list shows the listing by its title.
        $question = InboxNotification::query()->where('recipient_id', $owner->id)->where('type', 'listing.availability_question')->firstOrFail();
        $this->assertSame(Listing::query()->findOrFail($id)->title_ar, $question->data['title']);
        $this->assertNotEmpty($question->data['title']);
        $this->assertSame('هل ما زال «'.$question->data['title'].'» متاحًا؟', $question->title_ar);

        $this->travel(8)->days();
        Artisan::call('listings:run-lifecycle');
        Artisan::call('listings:run-lifecycle');

        // FR-LST-06 AC-3: the owner listing stays public; the team gets one call task.
        $this->getJson('/api/v1/public/listings/'.$id)->assertOk();
        $this->assertDatabaseCount('listing_contact_tasks', 1);

        $this->signInStaff('follow_up');
        $taskId = $this->getJson('/api/v1/admin/listings/contact-tasks')->assertOk()->json('data.items.0.id');
        $this->postJson('/api/v1/admin/listings/contact-tasks/'.$taskId.'/resolve', ['note' => 'تم الاتصال', 'outcome' => 'unknown'])->assertUnprocessable()
            ->assertJsonValidationErrors(['outcome'], 'error.details');
        $this->postJson('/api/v1/admin/listings/contact-tasks/'.$taskId.'/resolve', ['note' => 'تم الاتصال والعقار متاح', 'outcome' => 'available'])->assertOk()
            ->assertJsonPath('data.task.outcome', 'available');

        // The owner's answer given by phone restarts the count like an answer in the app.
        $due = Listing::query()->findOrFail($id)->availability_due_at;
        $this->assertTrue($due !== null && $due->greaterThan(CarbonImmutable::now()->addDays(29)));
        $this->assertSame(0, DB::table('listing_availability_checks')->where('listing_id', $id)->whereNull('responded_at')->count());
        $this->getJson('/api/v1/admin/listings/contact-tasks?status=done')->assertOk()
            ->assertJsonPath('data.items.0.outcome', 'available');
    }

    public function test_a_contact_task_closed_as_sold_archives_the_owner_listing(): void
    {
        $owner = User::factory()->create();
        $id = $this->submitListing($owner);
        $this->approve($id);
        $this->travel(31)->days();
        Artisan::call('listings:run-lifecycle');
        $this->travel(8)->days();
        Artisan::call('listings:run-lifecycle');

        $this->signInStaff('follow_up');
        $taskId = $this->getJson('/api/v1/admin/listings/contact-tasks')->assertOk()->json('data.items.0.id');
        $this->postJson('/api/v1/admin/listings/contact-tasks/'.$taskId.'/resolve', ['note' => 'المالك أكد البيع', 'outcome' => 'sold'])->assertOk()
            ->assertJsonPath('data.task.status', 'done');

        $this->assertDatabaseHas('listings', ['id' => $id, 'archive_reason' => 'sold']);
        $this->getJson('/api/v1/public/listings/'.$id)->assertNotFound();
        $this->assertDatabaseHas('audit_logs', ['event_type' => 'listing.archived', 'target_id' => $id]);
    }

    public function test_answering_available_restarts_the_cycle_and_sold_archives(): void
    {
        $owner = User::factory()->create();
        $id = $this->submitListing($owner);
        $this->approve($id);
        $this->travel(31)->days();
        Artisan::call('listings:run-lifecycle');

        $this->actingAsCustomer($owner);
        $this->postJson('/api/v1/mobile/listings/'.$id.'/availability', ['response' => 'available'])->assertOk();
        $due = Listing::query()->findOrFail($id)->availability_due_at;
        $this->assertTrue($due !== null && $due->greaterThan(CarbonImmutable::now()->addDays(29)));
        // With no question left open, "available" is a confirmation ahead of
        // the next question: it restarts the count again rather than failing.
        $this->travel(5)->days();
        $this->postJson('/api/v1/mobile/listings/'.$id.'/availability', ['response' => 'available'])->assertOk()
            ->assertJsonPath('data.listing.availability_question', null);
        $this->assertDatabaseHas('listings', ['id' => $id, 'availability_due_at' => CarbonImmutable::now()->addDays(30)->toDateTimeString()]);
        $this->assertDatabaseCount('listing_availability_checks', 1);

        $this->postJson('/api/v1/mobile/listings/'.$id.'/availability', ['response' => 'rented'])->assertOk();
        $this->assertDatabaseHas('listings', ['id' => $id, 'archive_reason' => 'rented']);
    }
}
