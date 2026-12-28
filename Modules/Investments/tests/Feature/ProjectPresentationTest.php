<?php

namespace Modules\Investments\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Modules\Investments\Infrastructure\Persistence\Models\ProjectUnit;
use Modules\Organizations\Infrastructure\Persistence\Models\OrganizationCapability;
use Tests\TestCase;

/**
 * The project screens of the approved app design: construction stage badge,
 * delivery precision, unit code/rooms/availability, card figures (cover,
 * starting price, unit counts, last progress time, share link), the verified
 * developer badge and WhatsApp contact, name and stage filters, and download
 * file names.
 */
class ProjectPresentationTest extends TestCase
{
    use InvestmentTestHelpers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpInvestmentWorld();
        config(['inside.share_base_url' => 'https://inside.example/']);
    }

    public function test_a_developer_project_shows_the_stage_precision_units_and_card_figures_publicly(): void
    {
        [$developer, $organization] = $this->developer();
        $organization->forceFill(['verification_status' => 'verified', 'whatsapp_number' => '+963955000111'])->save();
        $id = $this->draftProject($developer, [
            'construction_status' => 'under_construction',
            'delivery_precision' => 'quarter',
            'delivery_date' => '2027-12-31',
            'units' => $this->designedUnits(),
        ]);
        $this->post('/api/v1/mobile/investments/developer/projects/'.$id.'/media', [
            'kind' => 'render', 'file' => UploadedFile::fake()->image('render.png', 800, 600),
        ], ['Accept' => 'application/json'])->assertCreated();
        $this->postJson('/api/v1/mobile/investments/developer/projects/'.$id.'/submit')->assertOk();
        $this->decide($id, 'approve');

        $public = $this->getJson('/api/v1/public/investments/projects/'.$id)->assertOk()
            ->assertJsonPath('data.project.construction_status', 'under_construction')
            ->assertJsonPath('data.project.delivery_date', '2027-12-31')
            ->assertJsonPath('data.project.delivery_precision', 'quarter')
            ->assertJsonPath('data.project.units.0.unit_code', 'A-302')
            ->assertJsonPath('data.project.units.0.rooms', 2)
            ->assertJsonPath('data.project.units.0.area_sqm', '95.00')
            ->assertJsonPath('data.project.units.0.availability', 'available')
            ->assertJsonPath('data.project.units.1.availability', 'sold')
            ->assertJsonPath('data.project.units.2.unit_code', null)
            ->assertJsonPath('data.project.units.2.rooms', null)
            ->assertJsonPath('data.project.units.2.availability', 'available')
            ->assertJsonPath('data.project.units_count', 3)
            ->assertJsonPath('data.project.available_units_count', 2)
            ->assertJsonPath('data.project.starting_price.amount', '150000.0000')
            ->assertJsonPath('data.project.starting_price.currency', 'USD')
            ->assertJsonPath('data.project.share_url', 'https://inside.example/projects/'.$id)
            ->assertJsonPath('data.project.publisher.type', 'developer')
            ->assertJsonPath('data.project.publisher.verified', true)
            ->assertJsonPath('data.project.publisher.whatsapp', '+963955000111')
            ->assertJsonPath('data.project.publisher.contact_number', '+963944000222');
        $this->assertSame($public->json('data.project.media.renders.0.url'), $public->json('data.project.cover_image_url'));
        $this->assertNotNull($public->json('data.project.progress_updated_at'));
        $this->assertSame($public->json('data.project.published_at'), $public->json('data.project.progress_updated_at'));
        $this->get((string) $public->json('data.project.cover_image_url'))->assertOk();

        $this->getJson('/api/v1/public/investments/projects')->assertOk()
            ->assertJsonPath('data.items.0.id', $id)
            ->assertJsonPath('data.items.0.cover_image_url', $public->json('data.project.cover_image_url'))
            ->assertJsonPath('data.items.0.starting_price.amount', '150000.0000');

        $this->travel(2)->days();
        $this->actingAsCustomer($developer);
        $this->post('/api/v1/mobile/investments/developer/projects/'.$id.'/progress-updates', [
            'percentage' => 45, 'note' => 'Fifth floor slab poured', 'images' => [UploadedFile::fake()->image('p1.jpg', 800, 600)],
        ], ['Accept' => 'application/json'])->assertCreated();
        $updateId = (string) $this->getJson('/api/v1/mobile/investments/developer/projects/'.$id)->json('data.project.progress_updates.0.id');
        $this->decide($updateId, 'approve');

        $updated = $this->getJson('/api/v1/public/investments/projects/'.$id)->assertOk()->assertJsonPath('data.project.completion_percentage', 45);
        $this->assertSame($updated->json('data.project.timeline.0.approved_at'), $updated->json('data.project.progress_updated_at'));
        $this->assertNotSame($updated->json('data.project.published_at'), $updated->json('data.project.progress_updated_at'));
    }

    public function test_the_verified_badge_follows_an_active_organization_with_an_active_developer_capability(): void
    {
        [$developer, $organization] = $this->developer();
        $id = $this->publishedProject($developer);

        $this->getJson('/api/v1/public/investments/projects/'.$id)->assertOk()
            ->assertJsonPath('data.project.publisher.verified', true)
            ->assertJsonPath('data.project.publisher.whatsapp', null);

        // A suspended developer's project is hidden altogether (see PublisherSuspensionTest).
        $organization->forceFill(['account_status' => 'suspended'])->save();
        $this->getJson('/api/v1/public/investments/projects/'.$id)->assertNotFound();
        $organization->forceFill(['account_status' => 'active'])->save();

        OrganizationCapability::query()->where('organization_id', $organization->id)->update(['status' => OrganizationCapability::STATUS_INACTIVE]);
        $this->getJson('/api/v1/public/investments/projects/'.$id)->assertOk()->assertJsonPath('data.project.publisher.verified', false);
    }

    public function test_new_fields_default_sensibly_and_the_cover_falls_back_to_the_current_state_image(): void
    {
        [$developer] = $this->developer();
        $id = $this->publishedProject($developer);

        $public = $this->getJson('/api/v1/public/investments/projects/'.$id)->assertOk()
            ->assertJsonPath('data.project.construction_status', null)
            ->assertJsonPath('data.project.delivery_precision', 'day')
            ->assertJsonPath('data.project.units.0.unit_code', null)
            ->assertJsonPath('data.project.units.0.rooms', null)
            ->assertJsonPath('data.project.units.0.availability', 'available')
            ->assertJsonPath('data.project.units_count', 3)
            ->assertJsonPath('data.project.available_units_count', 3)
            ->assertJsonPath('data.project.starting_price.amount', '85000.2500')
            ->assertJsonPath('data.project.starting_price.currency', 'USD')
            ->assertJsonCount(0, 'data.project.media.renders');
        $this->assertSame($public->json('data.project.media.current_state.0.url'), $public->json('data.project.cover_image_url'));

        [$sypDeveloper] = $this->developer('Syrian Pound Developer');
        $draft = $this->draftProject($sypDeveloper, ['units' => [
            ['details' => 'Studio', 'area_sqm' => '45', 'price_amount' => '650000000', 'price_currency' => 'SYP'],
            ['details' => 'Shop', 'area_sqm' => '30', 'price_amount' => '400000000', 'price_currency' => 'syp'],
        ]], false);
        $this->getJson('/api/v1/mobile/investments/developer/projects/'.$draft)->assertOk()
            ->assertJsonPath('data.project.starting_price.amount', '400000000.0000')
            ->assertJsonPath('data.project.starting_price.currency', 'SYP')
            ->assertJsonPath('data.project.cover_image_url', null)
            ->assertJsonPath('data.project.progress_updated_at', null);

        $empty = $this->draftProject($sypDeveloper, ['units' => []], false);
        $this->getJson('/api/v1/mobile/investments/developer/projects/'.$empty)->assertOk()
            ->assertJsonPath('data.project.starting_price', null)
            ->assertJsonPath('data.project.units_count', 0)
            ->assertJsonPath('data.project.available_units_count', 0);
    }

    public function test_the_new_project_fields_are_validated_and_can_be_changed_on_a_draft(): void
    {
        [$developer] = $this->developer();
        $this->actingAsCustomer($developer);
        $url = '/api/v1/mobile/investments/developer/projects';

        $this->postJson($url, $this->projectPayload([
            'construction_status' => 'demolished',
            'delivery_precision' => 'week',
            'units' => [
                ['unit_code' => 'A-1', 'details' => 'Two bedrooms', 'rooms' => -1, 'area_sqm' => '90', 'price_amount' => '90000', 'price_currency' => 'USD', 'availability' => 'rented'],
                ['unit_code' => 'a-1', 'details' => 'Three bedrooms', 'rooms' => 'three', 'area_sqm' => '120', 'price_amount' => '120000', 'price_currency' => 'USD'],
                ['unit_code' => str_repeat('X', 41), 'details' => 'Studio', 'area_sqm' => '40', 'price_amount' => '40000', 'price_currency' => 'USD'],
            ],
        ]))->assertUnprocessable()->assertJsonValidationErrors([
            'construction_status', 'delivery_precision', 'units.0.unit_code', 'units.1.unit_code', 'units.2.unit_code',
            'units.0.rooms', 'units.1.rooms', 'units.0.availability',
        ], 'error.details');
        $this->assertDatabaseCount('investment_projects', 0);

        $id = (string) $this->postJson($url, $this->projectPayload(['construction_status' => 'planned', 'delivery_precision' => 'year']))->assertCreated()
            ->assertJsonPath('data.project.construction_status', 'planned')
            ->assertJsonPath('data.project.delivery_precision', 'year')
            ->json('data.project.id');
        $this->patchJson($url.'/'.$id, ['construction_status' => 'finishing', 'delivery_precision' => 'month', 'units' => [
            ['unit_code' => 'C-9', 'details' => 'Penthouse', 'rooms' => 4, 'area_sqm' => '220', 'price_amount' => '300000', 'price_currency' => 'USD', 'availability' => 'reserved'],
        ]])->assertOk()
            ->assertJsonPath('data.project.construction_status', 'finishing')
            ->assertJsonPath('data.project.delivery_precision', 'month')
            ->assertJsonPath('data.project.units.0.availability', 'reserved')
            ->assertJsonPath('data.project.available_units_count', 0);
        $this->patchJson($url.'/'.$id, ['construction_status' => null])->assertOk()->assertJsonPath('data.project.construction_status', null);
        $this->assertSame(ProjectUnit::AVAILABILITY_RESERVED, ProjectUnit::query()->where('project_id', $id)->value('availability'));
    }

    public function test_an_inside_project_carries_the_inside_team_contact_and_is_verified(): void
    {
        config(['inside.contact.phone' => '+963112223344', 'inside.contact.whatsapp' => '+963 955 111 222']);
        $id = $this->insideProject(['name' => 'INSIDE Gardens', 'construction_status' => 'completed', 'delivery_precision' => 'year']);

        $this->getJson('/api/v1/public/investments/projects/'.$id)->assertOk()
            ->assertJsonPath('data.project.construction_status', 'completed')
            ->assertJsonPath('data.project.delivery_precision', 'year')
            ->assertJsonPath('data.project.publisher.type', 'inside')
            ->assertJsonPath('data.project.publisher.verified', true)
            ->assertJsonPath('data.project.publisher.contact_number', '+963112223344')
            ->assertJsonPath('data.project.publisher.whatsapp', '+963 955 111 222');

        config(['inside.contact.phone' => null, 'inside.contact.whatsapp' => '  ']);
        $this->getJson('/api/v1/public/investments/projects/'.$id)->assertOk()
            ->assertJsonPath('data.project.publisher.contact_number', null)
            ->assertJsonPath('data.project.publisher.whatsapp', null);
    }

    public function test_the_public_list_filters_by_name_and_construction_status(): void
    {
        $towers = $this->insideProject(['name' => 'Mazzeh Towers', 'construction_status' => 'under_construction']);
        $residence = $this->insideProject(['name' => 'Kafarsouseh Residence', 'construction_status' => 'completed']);
        $this->withoutToken();
        $this->app['auth']->forgetGuards();

        $this->getJson('/api/v1/public/investments/projects?q=towers')->assertOk()
            ->assertJsonPath('data.pagination.total', 1)->assertJsonPath('data.items.0.id', $towers);
        $this->getJson('/api/v1/public/investments/projects?q='.rawurlencode('%%'))->assertOk()->assertJsonPath('data.pagination.total', 0);
        $this->getJson('/api/v1/public/investments/projects?construction_status=completed')->assertOk()
            ->assertJsonPath('data.pagination.total', 1)->assertJsonPath('data.items.0.id', $residence);
        $this->getJson('/api/v1/public/investments/projects?q=Residence&construction_status=under_construction')->assertOk()->assertJsonPath('data.pagination.total', 0);
        $this->getJson('/api/v1/public/investments/projects')->assertOk()->assertJsonPath('data.pagination.total', 2);

        $this->getJson('/api/v1/public/investments/projects?q=a')->assertUnprocessable()->assertJsonValidationErrors(['q'], 'error.details');
        $this->getJson('/api/v1/public/investments/projects?q='.str_repeat('a', 101))->assertUnprocessable()->assertJsonValidationErrors(['q'], 'error.details');
        $this->getJson('/api/v1/public/investments/projects?construction_status=demolished')->assertUnprocessable()
            ->assertJsonValidationErrors(['construction_status'], 'error.details');
    }

    public function test_project_files_download_under_their_uploaded_names(): void
    {
        [$developer] = $this->developer();
        $id = $this->draftProject($developer);
        $planName = 'مخطط الطابق الأول.pdf';
        $this->post('/api/v1/mobile/investments/developer/projects/'.$id.'/media', [
            'kind' => 'plan', 'file' => UploadedFile::fake()->create($planName, 50, 'application/pdf'),
        ], ['Accept' => 'application/json'])->assertCreated();
        $this->post('/api/v1/mobile/investments/developer/projects/'.$id.'/media', [
            'kind' => 'render', 'file' => UploadedFile::fake()->image('Render Front.png', 800, 600),
        ], ['Accept' => 'application/json'])->assertCreated();
        $own = $this->getJson('/api/v1/mobile/investments/developer/projects/'.$id)->assertOk();

        $plan = $this->get((string) $own->json('data.project.media.plans.0.url'))->assertOk();
        $this->assertDispositionNames((string) $plan->headers->get('Content-Disposition'), $planName);

        $this->postJson('/api/v1/mobile/investments/developer/projects/'.$id.'/submit')->assertOk();
        $this->decide($id, 'approve');
        $this->withoutToken();
        $this->app['auth']->forgetGuards();
        $public = $this->getJson('/api/v1/public/investments/projects/'.$id)->assertOk();

        $this->get((string) $public->json('data.project.media.renders.0.url'))->assertOk()
            ->assertHeader('Content-Type', 'image/jpeg')
            ->assertHeader('Content-Disposition', 'inline; filename="Render Front.jpg"');
        $publicPlan = $this->get((string) $public->json('data.project.media.plans.0.url'))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertDispositionNames((string) $publicPlan->headers->get('Content-Disposition'), $planName);

        $this->signInStaff('admin');
        $staffPlan = $this->get('/api/v1/admin/investments/projects/'.$id.'/media/'.$public->json('data.project.media.plans.0.id'))->assertOk();
        $this->assertDispositionNames((string) $staffPlan->headers->get('Content-Disposition'), $planName);
    }

    /**
     * Two dollar units (one sold) and one pound unit without code or rooms.
     *
     * @return list<array<string, mixed>>
     */
    private function designedUnits(): array
    {
        return [
            ['unit_code' => 'A-302', 'details' => 'غرفتان', 'rooms' => 2, 'area_sqm' => '95', 'price_amount' => '150000', 'price_currency' => 'USD', 'availability' => 'available'],
            ['unit_code' => 'B-101', 'details' => 'ثلاث غرف', 'rooms' => 3, 'area_sqm' => '140', 'price_amount' => '210000', 'price_currency' => 'USD', 'availability' => 'sold'],
            ['details' => 'Studio', 'area_sqm' => '45', 'price_amount' => '650000000', 'price_currency' => 'SYP'],
        ];
    }

    /**
     * An INSIDE project written, illustrated and published by an admin.
     *
     * @param  array<string, mixed>  $overrides
     */
    private function insideProject(array $overrides): string
    {
        $this->signInStaff('admin');
        $id = (string) $this->postJson('/api/v1/admin/investments/projects', $this->projectPayload($overrides))->assertCreated()->json('data.project.id');
        $this->post('/api/v1/admin/investments/projects/'.$id.'/media', ['kind' => 'current_state', 'file' => UploadedFile::fake()->image('site.jpg', 800, 600)], ['Accept' => 'application/json'])->assertCreated();
        $this->postJson('/api/v1/admin/investments/projects/'.$id.'/publish')->assertOk()->assertJsonPath('data.project.status', 'published');

        return $id;
    }

    /** A non-ASCII name travels in `filename*`, with an ASCII-only fallback `filename`. */
    private function assertDispositionNames(string $header, string $expectedName): void
    {
        $this->assertStringStartsWith('inline; filename=', $header);
        $this->assertStringContainsString("filename*=utf-8''".rawurlencode($expectedName), $header);
        $this->assertMatchesRegularExpression('/^[\x20-\x7E]+$/', $header);
    }
}
