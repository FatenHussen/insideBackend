<?php

namespace Modules\Investments\Tests\Feature;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Modules\AccessControl\Database\Seeders\AccessControlDatabaseSeeder;
use Modules\Catalog\Database\Seeders\GeographySeeder;
use Modules\Catalog\Infrastructure\Persistence\Models\Region;
use Modules\Identity\Infrastructure\Persistence\Models\StaffUser;
use Modules\Identity\Infrastructure\Persistence\Models\User;
use Modules\Investments\Database\Seeders\InvestmentDisclaimerSeeder;
use Modules\Investments\Infrastructure\Persistence\Models\DisclaimerVersion;
use Modules\Investments\Infrastructure\Persistence\Models\Opportunity;
use Modules\Investments\Infrastructure\Persistence\Models\Project;
use Modules\Organizations\Database\Seeders\CapabilityDocumentRequirementSeeder;
use Modules\Organizations\Infrastructure\Persistence\Models\Organization;
use Modules\Organizations\Infrastructure\Persistence\Models\OrganizationCapability;

/**
 * Shared setup for investment tests: the open feature gate, catalog, roles,
 * capability requirements, the first disclaimer, a fake private disk, and
 * helpers that drive publication and review through the HTTP API.
 */
trait InvestmentTestHelpers
{
    protected function setUpInvestmentWorld(): void
    {
        config(['inside.features.investments' => true]);
        Storage::fake('local');
        Storage::fake('public');
        $this->seed(GeographySeeder::class);
        $this->seed(AccessControlDatabaseSeeder::class);
        $this->seed(CapabilityDocumentRequirementSeeder::class);
        $this->seed(InvestmentDisclaimerSeeder::class);
    }

    protected function actingAsCustomer(User $user): void
    {
        $this->withoutToken();
        $this->app['auth']->forgetGuards();
        // The staff bearer token of an earlier step must not ride along.
        $this->withoutToken();
        Sanctum::actingAs($user, ['customer']);
    }

    protected function signInStaff(string $role): StaffUser
    {
        $staff = StaffUser::factory()->create(['mfa_confirmed_at' => now()]);
        $staff->assignRole($role);
        $this->app['auth']->forgetGuards();
        $this->actingAsStaff($staff);

        return $staff;
    }

    /**
     * An organization whose listed capabilities are already active, for tests
     * that start after UC-30.
     *
     * @param  list<string>  $capabilities
     * @return array{0: User, 1: Organization}
     */
    protected function organizationWith(array $capabilities, string $name = 'Inside Developments'): array
    {
        $owner = User::factory()->create();
        $organization = new Organization;
        $organization->forceFill([
            'owner_user_id' => $owner->id,
            'slug' => 'org-'.bin2hex(random_bytes(4)),
            'commercial_name' => $name,
            'commercial_registration_number' => 'CR '.bin2hex(random_bytes(3)),
            'commercial_registration_hash' => hash('sha256', random_bytes(16)),
            'address' => 'Damascus',
            'contact_numbers' => ['+963944000222'],
            'verification_status' => 'draft',
            'account_status' => 'active',
        ])->save();
        foreach ($capabilities as $type) {
            OrganizationCapability::query()->create(['organization_id' => $organization->id, 'type' => $type, 'status' => OrganizationCapability::STATUS_ACTIVE]);
        }

        return [$owner, $organization];
    }

    /** @return array{0: User, 1: Organization} */
    protected function developer(string $name = 'Inside Developments'): array
    {
        return $this->organizationWith([OrganizationCapability::TYPE_DEVELOPER], $name);
    }

