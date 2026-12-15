<?php

namespace Modules\Investments\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

/**
 * The units tab shows each unit as available, reserved or sold. Availability
 * is operational data: the publisher keeps it current after publication
 * without sending the project back to review.
 */
class ProjectUnitAvailabilityTest extends TestCase
{
    use InvestmentTestHelpers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpInvestmentWorld();
    }

    public function test_a_developer_marks_a_published_unit_sold_without_another_review(): void
    {
        [$developer] = $this->developer();
        $id = $this->publishedProject($developer);
        $this->actingAsCustomer($developer);
        $unitId = (string) $this->getJson('/api/v1/mobile/investments/developer/projects/'.$id)->assertOk()->json('data.project.units.0.id');

        $this->patchJson('/api/v1/mobile/investments/developer/projects/'.$id.'/units/'.$unitId, ['availability' => 'sold'])->assertOk()
            ->assertJsonPath('data.project.status', 'published')
            ->assertJsonPath('data.project.units.0.availability', 'sold');
        $this->assertDatabaseHas('audit_logs', ['event_type' => 'investment.project_unit_availability_changed']);

        $public = $this->getJson('/api/v1/public/investments/projects/'.$id)->assertOk()
            ->assertJsonPath('data.project.units.0.availability', 'sold');
        $this->assertSame($public->json('data.project.units_count') - 1, $public->json('data.project.available_units_count'));
    }

    public function test_availability_is_validated_and_scoped_to_the_developers_own_project(): void
    {
        [$developer] = $this->developer();
        $id = $this->publishedProject($developer);
        [$otherDeveloper] = $this->developer('Other Developments');
        $otherId = $this->publishedProject($otherDeveloper);

        $this->actingAsCustomer($developer);
        $unitId = (string) $this->getJson('/api/v1/mobile/investments/developer/projects/'.$id)->json('data.project.units.0.id');
        $this->patchJson('/api/v1/mobile/investments/developer/projects/'.$id.'/units/'.$unitId, ['availability' => 'demolished'])
            ->assertUnprocessable()->assertJsonValidationErrors(['availability'], 'error.details');
        $this->patchJson('/api/v1/mobile/investments/developer/projects/'.$otherId.'/units/'.$unitId, ['availability' => 'sold'])->assertNotFound();

        $this->actingAsCustomer($otherDeveloper);
        $otherUnitId = (string) $this->getJson('/api/v1/mobile/investments/developer/projects/'.$otherId)->json('data.project.units.0.id');
        $this->patchJson('/api/v1/mobile/investments/developer/projects/'.$otherId.'/units/'.$unitId, ['availability' => 'sold'])
            ->assertNotFound()->assertJsonPath('error.code', 'PROJECT_UNIT_NOT_FOUND');
        $this->patchJson('/api/v1/mobile/investments/developer/projects/'.$otherId.'/units/'.$otherUnitId, ['availability' => 'reserved'])->assertOk()
            ->assertJsonPath('data.project.units.0.availability', 'reserved');
    }

    public function test_the_starting_price_counts_available_units_and_a_resave_keeps_their_state(): void
    {
        [$developer] = $this->developer();
        $units = [
            ['unit_code' => 'A-1', 'details' => 'Two rooms', 'area_sqm' => '90', 'price_amount' => '120000', 'price_currency' => 'USD'],
            ['unit_code' => 'A-2', 'details' => 'Three rooms', 'area_sqm' => '130', 'price_amount' => '180000', 'price_currency' => 'USD'],
        ];
        $id = $this->draftProject($developer, ['units' => $units]);
        $path = '/api/v1/mobile/investments/developer/projects/'.$id;
        $cheapest = (string) $this->getJson($path)->assertOk()->assertJsonPath('data.project.starting_price.amount', '120000.0000')
            ->json('data.project.units.0.id');

        // A sold unit no longer sets the "starting from" price, though the price range still covers it.
        $this->patchJson($path.'/units/'.$cheapest, ['availability' => 'sold'])->assertOk()
            ->assertJsonPath('data.project.starting_price', ['amount' => '180000.0000', 'currency' => 'USD'])
            ->assertJsonPath('data.project.price_ranges.0.min_price', '120000.0000');

        // Re-saving the draft's units without availability keeps each unit code's state.
        $this->patchJson($path, ['units' => $units])->assertOk()
            ->assertJsonPath('data.project.units.0.availability', 'sold')
            ->assertJsonPath('data.project.units.1.availability', 'available');

        $this->patchJson($path.'/units/'.$this->getJson($path)->json('data.project.units.1.id'), ['availability' => 'reserved'])->assertOk()
            ->assertJsonPath('data.project.starting_price', null);
    }

    public function test_staff_keep_an_inside_project_units_current(): void
    {
        $this->signInStaff('admin');
        $id = (string) $this->postJson('/api/v1/admin/investments/projects', $this->projectPayload())->assertCreated()->json('data.project.id');
        $this->post('/api/v1/admin/investments/projects/'.$id.'/media', ['kind' => 'current_state', 'file' => UploadedFile::fake()->image('site.jpg', 800, 600)], ['Accept' => 'application/json'])->assertCreated();
        $this->postJson('/api/v1/admin/investments/projects/'.$id.'/publish')->assertOk();
        $unitId = (string) $this->getJson('/api/v1/admin/investments/projects/'.$id)->json('data.project.units.0.id');

        $this->patchJson('/api/v1/admin/investments/projects/'.$id.'/units/'.$unitId, ['availability' => 'reserved'])->assertOk()
            ->assertJsonPath('data.project.units.0.availability', 'reserved');

        $this->signInStaff('reviewer');
        $this->patchJson('/api/v1/admin/investments/projects/'.$id.'/units/'.$unitId, ['availability' => 'sold'])->assertForbidden();
    }
}
