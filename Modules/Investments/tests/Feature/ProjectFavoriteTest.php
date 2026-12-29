<?php

namespace Modules\Investments\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Identity\Infrastructure\Persistence\Models\User;
use Tests\TestCase;

/**
 * The heart on the project screen (1:4613): saving and removing a project
 * are idempotent, the project says whether the signed-in customer saved it,
 * and the saved list keeps a project that stopped being public as
 * unavailable.
 */
class ProjectFavoriteTest extends TestCase
{
    use InvestmentTestHelpers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpInvestmentWorld();
    }

    public function test_a_customer_saves_and_removes_a_project_idempotently(): void
    {
        $project = $this->insertProject(['name' => 'Qasioun Residence']);
        $draft = $this->insertProject(['status' => 'draft']);
        $customer = User::factory()->create();
        $favorite = '/api/v1/mobile/investments/projects/'.$project->id.'/favorite';

        $this->getJson('/api/v1/public/investments/projects/'.$project->id)->assertOk()->assertJsonPath('data.project.is_favorite', null);
        $this->postJson($favorite)->assertUnauthorized();

        $this->actingAsCustomer($customer);
        $this->getJson('/api/v1/public/investments/projects/'.$project->id)->assertOk()->assertJsonPath('data.project.is_favorite', false);
        $this->postJson($favorite)->assertCreated()->assertJsonPath('data.favorited', true);
        $this->postJson($favorite)->assertOk()->assertJsonPath('data.favorited', true);
        $this->assertDatabaseCount('investment_project_favorites', 1);
        $this->postJson('/api/v1/mobile/investments/projects/'.$draft->id.'/favorite')->assertNotFound();

        $this->getJson('/api/v1/public/investments/projects/'.$project->id)->assertOk()->assertJsonPath('data.project.is_favorite', true);
        $this->getJson('/api/v1/public/investments/projects')->assertOk()->assertJsonPath('data.items.0.is_favorite', true);
        $this->getJson('/api/v1/mobile/investments/favorites/projects')->assertOk()
            ->assertJsonPath('data.pagination.total', 1)
            ->assertJsonPath('data.items.0.id', $project->id)
            ->assertJsonPath('data.items.0.availability', 'available')
            ->assertJsonPath('data.items.0.name', 'Qasioun Residence')
            ->assertJsonPath('data.items.0.is_favorite', true);

        $this->actingAsCustomer(User::factory()->create());
        $this->getJson('/api/v1/public/investments/projects/'.$project->id)->assertOk()->assertJsonPath('data.project.is_favorite', false);
        $this->getJson('/api/v1/mobile/investments/favorites/projects')->assertOk()->assertJsonPath('data.pagination.total', 0);

        $this->actingAsCustomer($customer);
        $this->deleteJson($favorite)->assertOk()->assertJsonPath('data.favorited', false);
        $this->deleteJson($favorite)->assertOk()->assertJsonPath('data.favorited', false);
        $this->getJson('/api/v1/public/investments/projects/'.$project->id)->assertOk()->assertJsonPath('data.project.is_favorite', false);
    }

    public function test_a_saved_project_that_stops_being_public_stays_listed_as_unavailable(): void
    {
        [, $organization] = $this->developer();
        $project = $this->insertProject(['name' => 'Rabweh Towers', 'publisher_type' => 'developer', 'developer_organization_id' => $organization->id]);
        $customer = User::factory()->create();
        $this->actingAsCustomer($customer);
        $this->postJson('/api/v1/mobile/investments/projects/'.$project->id.'/favorite')->assertCreated();

        $organization->forceFill(['account_status' => 'suspended'])->save();
        $this->getJson('/api/v1/mobile/investments/favorites/projects')->assertOk()
            ->assertJsonPath('data.items.0.id', $project->id)
            ->assertJsonPath('data.items.0.availability', 'unavailable')
            ->assertJsonPath('data.items.0.reference', $project->reference)
            ->assertJsonPath('data.items.0.name', 'Rabweh Towers')
            ->assertJsonMissingPath('data.items.0.units');
        $this->deleteJson('/api/v1/mobile/investments/projects/'.$project->id.'/favorite')->assertOk();
        $this->assertDatabaseCount('investment_project_favorites', 0);

        config(['inside.features.investments' => false]);
        $this->getJson('/api/v1/mobile/investments/favorites/projects')->assertNotFound();
    }
}
