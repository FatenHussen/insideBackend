<?php

namespace Modules\Investments\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Modules\Identity\Infrastructure\Persistence\Models\User;
use Modules\Organizations\Infrastructure\Persistence\Models\OrganizationCapability;
use Tests\TestCase;

/** Investment content stays unreachable until `inside.features.investments` opens. Capability onboarding stays open. */
class InvestmentFeatureGateTest extends TestCase
{
    use InvestmentTestHelpers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpInvestmentWorld();
        config(['inside.features.investments' => false]);
    }

    public function test_every_investment_route_answers_not_found_while_the_gate_is_closed(): void
    {
        $id = (string) Str::uuid();

        $this->getJson('/api/v1/public/investments/projects')->assertNotFound();
        $this->getJson('/api/v1/public/investments/opportunities/'.$id)->assertNotFound();
        $this->getJson('/api/v1/public/investments/disclaimer')->assertNotFound();

        [$owner, $organization] = $this->organizationWith([OrganizationCapability::TYPE_DEVELOPER]);
        $this->actingAsCustomer($owner);
        $this->postJson('/api/v1/mobile/investments/developer/projects', $this->projectPayload())->assertNotFound();
        $this->postJson('/api/v1/mobile/investments/opportunities/'.$id.'/interest', ['disclaimer_acknowledged' => true, 'disclaimer_version_id' => $id])->assertNotFound();
        $this->getJson('/api/v1/mobile/organizations/'.$organization->id.'/capabilities')->assertOk();

        $this->signInStaff('admin');
        $this->getJson('/api/v1/admin/investments/reviews')->assertNotFound();
        $this->getJson('/api/v1/admin/investments/interests')->assertNotFound();
        $this->postJson('/api/v1/admin/investments/disclaimers', ['body_ar' => 'نص التنبيه الكامل', 'body_en' => 'Full disclaimer text'])->assertNotFound();
        $this->getJson('/api/v1/admin/organizations/capability-requests')->assertOk();
        $this->getJson('/api/v1/admin/organizations/document-requirements')->assertOk();

        $this->assertDatabaseCount('investment_projects', 0);
        $this->assertSame(1, User::query()->count());
    }
}
