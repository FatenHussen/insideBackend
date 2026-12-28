<?php

namespace Modules\Investments\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Catalog\Infrastructure\Persistence\Models\Neighborhood;
use Tests\TestCase;

/**
 * The search box and the governorate chips of the investment lists: `q`
 * also matches area names, a governorate covers its regions, a region wins
 * over a governorate, `organization_id` narrows to one publisher, and the
 * opportunity list gains a title search and the sector filter. Every item
 * names its governorate («المزة، دمشق»).
 */
class InvestmentBrowseFiltersTest extends TestCase
{
    use InvestmentTestHelpers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpInvestmentWorld();
    }

    public function test_project_search_matches_the_region_and_neighborhood_names_with_literal_wildcards(): void
    {
        $neighborhood = Neighborhood::query()->create([
            'region_id' => $this->regionId('damascus-mazzeh'), 'code' => 'mazzeh-86', 'name_ar' => 'المزة 86', 'name_en' => 'Mazzeh 86',
        ]);
        $inMazzeh = $this->insertProject(['name' => 'Qasioun Residence', 'neighborhood_id' => $neighborhood->id]);
        $inMalki = $this->insertProject(['name' => 'Malki Gardens', 'region_id' => $this->regionId('damascus-malki')]);
        $this->insertProject(['name' => 'Aleppo Heights', 'region_id' => $this->regionId('aleppo-city')]);

        $this->assertSame([$inMazzeh->id], $this->getJson('/api/v1/public/investments/projects?q=المزة')->assertOk()->json('data.items.*.id'));
        $this->assertSame([$inMazzeh->id], $this->getJson('/api/v1/public/investments/projects?q=86')->assertOk()->json('data.items.*.id'));
        $this->assertSame([$inMalki->id], $this->getJson('/api/v1/public/investments/projects?q=malki')->assertOk()->json('data.items.*.id'));
        $this->getJson('/api/v1/public/investments/projects?q=%25%25')->assertOk()->assertJsonPath('data.pagination.total', 0);
    }

    public function test_a_governorate_covers_its_regions_and_a_region_wins_over_it(): void
    {
        $mazzeh = $this->insertProject(['region_id' => $this->regionId('damascus-mazzeh')]);
        $malki = $this->insertProject(['region_id' => $this->regionId('damascus-malki')]);
        $aleppo = $this->insertProject(['region_id' => $this->regionId('aleppo-city')]);
        $damascus = $this->regionId('damascus');

        $ids = $this->getJson('/api/v1/public/investments/projects?governorate_id='.$damascus)->assertOk()->json('data.items.*.id');
        $this->assertEqualsCanonicalizing([$mazzeh->id, $malki->id], $ids);
        $this->assertSame([$aleppo->id], $this->getJson('/api/v1/public/investments/projects?governorate_id='.$damascus.'&region_id='.$this->regionId('aleppo-city'))->json('data.items.*.id'));
        $this->getJson('/api/v1/public/investments/projects?governorate_id='.$this->regionId('damascus-mazzeh'))->assertUnprocessable()->assertJsonValidationErrors('governorate_id', 'error.details');

        $dealInMazzeh = $this->insertOpportunity(['region_id' => $this->regionId('damascus-mazzeh')]);
        $this->insertOpportunity(['region_id' => $this->regionId('aleppo-city')]);
        $this->assertSame([$dealInMazzeh->id], $this->getJson('/api/v1/public/investments/opportunities?governorate_id='.$damascus)->assertOk()->json('data.items.*.id'));

        $this->getJson('/api/v1/public/investments/projects/'.$mazzeh->id)->assertOk()
            ->assertJsonPath('data.project.location.region.name.ar', 'المزة')
            ->assertJsonPath('data.project.location.governorate.id', $damascus)
            ->assertJsonPath('data.project.location.governorate.name.ar', 'دمشق');
        $this->getJson('/api/v1/public/investments/opportunities/'.$dealInMazzeh->id)->assertOk()
            ->assertJsonPath('data.opportunity.location.governorate.name.en', 'Damascus')
            ->assertJsonPath('data.opportunity.region.name.ar', 'المزة');
        $withoutRegion = $this->insertOpportunity();
        $this->getJson('/api/v1/public/investments/opportunities/'.$withoutRegion->id)->assertOk()
            ->assertJsonPath('data.opportunity.location.region', null)
            ->assertJsonPath('data.opportunity.location.governorate', null);
    }

    public function test_opportunities_are_searched_by_title_and_filtered_by_sector_and_publisher(): void
    {
        [, $capital] = $this->company('Al Sham Capital');
        [, $other] = $this->company('Other Capital');
        $mall = $this->insertOpportunity(['title' => 'Jaramana shopping mall', 'sector' => 'commercial', 'publisher_type' => 'company', 'company_organization_id' => $capital->id]);
        $farm = $this->insertOpportunity(['title' => 'Kiswah olive farm', 'sector' => 'agricultural', 'publisher_type' => 'company', 'company_organization_id' => $capital->id]);
        $this->insertOpportunity(['title' => 'Bab Touma 100%_hotel', 'sector' => 'tourism', 'publisher_type' => 'company', 'company_organization_id' => $other->id]);

        $this->assertSame([$mall->id], $this->getJson('/api/v1/public/investments/opportunities?q=mall')->assertOk()->json('data.items.*.id'));
        $this->getJson('/api/v1/public/investments/opportunities?q=%25%25')->assertOk()->assertJsonPath('data.pagination.total', 0);
        $this->getJson('/api/v1/public/investments/opportunities?q=x')->assertUnprocessable()->assertJsonValidationErrors('q', 'error.details');
        $this->assertSame([$farm->id], $this->getJson('/api/v1/public/investments/opportunities?sector=agricultural')->assertOk()->json('data.items.*.id'));
        $this->getJson('/api/v1/public/investments/opportunities?sector=industrial')->assertUnprocessable();
        $this->assertEqualsCanonicalizing([$mall->id, $farm->id], $this->getJson('/api/v1/public/investments/opportunities?organization_id='.$capital->id)->assertOk()->json('data.items.*.id'));

        [, $developer] = $this->developer();
        $project = $this->insertProject(['publisher_type' => 'developer', 'developer_organization_id' => $developer->id]);
        $this->insertProject();
        $this->assertSame([$project->id], $this->getJson('/api/v1/public/investments/projects?organization_id='.$developer->id)->assertOk()->json('data.items.*.id'));
    }
}
