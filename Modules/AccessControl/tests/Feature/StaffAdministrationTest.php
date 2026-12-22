<?php

namespace Modules\AccessControl\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Modules\AccessControl\Application\PermissionCatalog;
use Modules\AccessControl\Database\Seeders\AccessControlDatabaseSeeder;
use Modules\AccessControl\Infrastructure\Persistence\Models\Permission;
use Modules\AccessControl\Infrastructure\Persistence\Models\Role;
use Modules\Identity\Application\Services\StaffTokens;
use Modules\Identity\Infrastructure\Persistence\Models\StaffUser;
use Modules\Identity\Infrastructure\Persistence\Models\User;
use Tests\TestCase;

class StaffAdministrationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(AccessControlDatabaseSeeder::class);
    }

    public function test_administrator_creates_staff_without_exposing_credentials_or_granting_roles(): void
    {
        $this->signIn($this->administrator());

        $response = $this->postJson('/api/v1/admin/staff', [
            'username' => 'New.Member', 'full_name' => 'New Team Member',
            'email' => 'TEAM@example.test', 'password' => 'Secure-Staff-Password-42!',
            'password_confirmation' => 'Secure-Staff-Password-42!',
        ]);

        $response->assertCreated()->assertJsonPath('data.staff.username', 'new.member')
            ->assertJsonPath('data.staff.email', 'team@example.test')->assertJsonPath('data.staff.mfa_enabled', false)
            ->assertJsonMissingPath('data.staff.password')->assertJsonMissingPath('data.staff.mfa_secret')
            ->assertJsonMissingPath('data.staff.recovery_codes')->assertJsonPath('data.staff.roles', []);
        $staff = StaffUser::query()->where('username', 'new.member')->firstOrFail();
        $this->assertTrue(Str::isUuid($staff->id));
        $this->assertTrue(Hash::check('Secure-Staff-Password-42!', $staff->password));
        $this->assertDatabaseHas('audit_logs', ['event_type' => 'staff.created', 'target_id' => $staff->id]);
    }

    public function test_staff_creation_rejects_privilege_mass_assignment_and_weak_password(): void
    {
        $this->signIn($this->administrator());

        $this->postJson('/api/v1/admin/staff', [
            'username' => 'unsafe', 'full_name' => 'Unsafe Member', 'password' => 'weak',
            'password_confirmation' => 'weak', 'role_ids' => [Role::findByName('admin', 'staff')->id],
            'status' => 'active',
        ])->assertUnprocessable()->assertJsonValidationErrors(['password', 'role_ids', 'status'], 'error.details');

        $this->assertDatabaseMissing('staff_users', ['username' => 'unsafe']);
    }

    public function test_non_privileged_staff_cannot_view_or_create_staff_or_permissions(): void
    {
        $staff = $this->member();
        $staff->assignRole('reviewer');
        $this->signIn($staff);

        $this->getJson('/api/v1/admin/staff')->assertForbidden();
        $this->postJson('/api/v1/admin/staff', [])->assertForbidden();
        $this->getJson('/api/v1/admin/roles')->assertForbidden();
        $this->getJson('/api/v1/admin/permissions')->assertForbidden();
        $this->assertDatabaseCount('staff_users', 1);
    }

    public function test_pending_mfa_session_cannot_access_staff_administration(): void
    {
        $staff = $this->administrator();
        $this->withStaffChallenge($staff);

        $this->getJson('/api/v1/admin/staff')->assertUnauthorized();
    }

    public function test_customer_token_cannot_authenticate_as_staff(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('mobile', ['*'])->plainTextToken;

        $this->withToken($token)->getJson('/api/v1/admin/staff')->assertUnauthorized();
    }

    public function test_suspended_staff_cannot_reuse_previously_verified_session(): void
    {
        $staff = $this->administrator();
        $this->signIn($staff);
        $staff->forceFill(['status' => 'suspended'])->save();

        $this->getJson('/api/v1/admin/staff')->assertUnauthorized();
    }

    public function test_administrator_assigns_roles_and_revokes_existing_sessions_with_audit(): void
    {
        $this->signIn($this->administrator());
        $target = $this->member();
        $role = Role::findByName('reviewer', 'staff');
        $this->storeSession($target);

        $this->putJson("/api/v1/admin/staff/{$target->id}/roles", [
            'role_ids' => [$role->id], 'reason' => 'Assigned to review team',
        ])->assertOk()->assertJsonPath('data.staff.roles.0.name', 'reviewer');

        $this->assertTrue($target->fresh()->hasRole('reviewer', 'staff'));
        $this->assertSame(2, $target->fresh()->auth_version);
        $this->assertDatabaseMissing('personal_access_tokens', ['tokenable_id' => $target->id]);
        $this->assertDatabaseHas('audit_logs', ['event_type' => 'staff.roles_assigned', 'target_id' => $target->id]);
    }

    public function test_staff_cannot_change_their_own_roles(): void
    {
        $actor = $this->administrator();
        $this->signIn($actor);

        $this->putJson("/api/v1/admin/staff/{$actor->id}/roles", [
            'role_ids' => [], 'reason' => 'Attempt self mutation',
        ])->assertForbidden();

        $this->assertTrue($actor->fresh()->hasRole('admin', 'staff'));
    }

    public function test_delegated_staff_cannot_assign_permissions_they_do_not_hold(): void
    {
        $actor = $this->member();
        $actor->givePermissionTo('staff.roles.assign');
        $target = $this->member();
        $this->signIn($actor);

        $this->putJson("/api/v1/admin/staff/{$target->id}/roles", [
            'role_ids' => [Role::findByName('admin', 'staff')->id], 'reason' => 'Attempt vertical escalation',
        ])->assertForbidden();

        $this->assertFalse($target->fresh()->hasRole('admin', 'staff'));
    }

    public function test_delegated_staff_cannot_modify_a_more_privileged_record(): void
    {
        $actor = $this->member();
        $actor->givePermissionTo('staff.update');
        $target = $this->administrator();
        $before = $target->full_name;
        $this->signIn($actor);

        $this->patchJson("/api/v1/admin/staff/{$target->id}", ['full_name' => 'Unauthorized change'])
            ->assertForbidden();

        $this->assertSame($before, $target->fresh()->full_name);
    }

    public function test_last_active_administrator_cannot_be_suspended_or_demoted_by_delegated_manager(): void
    {
        $target = $this->administrator();
        $actor = $this->member();
        $actor->givePermissionTo(array_keys(PermissionCatalog::active()));
        $this->signIn($actor);

        $this->postJson("/api/v1/admin/staff/{$target->id}/suspend", ['reason' => 'Attempt last admin suspension'])
            ->assertUnprocessable()->assertJsonValidationErrors('staff', 'error.details');
        $this->putJson("/api/v1/admin/staff/{$target->id}/roles", ['role_ids' => [], 'reason' => 'Attempt last admin demotion'])
            ->assertUnprocessable()->assertJsonValidationErrors('staff', 'error.details');

        $this->assertSame('active', $target->fresh()->status);
        $this->assertTrue($target->fresh()->hasRole('admin', 'staff'));
    }

    public function test_status_changes_revoke_sessions_and_preserve_another_administrator(): void
    {
        $this->signIn($this->administrator());
        $target = $this->administrator();
        $this->storeSession($target);

        $this->postJson("/api/v1/admin/staff/{$target->id}/suspend", ['reason' => 'Investigating access'])
            ->assertOk()->assertJsonPath('data.staff.status', 'suspended');
        $this->assertDatabaseMissing('personal_access_tokens', ['tokenable_id' => $target->id]);
        $this->assertDatabaseHas('audit_logs', ['event_type' => 'staff.suspended', 'target_id' => $target->id]);

        $this->postJson("/api/v1/admin/staff/{$target->id}/reactivate", ['reason' => 'Investigation complete'])
            ->assertOk()->assertJsonPath('data.staff.status', 'active');
        $this->assertSame(3, $target->fresh()->auth_version);
        $this->assertDatabaseHas('audit_logs', ['event_type' => 'staff.reactivated', 'target_id' => $target->id]);
    }

    public function test_authorized_mfa_reset_clears_secrets_recovery_and_replay_state_and_revokes_sessions(): void
    {
        $this->signIn($this->administrator());
        $target = $this->member();
        $target->forceFill([
            'mfa_secret' => 'BASE32SECRET', 'recovery_codes' => ['irreversible-code-hash'],
            'last_totp_step' => 100, 'mfa_failed_attempts' => 2,
        ])->save();
        $this->storeSession($target);

        $this->postJson("/api/v1/admin/staff/{$target->id}/mfa/reset", ['reason' => 'Identity verified through support'])
            ->assertOk()->assertJsonPath('data.staff.mfa_enabled', false)->assertJsonMissingPath('data.staff.mfa_secret');

        $fresh = $target->fresh();
        $this->assertNull($fresh->mfa_secret);
        $this->assertNull($fresh->mfa_confirmed_at);
        $this->assertNull($fresh->recovery_codes);
        $this->assertNull($fresh->last_totp_step);
        $this->assertSame(0, $fresh->mfa_failed_attempts);
        $this->assertSame(2, $fresh->auth_version);
        $this->assertDatabaseMissing('personal_access_tokens', ['tokenable_id' => $target->id]);
        $this->assertDatabaseHas('audit_logs', ['event_type' => 'staff.mfa_reset', 'target_id' => $target->id]);
    }

    public function test_administrator_changes_role_permissions_and_invalidates_affected_sessions(): void
    {
        $this->signIn($this->administrator());
        $target = $this->member();
        $target->assignRole('reviewer');
        $role = Role::findByName('reviewer', 'staff');
        $permission = Permission::findByName('audit.view', 'staff');
        $this->storeSession($target);

        $this->putJson("/api/v1/admin/roles/{$role->id}/permissions", [
            'permission_ids' => [$permission->id], 'reason' => 'Approved audit review delegation',
        ])->assertOk()->assertJsonPath('data.role.permissions.0.name', 'audit.view');

        $this->assertTrue($target->fresh()->hasPermissionTo('audit.view', 'staff'));
        $this->assertSame(2, $target->fresh()->auth_version);
        $this->assertDatabaseMissing('personal_access_tokens', ['tokenable_id' => $target->id]);
        $this->assertDatabaseHas('audit_logs', ['event_type' => 'role.permissions_changed', 'target_id' => $role->id]);
    }

    public function test_staff_cannot_edit_held_role_to_escalate_their_own_permissions(): void
    {
        $actor = $this->member();
        $role = Role::query()->create(['name' => 'delegated_manager', 'guard_name' => 'staff']);
        $role->givePermissionTo(['roles.manage', 'permissions.assign', 'permissions.view']);
        $actor->assignRole($role);
        $this->signIn($actor);

        $this->putJson("/api/v1/admin/roles/{$role->id}/permissions", [
            'permission_ids' => [Permission::findByName('staff.create', 'staff')->id], 'reason' => 'Attempt self escalation',
        ])->assertForbidden();

        $this->assertFalse($actor->fresh()->hasPermissionTo('staff.create', 'staff'));
    }

    public function test_role_manager_cannot_grant_a_permission_outside_their_authority(): void
    {
        $actor = $this->member();
        $actor->givePermissionTo(['roles.manage', 'permissions.assign']);
        $role = Role::query()->create(['name' => 'another_team', 'guard_name' => 'staff']);
        $this->signIn($actor);

        $this->putJson("/api/v1/admin/roles/{$role->id}/permissions", [
            'permission_ids' => [Permission::findByName('staff.create', 'staff')->id], 'reason' => 'Attempt privilege transfer',
        ])->assertForbidden();

        $this->assertDatabaseMissing('role_has_permissions', ['role_id' => $role->id]);
    }

    public function test_custom_role_can_be_created_renamed_and_deleted_without_assignments(): void
    {
        $this->signIn($this->administrator());

        $response = $this->postJson('/api/v1/admin/roles', ['name' => 'limited_auditor'])->assertCreated();
        $id = $response->json('data.role.id');
        $this->patchJson("/api/v1/admin/roles/{$id}", ['name' => 'limited_reviewer'])
            ->assertOk()->assertJsonPath('data.role.name', 'limited_reviewer');
        $this->deleteJson("/api/v1/admin/roles/{$id}", ['reason' => 'Unused role retired'])->assertOk();

        $this->assertDatabaseMissing('roles', ['id' => $id]);
        $this->assertDatabaseHas('audit_logs', ['event_type' => 'role.deleted', 'target_id' => $id]);
    }

    public function test_existing_role_assignments_prevent_deleting_the_role(): void
    {
        $this->signIn($this->administrator());
        $role = Role::query()->create(['name' => 'retained_role', 'guard_name' => 'staff']);
        $this->member()->assignRole($role);

        $this->deleteJson("/api/v1/admin/roles/{$role->id}", ['reason' => 'Attempt assigned role delete'])
            ->assertUnprocessable()->assertJsonValidationErrors('role', 'error.details');

        $this->assertDatabaseHas('roles', ['id' => $role->id]);
    }

    public function test_search_is_bound_and_unknown_uuid_records_return_404(): void
    {
        $this->signIn($this->administrator());

        $this->getJson('/api/v1/admin/staff?search='.urlencode("' OR 1=1 --"))->assertOk()->assertJsonPath('data.items', []);
        $this->getJson('/api/v1/admin/staff/'.Str::uuid())->assertNotFound();
        $this->getJson('/api/v1/admin/staff/not-a-uuid')->assertNotFound();
        $this->getJson('/api/v1/admin/staff?per_page=101')->assertUnprocessable();
    }

    public function test_idempotent_seed_has_uuid_pivots_and_activates_only_implemented_permissions(): void
    {
        $beforeRoles = Role::query()->count();
        $beforePermissions = Permission::query()->count();

        $this->seed(AccessControlDatabaseSeeder::class);

        $this->assertSame($beforeRoles, Role::query()->count());
        $this->assertSame($beforePermissions, Permission::query()->count());
        $this->assertSame(count(PermissionCatalog::active()), $beforePermissions);
        $actor = $this->administrator();
        $pivot = DB::table('model_has_roles')->where('model_id', $actor->id)->first();
        $this->assertNotNull($pivot);
        $this->assertTrue(Str::isUuid($pivot->role_id));
        $this->signIn($actor);
        /**
         * The catalog is the single source of the activated set, and a
         * permission granted to a built-in role must exist in it. Otherwise a
         * seeded role would reference a grant the editor cannot show.
         */
        $response = $this->getJson('/api/v1/admin/permissions')->assertOk();
        $listed = $response->json('data.items');
        $this->assertIsArray($listed);

        $names = array_column($listed, 'name');
        sort($names);
        $catalog = array_keys(PermissionCatalog::active());
        sort($catalog);
        $this->assertSame($catalog, $names);

        $this->assertContains('sensitive_data.reveal', $names);
        foreach (Role::query()->where('guard_name', 'staff')->get() as $role) {
            foreach ($role->permissions->pluck('name') as $granted) {
                $this->assertContains($granted, $names, "Role {$role->name} is granted an inactive permission: {$granted}");
            }
        }
    }

    /**
     * Releases re-run the seed. An administrator's edit of a built-in role
     * survives it, a permission the release introduces still reaches the role,
     * and a role nobody edited returns to its defaults.
     */
    public function test_reseeding_keeps_dashboard_role_edits_and_still_delivers_new_defaults(): void
    {
        $this->signIn($this->administrator());
        $support = Role::findByName('support', 'staff');
        $kept = Permission::query()->where('guard_name', 'staff')->whereIn('name', $support->permissions->pluck('name'))
            ->where('name', '!=', 'sensitive_data.reveal')->pluck('id')->all();
        $this->putJson("/api/v1/admin/roles/{$support->id}/permissions", [
            'permission_ids' => $kept, 'reason' => 'Support stops revealing numbers',
        ])->assertOk();
        Permission::findByName('social_publications.manage', 'staff')->delete();
        Role::findByName('sales', 'staff')->revokePermissionTo('discounts.create');

        $this->seed(AccessControlDatabaseSeeder::class);

        $supportGrants = Role::findByName('support', 'staff')->permissions->pluck('name')->all();
        $this->assertNotContains('sensitive_data.reveal', $supportGrants);
        $this->assertContains('social_publications.manage', $supportGrants);
        $this->assertContains('customers.view', $supportGrants);
        $this->assertContains('discounts.create', Role::findByName('sales', 'staff')->permissions->pluck('name')->all());
        $this->assertContains('social_publications.manage', Role::findByName('admin', 'staff')->permissions->pluck('name')->all());
        $this->assertDatabaseHas('audit_logs', ['event_type' => 'role.permissions_seeded', 'target_id' => $support->id]);
    }

    public function test_bootstrap_command_rejects_noninteractive_execution_without_creating_credentials(): void
    {
        $this->artisan('inside:staff:create-admin', ['--no-interaction' => true])->assertExitCode(1);

        $this->assertDatabaseCount('staff_users', 0);
    }

    private function member(): StaffUser
    {
        return StaffUser::factory()->create(['mfa_confirmed_at' => now()]);
    }

    private function administrator(): StaffUser
    {
        $staff = $this->member();
        $staff->assignRole('admin');

        return $staff;
    }

    private function signIn(StaffUser $staff): void
    {
        $this->actingAsStaff($staff);
    }

    /** An existing sign-in of the account: an access token and a pending MFA challenge. */
    private function storeSession(StaffUser $staff): void
    {
        $tokens = app(StaffTokens::class);
        $tokens->issueAccess($staff);
        $tokens->issueChallenge($staff);
    }
}
