<?php

namespace Modules\Investments\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Catalog\Database\Seeders\PropertyReferenceSeeder;
use Modules\Catalog\Infrastructure\Persistence\Models\PropertyType;
use Modules\Identity\Infrastructure\Persistence\Models\User;
use Tests\TestCase;

/**
 * Fields the approved screens show that the first release lacked: the
 * sequential numbers PRJ-0031 / OPP-0014 / INT-0387, the opportunity sector
 * and expected return range («تجاري · 12–16%»), and the unit property types
 * of a project («شقق ومكاتب»).
 */
class InvestmentDesignFieldsTest extends TestCase
{
    use InvestmentTestHelpers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpInvestmentWorld();
    }

    public function test_projects_opportunities_and_interests_get_sequential_references_shown_to_every_audience(): void
    {
        [$developer] = $this->developer();
        $first = $this->draftProject($developer, withImage: false);
        $this->deleteJson('/api/v1/mobile/investments/developer/projects/'.$first)->assertOk();
        $second = $this->publishedProject($developer);

        $this->actingAsCustomer($developer);
        $this->getJson('/api/v1/mobile/investments/developer/projects/'.$second)->assertOk()->assertJsonPath('data.project.reference', 'PRJ-0002');
        $this->signOut();
        $this->getJson('/api/v1/public/investments/projects/'.$second)->assertOk()->assertJsonPath('data.project.reference', 'PRJ-0002');

        [$company] = $this->company();
        $opportunity = $this->publishedOpportunity($company);
        $this->getJson('/api/v1/admin/investments/opportunities/'.$opportunity)->assertOk()->assertJsonPath('data.opportunity.reference', 'OPP-0001');
        $this->signOut();
        $this->getJson('/api/v1/public/investments/opportunities/'.$opportunity)->assertOk()->assertJsonPath('data.opportunity.reference', 'OPP-0001');

        $references = [];
        foreach ([User::factory()->create(), User::factory()->create()] as $seeker) {
            $this->actingAsCustomer($seeker);
            $references[] = $this->postJson('/api/v1/mobile/investments/opportunities/'.$opportunity.'/interest', [
                'disclaimer_acknowledged' => true, 'disclaimer_version_id' => $this->currentDisclaimerId(), 'expected_amount' => '25000',
            ])->assertCreated()
                ->assertJsonPath('data.interest.opportunity.reference', 'OPP-0001')
                ->assertJsonPath('data.interest.opportunity.title', 'Old Damascus hotel fund')
                ->json('data.interest.reference');
        }
        $this->assertSame(['INT-0001', 'INT-0002'], $references);
        $this->postJson('/api/v1/mobile/investments/opportunities/'.$opportunity.'/interest', [
            'disclaimer_acknowledged' => true, 'disclaimer_version_id' => $this->currentDisclaimerId(),
        ])->assertOk()->assertJsonPath('data.interest.reference', 'INT-0002');

        $this->signInStaff('admin');
        $this->assertEqualsCanonicalizing(['INT-0001', 'INT-0002'], $this->getJson('/api/v1/admin/investments/interests?opportunity_id='.$opportunity)->assertOk()->json('data.items.*.reference'));
    }

    public function test_the_reference_migration_numbers_existing_rows_in_creation_order(): void
    {
        $later = $this->insertProject(['created_at' => now()->subDay()]);
        $earlier = $this->insertProject(['created_at' => now()->subWeek()]);
        $opportunity = $this->insertOpportunity();
        $migration = require module_path('Investments', 'database/migrations/2026_12_28_175242_add_references_to_investment_tables.php');

        $migration->down();
        $this->assertFalse(Schema::hasColumn('investment_projects', 'reference'));
        $migration->up();

        $this->assertSame('PRJ-0001', DB::table('investment_projects')->where('id', $earlier->id)->value('reference'));
        $this->assertSame('PRJ-0002', DB::table('investment_projects')->where('id', $later->id)->value('reference'));
        $this->assertSame(1, (int) DB::table('investment_opportunities')->where('id', $opportunity->id)->value('reference_number'));
        $this->assertSame('PRJ-0003', $this->insertProject()->reference);
    }

    public function test_an_opportunity_takes_a_sector_and_an_expected_return_range(): void
    {
        [$company] = $this->company();
        $this->actingAsCustomer($company);
        $url = '/api/v1/mobile/investments/company/opportunities';

        $this->postJson($url, $this->opportunityPayload(['sector' => 'industrial']))->assertUnprocessable()->assertJsonValidationErrors('sector', 'error.details');
        $this->postJson($url, $this->opportunityPayload(['expected_return_percentage' => '12', 'expected_return_max_percentage' => '10']))
            ->assertUnprocessable()->assertJsonPath('error.code', 'EXPECTED_RETURN_RANGE_INVALID');
        $id = (string) $this->postJson($url, $this->opportunityPayload(['sector' => 'commercial', 'expected_return_percentage' => '12', 'expected_return_max_percentage' => '16']))
            ->assertCreated()
            ->assertJsonPath('data.opportunity.sector', 'commercial')
            ->assertJsonPath('data.opportunity.expected_return.percentage', '12.00')
            ->assertJsonPath('data.opportunity.expected_return.max_percentage', '16.00')
            ->json('data.opportunity.id');
        $this->patchJson($url.'/'.$id, ['expected_return_max_percentage' => '11'])->assertUnprocessable()->assertJsonPath('error.code', 'EXPECTED_RETURN_RANGE_INVALID');
        $this->patchJson($url.'/'.$id, ['expected_return_max_percentage' => null, 'sector' => 'tourism'])->assertOk()
            ->assertJsonPath('data.opportunity.expected_return.max_percentage', null)
            ->assertJsonPath('data.opportunity.sector', 'tourism');
    }

    public function test_project_units_name_their_property_types(): void
    {
        $this->seed(PropertyReferenceSeeder::class);
        $apartment = PropertyType::query()->where('code', 'apartment')->firstOrFail();
        $office = PropertyType::query()->where('code', 'office')->firstOrFail();
        $retired = PropertyType::query()->where('code', 'shop')->firstOrFail();
        $retired->forceFill(['is_active' => false])->save();
        [$developer] = $this->developer();
        $this->actingAsCustomer($developer);
        $units = [
            ['details' => 'Two bedrooms', 'area_sqm' => '95', 'price_amount' => '85000', 'price_currency' => 'USD', 'property_type_id' => $apartment->id],
            ['details' => 'Corner office', 'area_sqm' => '60', 'price_amount' => '70000', 'price_currency' => 'USD', 'property_type_id' => $office->id],
            ['details' => 'Three bedrooms', 'area_sqm' => '140', 'price_amount' => '120000', 'price_currency' => 'USD', 'property_type_id' => $apartment->id],
            ['details' => 'Storage', 'area_sqm' => '10', 'price_amount' => '5000', 'price_currency' => 'USD'],
        ];

        $this->postJson('/api/v1/mobile/investments/developer/projects', $this->projectPayload(['units' => [
            ['details' => 'Shop', 'area_sqm' => '30', 'price_amount' => '40000', 'price_currency' => 'USD', 'property_type_id' => $retired->id],
        ]]))->assertUnprocessable()->assertJsonValidationErrors('units.0.property_type_id', 'error.details');
        $response = $this->postJson('/api/v1/mobile/investments/developer/projects', $this->projectPayload(['units' => $units]))->assertCreated()
            ->assertJsonPath('data.project.units.0.property_type.code', 'apartment')
            ->assertJsonPath('data.project.units.0.property_type.name.ar', 'شقة')
            ->assertJsonPath('data.project.units.3.property_type', null);
        $this->assertSame(['apartment', 'office'], $response->json('data.project.unit_property_types.*.code'));
    }
}
