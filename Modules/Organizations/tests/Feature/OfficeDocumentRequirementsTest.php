<?php

namespace Modules\Organizations\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Modules\AccessControl\Database\Seeders\AccessControlDatabaseSeeder;
use Modules\Identity\Infrastructure\Persistence\Models\StaffUser;
use Modules\Identity\Infrastructure\Persistence\Models\User;
use Tests\TestCase;

/**
 * The office documents list the app shows (Figma 1:1497, 1:19840) is managed from the
 * dashboard without opening the investments gate.
 */
class OfficeDocumentRequirementsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(AccessControlDatabaseSeeder::class);
    }

    public function test_staff_manage_the_office_documents_in_screen_order(): void
    {
        $this->signIn('reviewer');
        $listed = $this->getJson('/api/v1/admin/organizations/office-document-requirements')->assertOk()->json('data.items');
        $active = array_values(array_filter($listed, fn (array $item): bool => $item['is_active']));
        $this->assertSame(['owner_identity', 'activity_proof'], array_column($active, 'code'));
        $this->assertSame(['real_estate_office'], array_values(array_unique(array_column($listed, 'organization_type'))));
        $this->postJson('/api/v1/admin/organizations/office-document-requirements', ['code' => 'municipal_license', 'name_ar' => 'رخصة البلدية', 'name_en' => 'Municipal licence'])
            ->assertForbidden();

        $this->signIn('admin');
        $id = $this->postJson('/api/v1/admin/organizations/office-document-requirements', ['code' => 'municipal_license', 'name_ar' => 'رخصة البلدية', 'name_en' => 'Municipal licence', 'is_required' => false])
            ->assertCreated()
            ->assertJsonPath('data.requirement.organization_type', 'real_estate_office')
            ->assertJsonPath('data.requirement.display_order', 40)
            ->json('data.requirement.id');
        $this->postJson('/api/v1/admin/organizations/office-document-requirements', ['code' => 'municipal_license', 'name_ar' => 'مكرر', 'name_en' => 'Duplicate'])
            ->assertConflict()->assertJsonPath('error.code', 'DOCUMENT_REQUIREMENT_EXISTS');
        $this->patchJson('/api/v1/admin/organizations/office-document-requirements/'.$id, ['code' => 'other'])->assertUnprocessable();
        $this->assertDatabaseHas('audit_logs', ['event_type' => 'organization.document_requirement_created', 'target_id' => $id]);

        [$owner, $officeId] = $this->office();
        $this->getJson('/api/v1/mobile/organizations/'.$officeId.'/documents')->assertOk()
            ->assertJsonPath('data.requirements.2.code', 'municipal_license')
            ->assertJsonPath('data.requirements.2.is_required', false);

        $this->signIn('admin');
        $this->patchJson('/api/v1/admin/organizations/office-document-requirements/'.$id, ['is_active' => false, 'display_order' => 5])->assertOk()
            ->assertJsonPath('data.requirement.is_active', false);
        $this->assertDatabaseHas('audit_logs', ['event_type' => 'organization.document_requirement_updated', 'target_id' => $id]);

        $this->actingAsCustomer($owner);
        $this->assertSame(
            ['owner_identity', 'activity_proof'],
            array_column($this->getJson('/api/v1/mobile/organizations/'.$officeId.'/documents')->assertOk()->json('data.requirements'), 'code'),
        );
    }

    public function test_the_office_routes_do_not_reach_other_lists_and_need_a_role(): void
    {
        $developerRequirement = (string) DB::table('organization_document_requirements')->where('organization_type', 'property_developer')->value('id');
        $this->assertNotSame('', $developerRequirement);

        $this->signIn('admin');
        $this->patchJson('/api/v1/admin/organizations/office-document-requirements/'.$developerRequirement, ['is_required' => false])->assertNotFound();
        $this->postJson('/api/v1/admin/organizations/office-document-requirements', ['organization_type' => 'property_developer', 'code' => 'tax_card', 'name_ar' => 'البطاقة الضريبية', 'name_en' => 'Tax card'])
            ->assertUnprocessable()->assertJsonValidationErrors(['organization_type'], 'error.details');

        $this->signIn('sales');
        $this->getJson('/api/v1/admin/organizations/office-document-requirements')->assertForbidden();
    }

    /** @return array{0: User, 1: string} */
    private function office(): array
    {
        $owner = User::factory()->create();
        $this->actingAsCustomer($owner);
        $id = (string) $this->postJson('/api/v1/mobile/organizations', [
            'commercial_name' => 'مكتب الاختبار', 'address' => 'دمشق', 'contact_numbers' => ['+963944123456'],
            'region_id' => DB::table('catalog_regions')->where('kind', 'region')->where('is_active', true)->value('id'),
        ])->assertCreated()->json('data.organization.id');

        return [$owner, $id];
    }

    private function actingAsCustomer(User $user): void
    {
        $this->withoutToken();
        $this->app['auth']->forgetGuards();
        Sanctum::actingAs($user, ['customer']);
    }

    private function signIn(string $role): void
    {
        $staff = StaffUser::factory()->create(['mfa_confirmed_at' => now()]);
        $staff->assignRole($role);
        $this->withoutToken();
        $this->app['auth']->forgetGuards();
        $this->actingAsStaff($staff);
    }
}