    /** @return array{0: User, 1: Organization} */
    protected function company(string $name = 'Inside Capital'): array
    {
        return $this->organizationWith([OrganizationCapability::TYPE_INVESTMENT_COMPANY], $name);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    protected function projectPayload(array $overrides = []): array
    {
        return $overrides + [
            'name' => 'Mazzeh Towers',
            'description' => 'Three residential towers',
            'region_id' => Region::query()->where('code', 'damascus-mazzeh')->firstOrFail()->id,
            'current_status_note' => 'Structure complete up to the fifth floor',
            'completion_percentage' => 40,
            'delivery_date' => now()->addYear()->toDateString(),
            'payment_method' => 'both',
            'units' => [
                ['details' => '2 bedrooms, north view', 'area_sqm' => '95.50', 'price_amount' => '85000.2500', 'price_currency' => 'USD'],
                ['details' => '3 bedrooms, corner', 'area_sqm' => '140', 'price_amount' => '120000', 'price_currency' => 'USD'],
                ['details' => 'Studio', 'area_sqm' => '45', 'price_amount' => '650000000', 'price_currency' => 'SYP'],
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    protected function opportunityPayload(array $overrides = []): array
    {
        return $overrides + [
            'kind' => 'collective_fund',
            'title' => 'Old Damascus hotel fund',
            'underlying_description' => 'Restoration of a heritage house into a boutique hotel',
            'currency' => 'USD',
            'total_cost_amount' => '500000',
            'minimum_participation_amount' => '5000.5000',
            'collection_closes_on' => now()->addMonth()->toDateString(),
            'investment_starts_on' => now()->addMonths(2)->toDateString(),
            'expected_return_percentage' => '12.50',
            'expected_return_note' => 'Annual, after operating costs',
            'funds_return_on' => now()->addYears(3)->toDateString(),
            'completion_percentage' => 10,
        ];
    }

    /** @param array<string, mixed> $overrides */
    protected function draftProject(User $developer, array $overrides = [], bool $withImage = true): string
    {
        $this->actingAsCustomer($developer);
        $id = (string) $this->postJson('/api/v1/mobile/investments/developer/projects', $this->projectPayload($overrides))->assertCreated()->json('data.project.id');
        if ($withImage) {
            $this->post('/api/v1/mobile/investments/developer/projects/'.$id.'/media', [
                'kind' => 'current_state', 'file' => UploadedFile::fake()->image('site.jpg', 800, 600),
            ], ['Accept' => 'application/json'])->assertCreated();
        }

        return $id;
    }

    /** @param array<string, mixed> $overrides */
    protected function submittedProject(User $developer, array $overrides = []): string
    {
        $id = $this->draftProject($developer, $overrides);
        $this->postJson('/api/v1/mobile/investments/developer/projects/'.$id.'/submit')->assertOk()->assertJsonPath('data.project.status', 'pending_review');

        return $id;
    }

    protected function publishedProject(User $developer): string
    {
        $id = $this->submittedProject($developer);
        $this->decide($id, 'approve');

        return $id;
    }

    /** @param array<string, mixed> $overrides */
    protected function submittedOpportunity(User $company, array $overrides = []): string
    {
        $this->actingAsCustomer($company);
        $id = (string) $this->postJson('/api/v1/mobile/investments/company/opportunities', $this->opportunityPayload($overrides))->assertCreated()->json('data.opportunity.id');
        $this->postJson('/api/v1/mobile/investments/company/opportunities/'.$id.'/submit')->assertOk()->assertJsonPath('data.opportunity.status', 'pending_review');

        return $id;
    }

    protected function publishedOpportunity(User $company): string
    {
        $id = $this->submittedOpportunity($company);
        $this->decide($id, 'approve');

        return $id;
    }

    /** Claims and decides the open review task for a subject as a reviewer. */
    protected function decide(string $subjectId, string $decision, ?string $reason = null): void
    {
        $this->signInStaff('reviewer');
        $taskId = $this->getJson('/api/v1/admin/investments/reviews')->assertOk()->collect('data.items')->firstWhere('subject_id', $subjectId)['id'];
        $token = $this->postJson('/api/v1/admin/investments/reviews/'.$taskId.'/claim')->assertOk()->json('data.claim_token');
        $this->postJson('/api/v1/admin/investments/reviews/'.$taskId.'/decision', array_filter([
            'decision' => $decision, 'claim_token' => $token, 'reason' => $reason,
        ]))->assertOk();
    }

    protected function regionId(string $code): string
    {
        return Region::query()->where('code', $code)->firstOrFail()->id;
    }

    /**
     * A published INSIDE project written straight to the table, for tests of
     * browsing that need many rows rather than the publication flow.
     *
     * @param  array<string, mixed>  $attributes
     */
    protected function insertProject(array $attributes = []): Project
    {
        $project = new Project;
        $project->forceFill($attributes + Project::nextReference() + [
            'publisher_type' => Project::PUBLISHER_INSIDE,
            'name' => 'Seeded project',
            'region_id' => $this->regionId('damascus-mazzeh'),
            'completion_percentage' => 10,
            'delivery_date' => now()->addYear()->toDateString(),
            'payment_method' => Project::PAYMENT_CASH,
            'status' => Project::STATUS_PUBLISHED,
            'published_at' => now(),
        ])->save();

        return $project;
    }

    /**
     * A published INSIDE opportunity written straight to the table.
     *
     * @param  array<string, mixed>  $attributes
     */
    protected function insertOpportunity(array $attributes = []): Opportunity
    {
        $opportunity = new Opportunity;
        $opportunity->forceFill($attributes + Opportunity::nextReference() + [
            'publisher_type' => Opportunity::PUBLISHER_INSIDE,
            'kind' => Opportunity::KIND_DEAL,
            'title' => 'Seeded opportunity',
            'underlying_description' => 'A seeded underlying property',
            'currency' => 'USD',
            'total_cost_amount' => '100000',
            'minimum_participation_amount' => '1000',
            'collection_closes_on' => now()->addMonth()->toDateString(),
            'investment_starts_on' => now()->addMonths(2)->toDateString(),
            'expected_return_percentage' => '10',
            'funds_return_on' => now()->addYears(2)->toDateString(),
            'status' => Opportunity::STATUS_PUBLISHED,
            'published_at' => now(),
        ])->save();

        return $opportunity;
    }

    protected function signOut(): void
    {
        $this->withoutToken();
        $this->app['auth']->forgetGuards();
    }

    protected function currentDisclaimerId(): string
    {
        return DisclaimerVersion::query()->orderByDesc('version_number')->firstOrFail()->id;
    }
}
