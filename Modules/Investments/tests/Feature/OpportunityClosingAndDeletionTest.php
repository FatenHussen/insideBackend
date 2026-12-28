<?php

namespace Modules\Investments\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Identity\Infrastructure\Persistence\Models\User;
use Tests\TestCase;

/**
 * Screens «إغلاق الفرصة» (1:18667), «فرصة استثمار/مغلقة» (1:4788) and the
 * rejected opportunity and project screens (1:19159, 1:17691): a company
 * closes a published opportunity early, a closed one stays public and reads
 * as closed, and a publisher deletes an item that was never public.
 */
class OpportunityClosingAndDeletionTest extends TestCase
{
    use InvestmentTestHelpers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpInvestmentWorld();
    }

    public function test_a_company_closes_a_published_opportunity_and_it_reads_as_closed(): void
    {
        [$company] = $this->company();
        $id = $this->publishedOpportunity($company);
        $pending = $this->submittedOpportunity($company);
        $url = '/api/v1/mobile/investments/company/opportunities/'.$id;

        $this->getJson($url)->assertOk()->assertJsonPath('data.opportunity.is_open', true)->assertJsonPath('data.opportunity.closed_at', null);
        $this->postJson($url.'/close', ['reason' => 'Capital fully committed'])->assertOk()
            ->assertJsonPath('data.opportunity.is_open', false)
            ->assertJsonPath('data.opportunity.close_reason', 'Capital fully committed')
            ->assertJsonPath('data.opportunity.status', 'published');
        $this->postJson($url.'/close')->assertConflict()->assertJsonPath('error.code', 'OPPORTUNITY_CLOSED');
        $this->postJson('/api/v1/mobile/investments/company/opportunities/'.$pending.'/close')->assertConflict()->assertJsonPath('error.code', 'OPPORTUNITY_NOT_PUBLISHED');
        $this->assertDatabaseHas('audit_logs', ['event_type' => 'investment.opportunity_closed', 'target_id' => $id]);

        $this->assertSame([$id], $this->getJson('/api/v1/mobile/investments/company/opportunities?status=closed')->assertOk()->json('data.items.*.id'));
        $this->getJson('/api/v1/mobile/investments/company/opportunities?status=published')->assertOk()->assertJsonPath('data.pagination.total', 0);
        $this->getJson('/api/v1/mobile/investments/company/opportunities')->assertOk()
            ->assertJsonPath('data.summary.total', 2)
            ->assertJsonPath('data.summary.by_status.closed', 1)
            ->assertJsonPath('data.summary.by_status.published', 0)
            ->assertJsonPath('data.summary.by_status.pending_review', 1);

        $this->signOut();
        $this->getJson('/api/v1/public/investments/opportunities/'.$id)->assertOk()->assertJsonPath('data.opportunity.is_open', false)
            ->assertJsonMissingPath('data.opportunity.close_reason');
        $this->assertSame([$id], $this->getJson('/api/v1/public/investments/opportunities')->assertOk()->json('data.items.*.id'));
        $this->getJson('/api/v1/public/investments/opportunities?open_only=1')->assertOk()->assertJsonPath('data.pagination.total', 0);

        $this->actingAsCustomer(User::factory()->create());
        $this->postJson('/api/v1/mobile/investments/opportunities/'.$id.'/interest', [
            'disclaimer_acknowledged' => true, 'disclaimer_version_id' => $this->currentDisclaimerId(),
        ])->assertConflict()->assertJsonPath('error.code', 'OPPORTUNITY_CLOSED');
    }

    public function test_an_opportunity_past_its_closing_day_reads_as_closed(): void
    {
        $past = $this->insertOpportunity(['collection_closes_on' => now()->subDay()->toDateString(), 'investment_starts_on' => now()->addDay()->toDateString()]);
        $today = $this->insertOpportunity(['collection_closes_on' => now()->toDateString()]);

        $items = collect($this->getJson('/api/v1/public/investments/opportunities')->assertOk()->json('data.items'))->keyBy('id');
        $this->assertFalse($items[$past->id]['is_open']);
        $this->assertTrue($items[$today->id]['is_open']);
        $this->assertSame([$today->id], $this->getJson('/api/v1/public/investments/opportunities?open_only=1')->json('data.items.*.id'));
    }

    public function test_a_rejected_opportunity_can_be_deleted_but_a_public_one_cannot(): void
    {
        [$company] = $this->company();
        $rejected = $this->submittedOpportunity($company);
        $this->decide($rejected, 'reject', 'The feasibility study is incomplete');
        $published = $this->publishedOpportunity($company);
        $pending = $this->submittedOpportunity($company);
        $base = '/api/v1/mobile/investments/company/opportunities/';

        $this->actingAsCustomer($company);
        $this->deleteJson($base.$published)->assertConflict()->assertJsonPath('error.code', 'OPPORTUNITY_NOT_EDITABLE');
        $this->deleteJson($base.$pending)->assertConflict()->assertJsonPath('error.code', 'OPPORTUNITY_NOT_EDITABLE');
        $this->deleteJson($base.$rejected)->assertOk()->assertJsonPath('data.deleted', true);
        $this->getJson($base.$rejected)->assertNotFound();
        $this->deleteJson($base.$rejected)->assertNotFound();
        $this->assertEqualsCanonicalizing([$published, $pending], $this->getJson('/api/v1/mobile/investments/company/opportunities')->json('data.items.*.id'));
        $this->assertSoftDeleted('investment_opportunities', ['id' => $rejected]);
        $this->assertDatabaseHas('audit_logs', ['event_type' => 'investment.opportunity_deleted', 'target_id' => $rejected]);

        [$intruder] = $this->company('Other Capital');
        $this->actingAsCustomer($intruder);
        $this->deleteJson($base.$pending)->assertNotFound();
    }

    public function test_a_rejected_project_can_be_deleted_but_a_published_one_cannot(): void
    {
        [$developer] = $this->developer();
        $rejected = $this->submittedProject($developer);
        $this->decide($rejected, 'reject', 'The current-state photos are outdated');
        $published = $this->publishedProject($developer);
        $draft = $this->draftProject($developer, withImage: false);
        $base = '/api/v1/mobile/investments/developer/projects/';

        $this->actingAsCustomer($developer);
        $this->deleteJson($base.$published)->assertConflict()->assertJsonPath('error.code', 'PROJECT_NOT_EDITABLE');
        $this->deleteJson($base.$rejected)->assertOk()->assertJsonPath('data.deleted', true);
        $this->deleteJson($base.$draft)->assertOk();
        $this->assertSame([$published], $this->getJson('/api/v1/mobile/investments/developer/projects')->json('data.items.*.id'));
        $this->assertSoftDeleted('investment_projects', ['id' => $rejected]);
        $this->assertDatabaseHas('audit_logs', ['event_type' => 'investment.project_deleted', 'target_id' => $rejected]);

        $this->signInStaff('reviewer');
        $this->getJson('/api/v1/admin/investments/reviews?status=decided')->assertOk();
    }
}
