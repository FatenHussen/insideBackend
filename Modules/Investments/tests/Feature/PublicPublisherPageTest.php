<?php

namespace Modules\Investments\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Organizations\Infrastructure\Persistence\Models\Organization;
use Modules\Organizations\Infrastructure\Persistence\Models\OrganizationCapability;
use Tests\TestCase;

/**
 * «صفحة المطوّر العامة» (1:17748) and «صفحة شركة الاستثمار العامة»
 * (1:19216): the profile, its figures and the latest public items, served
 * only for an active organization with the matching active capability.
 */
class PublicPublisherPageTest extends TestCase
{
    use InvestmentTestHelpers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpInvestmentWorld();
    }

    public function test_the_developer_page_shows_the_profile_figures_and_public_projects(): void
    {
        [$developer, $organization] = $this->developer('Dar Al Iemar');
        $this->describe($organization);
        $this->publishedProject($developer);
        $this->insertProject(['publisher_type' => 'developer', 'developer_organization_id' => $organization->id]);
        $this->submittedProject($developer);
        $this->insertProject();

        $this->signOut();
        $this->getJson('/api/v1/public/investments/developers/'.$organization->id)->assertOk()
            ->assertJsonPath('data.organization.name', 'Dar Al Iemar')
            ->assertJsonPath('data.organization.type', 'property_developer')
            ->assertJsonPath('data.organization.about', 'Building in Damascus since 2009')
            ->assertJsonPath('data.organization.logo_url', route('api.v1.public.organizations.logo', $organization->id))
            ->assertJsonPath('data.organization.location.region.name.ar', 'المزة')
            ->assertJsonPath('data.organization.location.governorate.name.ar', 'دمشق')
            ->assertJsonPath('data.organization.contact.phone', '+963944000222')
            ->assertJsonPath('data.organization.contact.whatsapp', '+963933000111')
            ->assertJsonPath('data.stats.projects_count', 2)
            ->assertJsonPath('data.stats.units_count', 3)
            ->assertJsonPath('data.stats.completed_projects_count', null)
            ->assertJsonCount(2, 'data.recent_projects')
            ->assertJsonPath('data.recent_projects.0.publisher.logo_url', route('api.v1.public.organizations.logo', $organization->id))
            ->assertJsonPath('data.share_url', rtrim((string) config('inside.share_base_url'), '/').'/developers/'.$organization->id);

        $this->getJson('/api/v1/public/investments/companies/'.$organization->id)->assertNotFound();
        $organization->forceFill(['account_status' => 'suspended'])->save();
        $this->getJson('/api/v1/public/investments/developers/'.$organization->id)->assertNotFound();
        $organization->forceFill(['account_status' => 'active'])->save();
        OrganizationCapability::query()->where('organization_id', $organization->id)->update(['status' => OrganizationCapability::STATUS_INACTIVE]);
        $this->getJson('/api/v1/public/investments/developers/'.$organization->id)->assertNotFound();
        $this->getJson('/api/v1/public/investments/developers/01a2bdd4-0000-7000-8000-000000000000')->assertNotFound();
    }

    public function test_the_company_page_counts_open_and_closed_opportunities_and_sums_capital_per_currency(): void
    {
        [, $organization] = $this->company('Al Sham Capital');
        $owned = ['publisher_type' => 'company', 'company_organization_id' => $organization->id];
        $this->insertOpportunity($owned + ['title' => 'Jaramana mall', 'total_cost_amount' => '450000']);
        $this->insertOpportunity($owned + ['title' => 'Kiswah olive farm', 'total_cost_amount' => '120000.5000']);
        $this->insertOpportunity($owned + ['title' => 'Local fund', 'currency' => 'SYP', 'total_cost_amount' => '900000000']);
        $this->insertOpportunity($owned + ['title' => 'Closed hotel', 'total_cost_amount' => '900000', 'closed_at' => now()]);
        $this->insertOpportunity($owned + ['title' => 'Draft', 'status' => 'draft']);
        $this->insertOpportunity(['title' => 'INSIDE deal']);

        $response = $this->getJson('/api/v1/public/investments/companies/'.$organization->id)->assertOk()
            ->assertJsonPath('data.organization.name', 'Al Sham Capital')
            ->assertJsonPath('data.organization.type', 'investment_company')
            ->assertJsonPath('data.organization.logo_url', null)
            ->assertJsonPath('data.recent_opportunities.0.publisher.logo_url', null)
            ->assertJsonPath('data.stats.published_opportunities_count', 3)
            ->assertJsonPath('data.stats.closed_opportunities_count', 1)
            ->assertJsonPath('data.stats.total_capital', [
                ['amount' => '570000.5000', 'currency' => 'USD'],
                ['amount' => '900000000.0000', 'currency' => 'SYP'],
            ])
            ->assertJsonCount(3, 'data.recent_opportunities');
        $this->assertNotContains('Closed hotel', $response->json('data.recent_opportunities.*.title'));

        config(['inside.features.investments' => false]);
        $this->getJson('/api/v1/public/investments/companies/'.$organization->id)->assertNotFound();
    }

    private function describe(Organization $organization): void
    {
        $organization->forceFill([
            'description' => 'Building in Damascus since 2009',
            'region_id' => $this->regionId('damascus-mazzeh'),
            'whatsapp_number' => '+963933000111',
            'logo_path' => 'organizations/logo.jpg',
        ])->save();
    }
}
