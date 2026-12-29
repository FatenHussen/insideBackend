<?php

namespace Modules\Organizations\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Modules\Identity\Infrastructure\Persistence\Models\User;
use Tests\TestCase;

/**
 * «6 منفّذ سابقاً» on the developer page (Figma 1:17748): the developer states
 * how many projects it delivered before joining; an office cannot.
 */
class DeveloperPastProjectsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['inside.features.investments' => true]);
    }

    public function test_a_developer_states_its_past_projects_and_its_page_shows_them(): void
    {
        $developerId = $this->register('property_developer', ['past_projects_count' => 4]);
        $this->patchJson('/api/v1/mobile/organizations/'.$developerId, ['past_projects_count' => 6])->assertOk()
            ->assertJsonPath('data.organization.past_projects_count', 6);
        $this->patchJson('/api/v1/mobile/organizations/'.$developerId, ['past_projects_count' => 1000])
            ->assertUnprocessable()->assertJsonValidationErrors(['past_projects_count'], 'error.details');

        DB::table('organization_capabilities')->where('organization_id', $developerId)->update(['status' => 'active']);
        $this->getJson('/api/v1/public/investments/developers/'.$developerId)->assertOk()
            ->assertJsonPath('data.stats.completed_projects_count', 6);
    }

    public function test_an_office_cannot_record_past_projects(): void
    {
        $this->actingAsCustomer(User::factory()->create());
        $this->postJson('/api/v1/mobile/organizations', $this->profile() + ['past_projects_count' => 3])
            ->assertUnprocessable()->assertJsonValidationErrors(['past_projects_count'], 'error.details');

        $officeId = $this->register('real_estate_office');
        $this->patchJson('/api/v1/mobile/organizations/'.$officeId, ['past_projects_count' => 3])
            ->assertUnprocessable()->assertJsonValidationErrors(['past_projects_count'], 'error.details');
        $this->assertDatabaseHas('organizations', ['id' => $officeId, 'past_projects_count' => null]);
    }

    /** @param  array<string, mixed>  $extra */
    private function register(string $type, array $extra = []): string
    {
        $this->actingAsCustomer(User::factory()->create());

        return (string) $this->postJson('/api/v1/mobile/organizations', $this->profile() + ['type' => $type] + $extra)
            ->assertCreated()->json('data.organization.id');
    }

    /** @return array<string, mixed> */
    private function profile(): array
    {
        return [
            'commercial_name' => 'دار الإعمار', 'address' => 'دمشق', 'contact_numbers' => ['+963944123456'],
            'region_id' => DB::table('catalog_regions')->where('kind', 'region')->where('is_active', true)->value('id'),
        ];
    }

    private function actingAsCustomer(User $user): void
    {
        $this->withoutToken();
        $this->app['auth']->forgetGuards();
        Sanctum::actingAs($user, ['customer']);
    }
}
