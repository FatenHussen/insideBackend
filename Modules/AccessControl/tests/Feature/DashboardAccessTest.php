<?php

namespace Modules\AccessControl\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Modules\AccessControl\Application\DashboardCatalog;
use Modules\AccessControl\Application\PermissionCatalog;
use Modules\AccessControl\Database\Seeders\AccessControlDatabaseSeeder;
use Modules\AccessControl\Infrastructure\Persistence\Models\Permission;
use Modules\AccessControl\Infrastructure\Persistence\Models\Role;
use Modules\Identity\Infrastructure\Persistence\Models\StaffUser;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

class DashboardAccessTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(AccessControlDatabaseSeeder::class);
    }

    public function test_dashboard_catalog_only_references_active_permissions(): void
    {
        $active = array_keys(PermissionCatalog::active());

        foreach (DashboardCatalog::sections() as $key => $section) {
            $this->assertNotEmpty($section['view'], 'Section '.$key.' must declare view permissions.');

            foreach ($section['view'] as $permission) {
                $this->assertContains($permission, $active, 'Unknown view permission '.$permission.' in section '.$key);
            }

            foreach ($section['actions'] as $action => $required) {
                $this->assertNotEmpty($required, 'Action '.$key.'.'.$action.' must declare permissions.');

                foreach ($required as $permission) {
                    $this->assertContains($permission, $active, 'Unknown action permission '.$permission.' in '.$key.'.'.$action);
                }
            }
        }
    }

    public function test_administrator_sees_every_dashboard_section_with_all_actions_enabled(): void
    {
        // Every delivery phase open, so every catalog section is reachable.
        config(['inside.features.social_publication' => true, 'inside.features.payments' => true, 'inside.features.investments' => true]);
        $this->signIn($this->administrator());

        $response = $this->getJson('/api/v1/admin/dashboard/capabilities')->assertOk();
        $sections = collect($this->rows($response, 'data.sections'));

        $this->assertSame(array_keys(DashboardCatalog::sections()), $sections->pluck('key')->all());

        foreach ($sections as $section) {
            foreach ($section['actions'] as $action => $enabled) {
                $this->assertTrue($enabled, 'Administrator should be allowed '.$section['key'].'.'.$action);
            }
        }
    }

    public function test_reviewer_signs_into_the_same_dashboard_but_only_sees_granted_sections(): void
    {
        $staff = $this->member();
        $staff->assignRole('reviewer');
        $this->signIn($staff);

        $response = $this->getJson('/api/v1/admin/dashboard/capabilities')->assertOk();

        /**
         * INS-ROL-107: the reviewer verifies offices and reviews listings, so
         * both queues appear. Sections outside that authority stay hidden.
         */
        $sections = collect($this->rows($response, 'data.sections'))->keyBy('key');
        $this->assertSame(['organizations', 'listings', 'reviews'], $sections->keys()->all());
        $this->assertTrue($sections['organizations']['actions']['approve']);
        $this->assertTrue($sections['reviews']['actions']['approve']);
        $response->assertJsonPath('data.roles', ['reviewer']);

        // The reviewer is denied the personal-number reveal and staff admin.
        $this->assertFalse($sections->has('customers'));
        $this->assertFalse($sections->has('staff'));
    }

    /** D2/D3 sections appear only once their delivery phase is opened. */
    public function test_closed_phase_sections_stay_hidden_until_the_gate_opens(): void
    {
        $staff = $this->member();
        $staff->assignRole('reviewer');
        $this->signIn($staff);

        $keys = fn (): array => collect($this->rows($this->getJson('/api/v1/admin/dashboard/capabilities')->assertOk(), 'data.sections'))->pluck('key')->all();
        $this->assertNotContains('investments', $keys());

        config(['inside.features.investments' => true]);
        $this->assertContains('investments', $keys());
    }

    public function test_section_actions_are_disabled_when_only_the_read_permission_is_granted(): void
    {
        $this->signIn($this->memberWithPermissions('catalog_reader', ['catalog.view']));

        $this->getJson('/api/v1/admin/dashboard/capabilities')->assertOk()
            ->assertJsonPath('data.sections.0.key', 'catalog')
            ->assertJsonPath('data.sections.0.actions.manage', false)
            ->assertJsonPath('data.permissions', ['catalog.view']);
    }

    /**
     * A section appears for every grant its list endpoint accepts, so a role
     * holding only the "all records" or assignment grant still finds it.
     */
    public function test_sections_appear_for_every_grant_that_opens_their_list(): void
    {
        $this->signIn($this->memberWithPermissions('desk_supervisor', [
            'requests.view_all', 'inquiries.assign', 'service_requests.view_all',
        ]));

        $response = $this->getJson('/api/v1/admin/dashboard/capabilities')->assertOk();
        $sections = collect($this->rows($response, 'data.sections'))->keyBy('key');

        $this->assertSame(['requests', 'inquiries', 'service_requests'], $sections->keys()->all());
        $this->assertTrue($sections['inquiries']['actions']['assign']);
        $this->assertFalse($sections['requests']['actions']['accept']);

        $this->getJson('/api/v1/admin/requests')->assertOk();
        $this->getJson('/api/v1/admin/inquiries')->assertOk();
        $this->getJson('/api/v1/admin/service-requests')->assertOk();
    }

    public function test_role_section_requires_both_grants_for_permission_assignment(): void
    {
        $this->signIn($this->memberWithPermissions('role_reader', ['roles.view', 'roles.manage']));

        $this->getJson('/api/v1/admin/dashboard/capabilities')->assertOk()
            ->assertJsonPath('data.sections.0.actions.create', true)
            ->assertJsonPath('data.sections.0.actions.assign_permissions', false);
    }

    /** INS-ROL-106 §2.3: support handles customers and reads offices and packages. */
    public function test_support_dashboard_follows_the_source_role_matrix(): void
    {
        $staff = $this->member();
        $staff->assignRole('support');
        $this->signIn($staff);

        $response = $this->getJson('/api/v1/admin/dashboard/capabilities')->assertOk();
        $sections = collect($this->rows($response, 'data.sections'))->keyBy('key');

        // FR-ADM-08 additionally puts service requests in support's hands.
        $this->assertSame(['customers', 'organizations', 'packages', 'service_requests'], $sections->keys()->all());
        $this->assertTrue($sections['customers']['actions']['reveal_phone']);
        $this->assertTrue($sections['customers']['actions']['suspend']);
        $this->assertFalse($sections['organizations']['actions']['approve']);
        $this->assertFalse($sections['organizations']['actions']['suspend']);
        $this->assertFalse($sections['packages']['actions']['manage_packages']);
    }

    /** Sales reads offices but not the verification queue, so its size stays hidden. */
    public function test_verification_queue_size_follows_the_review_grant(): void
    {
        $sales = $this->member();
        $sales->assignRole('sales');
        $this->signIn($sales);

        $this->getJson('/api/v1/admin/dashboard/overview')->assertOk()
            ->assertJsonPath('data.metrics.organizations_verified', 0)
            ->assertJsonMissingPath('data.metrics.organization_verifications_pending')
            ->assertJsonMissingPath('data.metrics.customers_active');
    }

    public function test_overview_omits_metrics_the_actor_may_not_read(): void
    {
        $this->signIn($this->memberWithPermissions('staff_reader', ['staff.view']));

        $response = $this->getJson('/api/v1/admin/dashboard/overview')->assertOk();

        $this->assertSame(['staff_active', 'staff_suspended'], array_keys($response->json('data.metrics')));
        $response->assertJsonMissingPath('data.metrics.roles_total')
            ->assertJsonMissingPath('data.metrics.subscriptions_active');
    }

    public function test_administrator_overview_reports_permitted_counters(): void
    {
        $this->signIn($this->administrator());
        StaffUser::factory()->create(['status' => 'suspended']);

        $this->getJson('/api/v1/admin/dashboard/overview')->assertOk()
            ->assertJsonPath('data.metrics.staff_suspended', 1)
            ->assertJsonPath('data.metrics.roles_total', count(PermissionCatalog::builtInRoles()));
    }

    public function test_dashboard_denies_unauthenticated_callers(): void
    {
        $this->getJson('/api/v1/admin/dashboard/capabilities')->assertUnauthorized();
        $this->getJson('/api/v1/admin/dashboard/overview')->assertUnauthorized();
    }

    /**
     * A password-only session is not an administrative session: the staff
     * session middleware rejects it before any permission check runs.
     */
    public function test_staff_without_completed_mfa_cannot_read_the_dashboard(): void
    {
        $this->actingAs($this->administrator(), 'staff');

        $this->getJson('/api/v1/admin/dashboard/capabilities')->assertUnauthorized();
        $this->getJson('/api/v1/admin/dashboard/overview')->assertUnauthorized();
    }

    public function test_administrator_creates_a_role_with_its_initial_permissions_in_one_request(): void
    {
        $this->signIn($this->administrator());
        $ids = Permission::query()->whereIn('name', ['catalog.view', 'catalog.manage'])->pluck('id')->all();

        $response = $this->postJson('/api/v1/admin/roles', [
            'name' => 'catalog_editor', 'permission_ids' => $ids,
        ])->assertCreated();

        $this->assertSame(['catalog.manage', 'catalog.view'],
            collect($this->rows($response, 'data.role.permissions'))->pluck('name')->sort()->values()->all());
        $role = Role::findByName('catalog_editor', 'staff');
        $this->assertTrue($role->hasPermissionTo('catalog.manage', 'staff'));
        $this->assertDatabaseHas('audit_logs', ['event_type' => 'role.created', 'target_id' => $role->id]);
        $this->assertDatabaseHas('audit_logs', ['event_type' => 'role.permissions_changed', 'target_id' => $role->id]);
    }

    public function test_role_creation_refuses_permissions_the_actor_does_not_hold(): void
    {
        $this->signIn($this->memberWithPermissions('role_builder',
            ['roles.view', 'roles.manage', 'permissions.assign', 'catalog.view']));

        $this->postJson('/api/v1/admin/roles', [
            'name' => 'escalated',
            'permission_ids' => Permission::query()->where('name', 'staff.create')->pluck('id')->all(),
        ])->assertForbidden();

        $this->assertNull(Role::query()->where('name', 'escalated')->first());
    }

    public function test_role_creation_with_permissions_requires_the_assignment_grant(): void
    {
        $this->signIn($this->memberWithPermissions('namer', ['roles.view', 'roles.manage', 'catalog.view']));

        $this->postJson('/api/v1/admin/roles', [
            'name' => 'catalog_viewer',
            'permission_ids' => Permission::query()->where('name', 'catalog.view')->pluck('id')->all(),
        ])->assertForbidden();

        $this->postJson('/api/v1/admin/roles', ['name' => 'catalog_viewer'])->assertCreated();
    }

    public function test_renaming_a_role_cannot_smuggle_a_permission_change(): void
    {
        $this->signIn($this->administrator());
        $role = Role::query()->create(['name' => 'plain_role', 'guard_name' => 'staff']);

        $this->patchJson('/api/v1/admin/roles/'.$role->id, [
            'name' => 'renamed_role',
            'permission_ids' => Permission::query()->where('name', 'catalog.manage')->pluck('id')->all(),
        ])->assertUnprocessable()->assertJsonValidationErrors(['permission_ids'], 'error.details');

        $this->assertSame(0, Role::findByName('plain_role', 'staff')->permissions()->count());
    }

    public function test_permission_catalog_is_grouped_by_module_for_the_role_editor(): void
    {
        $this->signIn($this->administrator());

        $response = $this->getJson('/api/v1/admin/permissions')->assertOk();

        $this->assertArrayHasKey('AccessControl', $response->json('data.modules'));
        $this->assertCount(count(PermissionCatalog::active()), $response->json('data.items'));
    }

    public function test_role_list_reports_assignment_counts_and_built_in_protection(): void
    {
        $this->signIn($this->administrator());

        $response = $this->getJson('/api/v1/admin/roles')->assertOk();
        $admin = collect($this->rows($response, 'data.items'))->firstWhere('name', 'admin');

        $this->assertTrue($admin['is_built_in']);
        $this->assertSame(1, $admin['staff_count']);
    }

    /**
     * Reads a list of rows from a JSON response body, failing the test when the
     * payload is not a list, so assertions over it stay statically typed.
     *
     * @param  TestResponse<Response>  $response
     * @return list<mixed>
     */
    private function rows(TestResponse $response, string $path): array
    {
        $rows = $response->json($path);

        if (! is_array($rows) || ! array_is_list($rows)) {
            $this->fail('Expected a list of rows at '.$path.'.');
        }

        return $rows;
    }

    /** @param list<string> $permissions */
    private function memberWithPermissions(string $roleName, array $permissions): StaffUser
    {
        $staff = $this->member();
        $role = Role::query()->create(['name' => $roleName, 'guard_name' => 'staff']);
        $role->syncPermissions($permissions);
        $staff->assignRole($role);

        return $staff;
    }

    private function administrator(): StaffUser
    {
        $staff = $this->member();
        $staff->assignRole('admin');

        return $staff;
    }

    private function member(): StaffUser
    {
        return StaffUser::factory()->create(['mfa_confirmed_at' => now()]);
    }

    private function signIn(StaffUser $staff): void
    {
        $this->actingAsStaff($staff);
    }
}
