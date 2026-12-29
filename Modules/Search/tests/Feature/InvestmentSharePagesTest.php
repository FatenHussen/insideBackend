<?php

namespace Modules\Search\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Investments\Infrastructure\Persistence\Models\Project;
use Modules\Investments\Tests\Feature\InvestmentTestHelpers;
use Tests\TestCase;

/**
 * The share links the investment screens hand out (/projects/…,
 * /developers/…, /companies/…) open a short web page, only while the
 * investments gate is open and the item is public.
 */
class InvestmentSharePagesTest extends TestCase
{
    use InvestmentTestHelpers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpInvestmentWorld();
    }

    public function test_shared_project_developer_and_company_links_open_a_page(): void
    {
        [$developer, $developerOrganization] = $this->developer('Dar Al Iemar');
        $projectId = $this->publishedProject($developer);
        [, $companyOrganization] = $this->company('Inside Capital');
        $this->guest();

        $shareUrl = $this->getJson('/api/v1/public/investments/projects/'.$projectId)->assertOk()->json('data.project.share_url');
        $this->assertStringEndsWith('/projects/'.$projectId, (string) $shareUrl);
        $this->get('/projects/'.$projectId)->assertOk()->assertSee(Project::query()->findOrFail($projectId)->name);
        $this->get('/developers/'.$developerOrganization->id)->assertOk()->assertSee('Dar Al Iemar')->assertSee('1 مشروع منشور');
        $this->get('/companies/'.$companyOrganization->id)->assertOk()->assertSee('Inside Capital')->assertSee('0 فرصة منشورة');

        // A developer is not a company, and a missing project is not served.
        $this->get('/companies/'.$developerOrganization->id)->assertNotFound()->assertSee('هذه الشركة غير متاحة حالياً.');
        $this->get('/projects/'.fake()->uuid())->assertNotFound();

        $this->get('/.well-known/apple-app-site-association')->assertOk();
        config(['inside.apps.ios_app_ids' => 'TEAM.sy.inside.app']);
        $this->assertSame(['/p/*', '/offices/*', '/projects/*', '/developers/*', '/companies/*'],
            $this->get('/.well-known/apple-app-site-association')->json('applinks.details.0.paths'));

        config(['inside.features.investments' => false]);
        $this->get('/projects/'.$projectId)->assertNotFound();
        $this->assertSame(['/p/*', '/offices/*'], $this->get('/.well-known/apple-app-site-association')->json('applinks.details.0.paths'));
    }

    private function guest(): void
    {
        $this->withoutToken();
        $this->app['auth']->forgetGuards();
    }
}
