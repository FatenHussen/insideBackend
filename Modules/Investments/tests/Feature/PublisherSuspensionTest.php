<?php

namespace Modules\Investments\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Identity\Infrastructure\Persistence\Models\User;
use Tests\TestCase;

/**
 * A suspended developer's projects and a suspended company's opportunities
 * leave every public read and take no new interest until the account
 * returns, as a suspended office's listings do; INSIDE items are unaffected.
 * The suspended publisher is told ORGANIZATION_SUSPENDED before any
 * capability check.
 */
class PublisherSuspensionTest extends TestCase
{
    use InvestmentTestHelpers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpInvestmentWorld();
    }

    public function test_a_suspended_developers_projects_are_hidden_and_the_developer_is_told_why(): void
    {
        [$developer, $organization] = $this->developer();
        $id = $this->publishedProject($developer);
        $inside = $this->insertProject();
        $this->signOut();
        $mediaUrl = (string) $this->getJson('/api/v1/public/investments/projects/'.$id)->assertOk()->json('data.project.media.current_state.0.url');
        $this->get($mediaUrl)->assertOk();

        $organization->forceFill(['account_status' => 'suspended'])->save();
        $this->getJson('/api/v1/public/investments/projects/'.$id)->assertNotFound();
        $this->get($mediaUrl)->assertNotFound();
        $this->assertSame([$inside->id], $this->getJson('/api/v1/public/investments/projects')->assertOk()->json('data.items.*.id'));

        $this->actingAsCustomer($developer);
        $this->getJson('/api/v1/mobile/investments/developer/projects')->assertForbidden()->assertJsonPath('error.code', 'ORGANIZATION_SUSPENDED');
        $this->postJson('/api/v1/mobile/investments/developer/projects', $this->projectPayload())->assertForbidden()->assertJsonPath('error.code', 'ORGANIZATION_SUSPENDED');

        $organization->forceFill(['account_status' => 'active'])->save();
        $this->signOut();
        $this->getJson('/api/v1/public/investments/projects/'.$id)->assertOk();

        $this->actingAsCustomer(User::factory()->create());
        $this->getJson('/api/v1/mobile/investments/developer/projects')->assertForbidden()->assertJsonPath('error.code', 'CAPABILITY_NOT_ACTIVE');
    }

    public function test_a_suspended_companys_opportunities_are_hidden_and_take_no_interest(): void
    {
        [$company, $organization] = $this->company();
        $id = $this->publishedOpportunity($company);
        $inside = $this->insertOpportunity();
        $organization->forceFill(['account_status' => 'suspended'])->save();

        $this->signOut();
        $this->getJson('/api/v1/public/investments/opportunities/'.$id)->assertNotFound();
        $this->assertSame([$inside->id], $this->getJson('/api/v1/public/investments/opportunities')->assertOk()->json('data.items.*.id'));

        $this->actingAsCustomer(User::factory()->create());
        $this->postJson('/api/v1/mobile/investments/opportunities/'.$id.'/interest', [
            'disclaimer_acknowledged' => true, 'disclaimer_version_id' => $this->currentDisclaimerId(),
        ])->assertNotFound();
        $this->assertDatabaseCount('investment_interests', 0);
        $this->postJson('/api/v1/mobile/investments/opportunities/'.$inside->id.'/interest', [
            'disclaimer_acknowledged' => true, 'disclaimer_version_id' => $this->currentDisclaimerId(),
        ])->assertCreated();

        $this->actingAsCustomer($company);
        $this->getJson('/api/v1/mobile/investments/company/opportunities')->assertForbidden()->assertJsonPath('error.code', 'ORGANIZATION_SUSPENDED');
    }
}
