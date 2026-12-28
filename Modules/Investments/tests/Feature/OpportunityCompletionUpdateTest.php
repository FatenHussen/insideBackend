<?php

namespace Modules\Investments\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Identity\Infrastructure\Persistence\Models\User;
use Tests\TestCase;

/**
 * SRS R05 «تحديث نسبة الاكتمال بعد المراجعة»: a company's new completion
 * percentage waits for review like a project's progress update; the public
 * value moves only on approval and the company learns the outcome.
 */
class OpportunityCompletionUpdateTest extends TestCase
{
    use InvestmentTestHelpers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpInvestmentWorld();
    }

    public function test_a_completion_update_moves_the_public_percentage_only_once_approved(): void
    {
        [$company] = $this->company();
        $id = $this->publishedOpportunity($company);
        $url = '/api/v1/mobile/investments/company/opportunities/'.$id.'/completion-updates';

        $this->actingAsCustomer($company);
        $this->postJson($url, ['completion_percentage' => 101])->assertUnprocessable()->assertJsonValidationErrors('completion_percentage', 'error.details');
        $this->postJson($url, ['completion_percentage' => 35, 'note' => 'Foundations poured'])->assertCreated()
            ->assertJsonPath('data.opportunity.completion_percentage', 10)
            ->assertJsonPath('data.opportunity.completion_updates.0.completion_percentage', 35)
            ->assertJsonPath('data.opportunity.completion_updates.0.previous_percentage', 10)
            ->assertJsonPath('data.opportunity.completion_updates.0.status', 'pending_review');
        $this->postJson($url, ['completion_percentage' => 40])->assertConflict()->assertJsonPath('error.code', 'COMPLETION_UPDATE_PENDING');
        $this->assertDatabaseHas('audit_logs', ['event_type' => 'investment.completion_update_submitted', 'actor_id' => $company->id]);

        $this->signOut();
        $this->getJson('/api/v1/public/investments/opportunities/'.$id)->assertOk()
            ->assertJsonPath('data.opportunity.completion_percentage', 10)
            ->assertJsonMissingPath('data.opportunity.completion_updates');

        $this->signInStaff('reviewer');
        $task = $this->getJson('/api/v1/admin/investments/reviews?subject_type=opportunity_completion_update')->assertOk()
            ->assertJsonCount(1, 'data.items')->json('data.items.0');
        $this->assertSame($id, $task['opportunity_id']);
        $this->getJson('/api/v1/admin/investments/reviews/'.$task['id'])->assertOk()
            ->assertJsonPath('data.opportunity.id', $id)
            ->assertJsonPath('data.completion_update_id', $task['subject_id']);
        $token = $this->postJson('/api/v1/admin/investments/reviews/'.$task['id'].'/claim')->assertOk()->json('data.claim_token');
        $this->postJson('/api/v1/admin/investments/reviews/'.$task['id'].'/decision', ['decision' => 'request_changes', 'claim_token' => $token, 'reason' => 'Add photos'])
            ->assertUnprocessable()->assertJsonPath('error.code', 'REVIEW_DECISION_NOT_ALLOWED');
        $this->postJson('/api/v1/admin/investments/reviews/'.$task['id'].'/decision', ['decision' => 'approve', 'claim_token' => $token])->assertOk();

        $this->signOut();
        $this->getJson('/api/v1/public/investments/opportunities/'.$id)->assertOk()->assertJsonPath('data.opportunity.completion_percentage', 35);
        $this->assertDatabaseHas('notifications_inbox', ['type' => 'investment.completion_update_approved', 'recipient_id' => $company->id]);

        $this->actingAsCustomer($company);
        $this->postJson($url, ['completion_percentage' => 20])->assertCreated()->assertJsonPath('data.opportunity.completion_updates.0.status', 'pending_review');
        $this->decide($this->latestCompletionUpdateId($company, $id), 'reject', 'The figure does not match the site report');

        $this->actingAsCustomer($company);
        $this->getJson('/api/v1/mobile/investments/company/opportunities/'.$id)->assertOk()
            ->assertJsonPath('data.opportunity.completion_percentage', 35)
            ->assertJsonPath('data.opportunity.completion_updates.0.status', 'rejected')
            ->assertJsonPath('data.opportunity.completion_updates.0.decision_reason', 'The figure does not match the site report');
        $this->assertDatabaseHas('notifications_inbox', ['type' => 'investment.completion_update_rejected', 'recipient_id' => $company->id]);
    }

    public function test_only_a_published_opportunity_takes_completion_updates(): void
    {
        [$company] = $this->company();
        $pending = $this->submittedOpportunity($company);

        $this->postJson('/api/v1/mobile/investments/company/opportunities/'.$pending.'/completion-updates', ['completion_percentage' => 50])
            ->assertConflict()->assertJsonPath('error.code', 'OPPORTUNITY_NOT_PUBLISHED');

        [$other] = $this->company('Other Capital');
        $this->actingAsCustomer($other);
        $this->postJson('/api/v1/mobile/investments/company/opportunities/'.$pending.'/completion-updates', ['completion_percentage' => 50])->assertNotFound();
        $this->assertDatabaseCount('investment_opportunity_completion_updates', 0);
    }

    private function latestCompletionUpdateId(User $company, string $opportunityId): string
    {
        $this->actingAsCustomer($company);

        return (string) $this->getJson('/api/v1/mobile/investments/company/opportunities/'.$opportunityId)->json('data.opportunity.completion_updates.0.id');
    }
}
