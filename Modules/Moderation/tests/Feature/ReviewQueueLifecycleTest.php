<?php

namespace Modules\Moderation\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\AccessControl\Infrastructure\Persistence\Models\Role;
use Modules\Audit\Infrastructure\Persistence\Models\AuditLog;
use Modules\Identity\Infrastructure\Persistence\Models\StaffUser;
use Modules\Identity\Infrastructure\Persistence\Models\User;
use Modules\Listings\Infrastructure\Integrations\ArchiveListingsOnDeletion;
use Modules\Listings\Tests\Feature\ListingTestHelpers;
use Tests\TestCase;

/**
 * FR-ADM-01 queue upkeep: a task that can no longer be decided leaves the
 * queue, and the summary only counts the queues the reviewer may work.
 */
class ReviewQueueLifecycleTest extends TestCase
{
    use ListingTestHelpers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpListingWorld();
    }

    public function test_archiving_a_listing_with_a_pending_edit_cancels_its_review_task(): void
    {
        $owner = User::factory()->create();
        $id = $this->submitListing($owner);
        $this->approve($id);

        $this->actingAsCustomer($owner);
        $this->patchJson('/api/v1/mobile/listings/'.$id.'/draft', ['price_amount' => '99000'])->assertOk();
        $this->postJson('/api/v1/mobile/listings/'.$id.'/submit', ['accepted_terms_version_id' => $this->terms->id])->assertOk();

        $this->signInStaff('reviewer');
        $taskId = $this->getJson('/api/v1/admin/reviews')->assertOk()->json('data.items.0.id');
        $this->postJson('/api/v1/admin/reviews/'.$taskId.'/claim')->assertOk();
        $this->getJson('/api/v1/admin/reviews/summary')->assertOk()->assertJsonPath('data.queues.edited', 1);

        $this->actingAsCustomer($owner);
        $this->postJson('/api/v1/mobile/listings/'.$id.'/archive', ['reason' => 'sold'])->assertOk();

        $this->assertDatabaseHas('moderation_review_tasks', [
            'id' => $taskId, 'status' => 'cancelled', 'claimed_by' => null, 'claim_token' => null,
        ]);
        $this->signInStaff('reviewer');
        $this->getJson('/api/v1/admin/reviews/summary')->assertOk()->assertJsonPath('data.queues.edited', 0);
        $this->getJson('/api/v1/admin/reviews')->assertOk()->assertJsonPath('data.pagination.total', 0);
        $this->getJson('/api/v1/admin/reviews?status=cancelled')->assertOk()->assertJsonPath('data.items.0.id', $taskId);
    }

    public function test_a_review_decision_audits_the_task_before_and_after(): void
    {
        $id = $this->submitListing(User::factory()->create());
        $this->decide($id, 'approve', note: 'Clear photos');

        $log = AuditLog::query()->where('event_type', 'listing.review_decided')->firstOrFail();
        $this->assertSame($id, $log->metadata['listing_id']);
        $this->assertNull($log->before_values['decision']);
        $this->assertSame('approve', $log->after_values['decision']);
        $this->assertSame('Clear photos', $log->after_values['note']);
        $this->assertNotSame($log->before_values['status'], $log->after_values['status']);
    }

    public function test_deleting_the_owner_account_cancels_the_review_of_a_never_published_listing(): void
    {
        $owner = User::factory()->create();
        $pending = $this->submitListing($owner);
        $this->assertDatabaseHas('moderation_review_tasks', ['listing_id' => $pending, 'queue' => 'new', 'status' => 'open']);

        app(ArchiveListingsOnDeletion::class)->handle($owner->id);

        $this->assertDatabaseHas('moderation_review_tasks', ['listing_id' => $pending, 'status' => 'cancelled']);
        $this->signInStaff('reviewer');
        $this->getJson('/api/v1/admin/reviews/summary')->assertOk()->assertJsonPath('data.queues.new', 0);
    }

    public function test_summary_omits_the_report_and_office_queues_without_their_grants(): void
    {
        $staff = StaffUser::factory()->create(['mfa_confirmed_at' => now()]);
        $role = Role::query()->create(['name' => 'listing_reviewer_only', 'guard_name' => 'staff']);
        $role->syncPermissions(['listings.review']);
        $staff->assignRole($role);
        $this->actingAsStaff($staff);

        $queues = $this->getJson('/api/v1/admin/reviews/summary')->assertOk()->json('data.queues');
        $this->assertSame(['new', 'edited', 'duplicates'], array_keys($queues));

        // The seeded reviewer works every review queue, offices included.
        $this->signInStaff('reviewer');
        $this->getJson('/api/v1/admin/reviews/summary')->assertOk()
            ->assertJsonPath('data.queues.reported', 0)
            ->assertJsonPath('data.queues.offices', 0);
    }
}
