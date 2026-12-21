<?php

namespace Modules\Investments\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Modules\Identity\Infrastructure\Persistence\Models\User;
use Modules\Investments\Infrastructure\Persistence\Models\Project;
use Modules\Investments\Infrastructure\Persistence\Models\ReviewTask;
use Modules\Organizations\Infrastructure\Persistence\Models\OrganizationCapability;
use Tests\TestCase;

/**
 * FR-INV-02 / FR-INV-03 / FR-ADM-14: developer projects, derived price range,
 * review before publication, progress updates and INSIDE publication.
 */
class ProjectPublicationTest extends TestCase
{
    use InvestmentTestHelpers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpInvestmentWorld();
    }

    public function test_only_a_developer_with_an_active_capability_can_create_a_project(): void
    {
        [$companyOwner] = $this->company();
        $this->actingAsCustomer($companyOwner);
        $this->postJson('/api/v1/mobile/investments/developer/projects', $this->projectPayload())
            ->assertForbidden()->assertJsonPath('error.code', 'CAPABILITY_NOT_ACTIVE');

        $this->actingAsCustomer(User::factory()->create());
        $this->getJson('/api/v1/mobile/investments/developer/projects')->assertForbidden();

        [$pendingOwner, $organization] = $this->developer('Pending Developer');
        OrganizationCapability::query()->where('organization_id', $organization->id)->update(['status' => OrganizationCapability::STATUS_PENDING]);
        $this->actingAsCustomer($pendingOwner);
        $this->postJson('/api/v1/mobile/investments/developer/projects', $this->projectPayload())
            ->assertForbidden()->assertJsonPath('error.details.capability', 'property_developer');
        $this->assertDatabaseCount('investment_projects', 0);
    }

    public function test_a_project_needs_at_least_one_unit_and_its_price_range_is_derived_per_currency(): void
    {
        [$developer] = $this->developer();
        $id = $this->draftProject($developer, ['units' => []]);

        $this->postJson('/api/v1/mobile/investments/developer/projects/'.$id.'/submit')
            ->assertUnprocessable()->assertJsonPath('error.code', 'PROJECT_UNITS_REQUIRED');

        $this->patchJson('/api/v1/mobile/investments/developer/projects/'.$id, ['units' => $this->projectPayload()['units']])->assertOk()
            ->assertJsonCount(3, 'data.project.units')
            ->assertJsonPath('data.project.units.0.price.amount', '85000.2500')
            ->assertJsonPath('data.project.price_ranges.0.currency', 'SYP')
            ->assertJsonPath('data.project.price_ranges.0.min_price', '650000000.0000')
            ->assertJsonPath('data.project.price_ranges.1.currency', 'USD')
            ->assertJsonPath('data.project.price_ranges.1.min_price', '85000.2500')
            ->assertJsonPath('data.project.price_ranges.1.max_price', '120000.0000')
            ->assertJsonPath('data.project.price_ranges.1.unit_count', 2);

        $this->patchJson('/api/v1/mobile/investments/developer/projects/'.$id, ['min_price' => '1', 'price_ranges' => []])->assertUnprocessable();
        $this->postJson('/api/v1/mobile/investments/developer/projects/'.$id.'/submit')->assertOk()->assertJsonPath('data.project.status', 'pending_review');
    }

    public function test_a_project_is_public_only_after_review_and_shows_the_developer_contact_and_disclaimer(): void
    {
        [$developer, $organization] = $this->developer();
        $id = $this->submittedProject($developer);

        $this->getJson('/api/v1/public/investments/projects/'.$id)->assertNotFound();
        $this->getJson('/api/v1/public/investments/projects')->assertOk()->assertJsonPath('data.pagination.total', 0);

        $this->decide($id, 'request_changes', 'Add the delivery plan');
        $this->getJson('/api/v1/public/investments/projects/'.$id)->assertNotFound();
        $this->actingAsCustomer($developer);
        $this->getJson('/api/v1/mobile/investments/developer/projects/'.$id)->assertOk()
            ->assertJsonPath('data.project.status', 'changes_requested')
            ->assertJsonPath('data.project.last_decision_reason', 'Add the delivery plan');
        $this->postJson('/api/v1/mobile/investments/developer/projects/'.$id.'/submit')->assertOk();
        $this->decide($id, 'approve');

        $response = $this->getJson('/api/v1/public/investments/projects/'.$id)->assertOk()
            ->assertJsonPath('data.project.publisher.type', 'developer')
            ->assertJsonPath('data.project.publisher.name', 'Inside Developments')
            ->assertJsonPath('data.project.publisher.contact_number', '+963944000222')
            ->assertJsonPath('data.project.disclaimer.id', $this->currentDisclaimerId())
            ->assertJsonPath('data.project.completion_percentage', 40)
            ->assertJsonMissingPath('data.project.status')
            ->assertJsonMissingPath('data.project.progress_updates');
        $this->assertStringNotContainsString($developer->phone, (string) $response->getContent());
        $this->get($response->json('data.project.media.current_state.0.url'))->assertOk();

        $this->getJson('/api/v1/public/investments/projects?currency=USD&price_min=100000')->assertOk()->assertJsonPath('data.pagination.total', 1);
        $this->getJson('/api/v1/public/investments/projects?currency=USD&price_max=50000')->assertOk()->assertJsonPath('data.pagination.total', 0);
        $this->getJson('/api/v1/public/investments/projects?payment_method=cash')->assertOk()->assertJsonPath('data.pagination.total', 1);

        $this->assertDatabaseHas('analytics_events', ['event_type' => 'investment.project_published', 'subject_id' => $id]);
        $this->assertDatabaseHas('audit_logs', ['event_type' => 'investment.review_decided', 'target_id' => $this->taskIdFor($id, 2)]);
        $this->assertSame(Project::STATUS_PUBLISHED, Project::query()->findOrFail($id)->status);
        $this->assertSame($organization->id, Project::query()->findOrFail($id)->developer_organization_id);
    }

    public function test_a_second_decision_on_the_same_review_task_is_refused(): void
    {
        [$developer] = $this->developer();
        $id = $this->submittedProject($developer);
        $this->decide($id, 'approve');

        $taskId = $this->taskIdFor($id, 1);
        $this->signInStaff('reviewer');
        $this->postJson('/api/v1/admin/investments/reviews/'.$taskId.'/claim')->assertConflict()->assertJsonPath('error.code', 'REVIEW_ALREADY_DECIDED');
        $this->postJson('/api/v1/admin/investments/reviews/'.$taskId.'/decision', ['decision' => 'reject', 'claim_token' => str_repeat('a', 64), 'reason' => 'Too late'])
            ->assertConflict()->assertJsonPath('error.code', 'REVIEW_ALREADY_DECIDED');
    }

    public function test_another_developer_cannot_reach_a_project(): void
    {
        [$developer] = $this->developer();
        [$other] = $this->developer('Other Developer');
        $id = $this->draftProject($developer);
        $mediaUrl = $this->getJson('/api/v1/mobile/investments/developer/projects/'.$id)->json('data.project.media.current_state.0.url');

        $this->actingAsCustomer($other);
        $this->getJson('/api/v1/mobile/investments/developer/projects/'.$id)->assertNotFound();
        $this->patchJson('/api/v1/mobile/investments/developer/projects/'.$id, ['name' => 'Hijacked'])->assertNotFound();
        $this->postJson('/api/v1/mobile/investments/developer/projects/'.$id.'/submit')->assertNotFound();
        $this->get($mediaUrl, ['Accept' => 'application/json'])->assertNotFound();
        $this->getJson('/api/v1/mobile/investments/developer/projects')->assertOk()->assertJsonPath('data.pagination.total', 0);
        $this->assertSame('Mazzeh Towers', Project::query()->findOrFail($id)->name);
    }

    public function test_a_progress_update_keeps_the_approved_percentage_public_until_it_is_approved(): void
    {
        [$developer] = $this->developer();
        $id = $this->publishedProject($developer);

        $this->actingAsCustomer($developer);
        $this->post('/api/v1/mobile/investments/developer/projects/'.$id.'/progress-updates', [
            'percentage' => 65, 'note' => 'Facade works started', 'images' => [UploadedFile::fake()->image('p1.jpg', 800, 600)],
        ], ['Accept' => 'application/json'])->assertCreated()
            ->assertJsonPath('data.project.completion_percentage', 40)
            ->assertJsonPath('data.project.progress_updates.0.status', 'pending_review');
        $this->post('/api/v1/mobile/investments/developer/projects/'.$id.'/progress-updates', [
            'percentage' => 70, 'note' => 'Second update', 'images' => [UploadedFile::fake()->image('p2.jpg', 800, 600)],
        ], ['Accept' => 'application/json'])->assertConflict()->assertJsonPath('error.code', 'PROGRESS_UPDATE_PENDING');

        $this->getJson('/api/v1/public/investments/projects/'.$id)->assertOk()
            ->assertJsonPath('data.project.completion_percentage', 40)
            ->assertJsonCount(0, 'data.project.timeline');

        $updateId = (string) $this->getJson('/api/v1/mobile/investments/developer/projects/'.$id)->json('data.project.progress_updates.0.id');
        $this->decide($updateId, 'approve');

        $public = $this->getJson('/api/v1/public/investments/projects/'.$id)->assertOk()
            ->assertJsonPath('data.project.completion_percentage', 65)
            ->assertJsonCount(1, 'data.project.timeline')
            ->assertJsonPath('data.project.timeline.0.percentage', 65)
            ->assertJsonPath('data.project.timeline.0.previous_percentage', 40)
            ->assertJsonPath('data.project.timeline.0.note', 'Facade works started');
        $this->get($public->json('data.project.timeline.0.images.0.url'))->assertOk();
    }

    /**
     * Regression: submitted_at has one-second precision, so two updates sent
     * in the same second tie. The newest must still lead the developer's list,
     * otherwise a client acting on the first entry reviews a stale update.
     * Freezing the clock forces the tie that previously only occurred by chance.
     */
    public function test_progress_updates_submitted_in_the_same_second_list_newest_first(): void
    {
        $this->freezeSecond();
        [$developer] = $this->developer();
        $id = $this->publishedProject($developer);
        $url = '/api/v1/mobile/investments/developer/projects/'.$id.'/progress-updates';

        $this->actingAsCustomer($developer);
        $this->post($url, ['percentage' => 55, 'note' => 'First', 'images' => [UploadedFile::fake()->image('a.jpg', 800, 600)]], ['Accept' => 'application/json'])->assertCreated();
        $firstId = (string) $this->getJson('/api/v1/mobile/investments/developer/projects/'.$id)->json('data.project.progress_updates.0.id');
        $this->decide($firstId, 'approve');

        $this->actingAsCustomer($developer);
        $this->post($url, ['percentage' => 60, 'note' => 'Second', 'images' => [UploadedFile::fake()->image('b.jpg', 800, 600)]], ['Accept' => 'application/json'])->assertCreated();

        $updates = $this->getJson('/api/v1/mobile/investments/developer/projects/'.$id)->assertOk()->json('data.project.progress_updates');
        $this->assertCount(2, $updates);
        $this->assertSame($updates[0]['submitted_at'], $updates[1]['submitted_at'], 'The two updates must tie on submitted_at for this test to be meaningful.');
        $this->assertSame('pending_review', $updates[0]['status']);
        $this->assertSame(60, $updates[0]['percentage']);
        $this->assertSame($firstId, $updates[1]['id']);
    }

    public function test_a_decrease_needs_explicit_confirmation_and_a_reason(): void
    {
        [$developer] = $this->developer();
        $id = $this->publishedProject($developer);
        $this->actingAsCustomer($developer);
        $url = '/api/v1/mobile/investments/developer/projects/'.$id.'/progress-updates';

        $this->post($url, ['percentage' => 30, 'note' => 'Re-surveyed', 'images' => [UploadedFile::fake()->image('p.jpg', 800, 600)]], ['Accept' => 'application/json'])
            ->assertUnprocessable()->assertJsonPath('error.code', 'PROGRESS_DECREASE_NOT_CONFIRMED')->assertJsonPath('error.details.current_percentage', 40);
        $this->post($url, ['percentage' => 30, 'note' => 'Re-surveyed', 'confirm_decrease' => true, 'images' => [UploadedFile::fake()->image('p.jpg', 800, 600)]], ['Accept' => 'application/json'])
            ->assertUnprocessable()->assertJsonPath('error.code', 'PROGRESS_DECREASE_NOT_CONFIRMED');
        $this->post($url, ['percentage' => 30, 'note' => 'Re-surveyed', 'confirm_decrease' => true, 'decrease_reason' => 'Part of the structure was rebuilt', 'images' => [UploadedFile::fake()->image('p.jpg', 800, 600)]], ['Accept' => 'application/json'])
            ->assertCreated()->assertJsonPath('data.project.progress_updates.0.is_decrease', true)
            ->assertJsonPath('data.project.progress_updates.0.decrease_reason', 'Part of the structure was rebuilt');

        $updateId = (string) $this->getJson('/api/v1/mobile/investments/developer/projects/'.$id)->json('data.project.progress_updates.0.id');
        $this->decide($updateId, 'reject', 'Photos do not show the rebuild');
        $this->getJson('/api/v1/public/investments/projects/'.$id)->assertOk()->assertJsonPath('data.project.completion_percentage', 40);
    }

    public function test_project_payload_rejects_payment_and_collection_fields(): void
    {
        [$developer] = $this->developer();
        $this->actingAsCustomer($developer);

        $this->postJson('/api/v1/mobile/investments/developer/projects', $this->projectPayload(['bank_account' => 'SY00 1234', 'payment_link' => 'https://pay.example']))
            ->assertUnprocessable()->assertJsonValidationErrors(['bank_account', 'payment_link'], 'error.details');
        $this->postJson('/api/v1/mobile/investments/developer/projects', $this->projectPayload(['status' => 'published']))->assertUnprocessable();
        $this->assertDatabaseCount('investment_projects', 0);
    }

    public function test_admin_publishes_a_project_as_inside_as_an_audited_action_and_a_reviewer_cannot(): void
    {
        $this->signInStaff('reviewer');
        $this->postJson('/api/v1/admin/investments/projects', $this->projectPayload())->assertForbidden();

        $admin = $this->signInStaff('admin');
        $id = (string) $this->postJson('/api/v1/admin/investments/projects', $this->projectPayload())->assertCreated()
            ->assertJsonPath('data.project.status', 'draft')->json('data.project.id');
        $this->post('/api/v1/admin/investments/projects/'.$id.'/media', ['kind' => 'current_state', 'file' => UploadedFile::fake()->image('site.jpg', 800, 600)], ['Accept' => 'application/json'])->assertCreated();
        $this->post('/api/v1/admin/investments/projects/'.$id.'/media', ['kind' => 'plan', 'file' => UploadedFile::fake()->create('plan.pdf', 50, 'application/pdf')], ['Accept' => 'application/json'])->assertCreated();
        $this->postJson('/api/v1/admin/investments/projects/'.$id.'/publish')->assertOk()->assertJsonPath('data.project.status', 'published');

        $this->getJson('/api/v1/public/investments/projects/'.$id)->assertOk()
            ->assertJsonPath('data.project.publisher.type', 'inside')
            ->assertJsonPath('data.project.publisher.name', 'INSIDE')
            ->assertJsonCount(1, 'data.project.media.plans');
        $this->assertDatabaseHas('audit_logs', ['event_type' => 'investment.project_published_as_inside', 'actor_id' => $admin->id, 'target_id' => $id]);
        $this->assertDatabaseHas('analytics_events', ['event_type' => 'investment.project_published', 'subject_id' => $id]);
        $this->assertDatabaseCount('investment_review_tasks', 0);

        [$developer] = $this->developer();
        $developerProject = $this->submittedProject($developer);
        $this->signInStaff('admin');
        $this->postJson('/api/v1/admin/investments/projects/'.$developerProject.'/publish')->assertConflict();
    }

    public function test_the_team_posts_progress_on_an_inside_project_without_a_review_step(): void
    {
        $admin = $this->signInStaff('admin');
        $id = (string) $this->postJson('/api/v1/admin/investments/projects', $this->projectPayload())->assertCreated()->json('data.project.id');
        $url = '/api/v1/admin/investments/projects/'.$id.'/progress-updates';
        $image = fn (): array => [UploadedFile::fake()->image('p.jpg', 800, 600)];

        // Only a published project carries progress.
        $this->post($url, ['percentage' => 55, 'note' => 'Slabs poured', 'images' => $image()], ['Accept' => 'application/json'])
            ->assertConflict()->assertJsonPath('error.code', 'PROJECT_NOT_PUBLISHED');
        $this->post('/api/v1/admin/investments/projects/'.$id.'/media', ['kind' => 'current_state', 'file' => UploadedFile::fake()->image('site.jpg', 800, 600)], ['Accept' => 'application/json'])->assertCreated();
        $this->postJson('/api/v1/admin/investments/projects/'.$id.'/publish')->assertOk();

        $this->post($url, ['percentage' => 55, 'note' => 'Slabs poured', 'images' => $image()], ['Accept' => 'application/json'])->assertCreated()
            ->assertJsonPath('data.project.completion_percentage', 55)
            ->assertJsonPath('data.project.progress_updates.0.status', 'approved');
        $this->post($url, ['percentage' => 30, 'note' => 'Re-surveyed', 'images' => $image()], ['Accept' => 'application/json'])
            ->assertUnprocessable()->assertJsonPath('error.code', 'PROGRESS_DECREASE_NOT_CONFIRMED');

        $this->getJson('/api/v1/public/investments/projects/'.$id)->assertOk()
            ->assertJsonPath('data.project.completion_percentage', 55)
            ->assertJsonPath('data.project.timeline.0.note', 'Slabs poured');
        $this->assertDatabaseHas('audit_logs', ['event_type' => 'investment.progress_update_published', 'actor_id' => $admin->id]);
        $this->assertDatabaseHas('analytics_events', ['event_type' => 'investment.progress_update_approved', 'subject_id' => $id]);
        $this->assertDatabaseCount('investment_review_tasks', 0);

        [$developer] = $this->developer();
        $developerProject = $this->publishedProject($developer);
        $this->signInStaff('admin');
        $this->post('/api/v1/admin/investments/projects/'.$developerProject.'/progress-updates', ['percentage' => 90, 'note' => 'Not ours', 'images' => $image()], ['Accept' => 'application/json'])
            ->assertConflict()->assertJsonPath('error.code', 'NOT_AN_INSIDE_DRAFT');
        $this->signInStaff('reviewer');
        $this->post($url, ['percentage' => 60, 'note' => 'No grant', 'images' => $image()], ['Accept' => 'application/json'])->assertForbidden();
    }

    private function taskIdFor(string $subjectId, int $submissionVersion): string
    {
        return (string) ReviewTask::query()
            ->where('subject_id', $subjectId)->where('submission_version', $submissionVersion)->value('id');
    }
}
