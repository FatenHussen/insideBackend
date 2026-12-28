<?php

namespace Modules\Investments\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Identity\Infrastructure\Persistence\Models\User;
use Modules\Investments\Infrastructure\Persistence\Models\Interest;
use Tests\TestCase;

/**
 * The publisher figures on «حسابي/مطوّر» (1:16772), «حسابي/شركة استثمار»
 * (1:18347), «مشاريعي» and «فرصي»: views of the public detail, counted once
 * per viewer per day («860 مشاهدة»), how many registered interest in total
 * and this month («14 مهتم هذا الشهر»), and the count per status tab.
 */
class PublisherDashboardTest extends TestCase
{
    use InvestmentTestHelpers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpInvestmentWorld();
    }

    public function test_project_views_are_counted_once_per_viewer_per_day_and_shown_to_the_developer(): void
    {
        [$developer] = $this->developer();
        $id = $this->publishedProject($developer);
        $this->submittedProject($developer);
        $url = '/api/v1/public/investments/projects/'.$id;

        $this->signOut();
        $this->getJson($url, ['User-Agent' => 'Phone A'])->assertOk()->assertJsonMissingPath('data.project.views_count');
        $this->getJson($url, ['User-Agent' => 'Phone A'])->assertOk();
        $this->getJson($url, ['User-Agent' => 'Phone B'])->assertOk();
        $this->actingAsCustomer(User::factory()->create());
        $this->getJson($url, ['User-Agent' => 'Phone C'])->assertOk();
        $this->getJson($url, ['User-Agent' => 'Phone D'])->assertOk();
        $this->assertDatabaseCount('investment_views', 3);

        $this->travel(1)->days();
        $this->signOut();
        $this->getJson($url, ['User-Agent' => 'Phone A'])->assertOk();

        $this->actingAsCustomer($developer);
        $this->getJson('/api/v1/mobile/investments/developer/projects/'.$id)->assertOk()->assertJsonPath('data.project.views_count', 4);
        $this->getJson('/api/v1/mobile/investments/developer/projects')->assertOk()
            ->assertJsonPath('data.summary.total', 2)
            ->assertJsonPath('data.summary.by_status.published', 1)
            ->assertJsonPath('data.summary.by_status.pending_review', 1)
            ->assertJsonPath('data.summary.by_status.rejected', 0)
            ->assertJsonPath('data.summary.views_count', 4);
    }

    public function test_the_company_sees_interest_and_view_counts_but_never_identities(): void
    {
        [$company] = $this->company();
        $id = $this->publishedOpportunity($company);
        $seekers = [User::factory()->create(['display_name' => 'Hidden Seeker']), User::factory()->create()];
        foreach ($seekers as $seeker) {
            $this->actingAsCustomer($seeker);
            $this->postJson('/api/v1/mobile/investments/opportunities/'.$id.'/interest', [
                'disclaimer_acknowledged' => true, 'disclaimer_version_id' => $this->currentDisclaimerId(),
            ])->assertCreated();
            $this->getJson('/api/v1/public/investments/opportunities/'.$id)->assertOk()->assertJsonMissingPath('data.opportunity.interest_count');
        }
        Interest::query()->where('user_id', $seekers[0]->id)->update(['created_at' => now()->subMonthNoOverflow()->startOfMonth()]);

        $this->actingAsCustomer($company);
        $this->getJson('/api/v1/mobile/investments/company/opportunities/'.$id)->assertOk()
            ->assertJsonPath('data.opportunity.interest_count', 2)
            ->assertJsonPath('data.opportunity.views_count', 2);
        $list = $this->getJson('/api/v1/mobile/investments/company/opportunities')->assertOk()
            ->assertJsonPath('data.items.0.interest_count', 2)
            ->assertJsonPath('data.summary.interest_count', 2)
            ->assertJsonPath('data.summary.interests_this_month', 1)
            ->assertJsonPath('data.summary.views_count', 2)
            ->assertJsonPath('data.summary.by_status.published', 1);
        $this->assertStringNotContainsString('Hidden Seeker', (string) $list->getContent());
        $this->assertStringNotContainsString($seekers[0]->phone, (string) $list->getContent());
    }
}
