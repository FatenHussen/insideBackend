<?php

namespace Modules\AccessControl\Database\Seeders;

use App\Shared\Contracts\AuditRecorder;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Modules\AccessControl\Application\PermissionCatalog;
use Modules\AccessControl\Infrastructure\Persistence\Models\Permission;
use Modules\AccessControl\Infrastructure\Persistence\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Activates the permission catalog and the built-in roles. It runs on every
 * release (`php artisan db:seed --force`), so it must never undo a decision
 * an administrator made from the dashboard:
 *
 * - The administrator role always holds the whole active catalog. The API
 *   refuses to edit that role, so nothing is lost.
 * - A built-in role nobody edited from the dashboard follows the defaults in
 *   {@see defaults()} exactly, so a corrected default reaches existing servers.
 * - A built-in role an administrator edited (a `role.permissions_changed`
 *   audit entry exists) keeps that edit. It gains only the defaults among the
 *   permissions this run introduced, so a new feature still reaches the team.
 *   A changed default for an older permission is applied from the dashboard.
 *
 * Every change to a role that existed before the run is audited as
 * `role.permissions_seeded`.
 */
class AccessControlDatabaseSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $active = array_keys(PermissionCatalog::active());
        $introduced = [];
        foreach ($active as $name) {
            if (! Permission::query()->where('name', $name)->where('guard_name', 'staff')->exists()) {
                $introduced[] = $name;
            }
            Permission::findOrCreate($name, 'staff');
        }

        $roles = [];
        $created = [];
        foreach (PermissionCatalog::builtInRoles() as $name) {
            $role = Role::query()->where('name', $name)->where('guard_name', 'staff')->first();
            if ($role === null) {
                $role = Role::query()->create(['name' => $name, 'guard_name' => 'staff']);
                $created[] = $name;
            }
            $roles[$name] = $role;
        }

        $this->apply($roles['admin'], $active, in_array('admin', $created, true));

        foreach ($this->defaults() as $name => $defaults) {
            $role = $roles[$name];
            $isNew = in_array($name, $created, true);
            $permissions = ! $isNew && $this->editedFromDashboard($role)
                ? [...array_intersect($role->permissions->pluck('name')->all(), $active), ...array_intersect($defaults, $introduced)]
                : $defaults;

            $this->apply($role, $permissions, $isNew);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /**
     * Default grants of every built-in role except the administrator.
     *
     * @return array<string, list<string>>
     */
    private function defaults(): array
    {
        return [
            /**
             * INS-ROL-107: the reviewer works the listing, duplicate, report and
             * office queues (FR-ADM-01). The reviewer may not reveal a personal
             * number, so sensitive_data.reveal is deliberately absent.
             */
            'reviewer' => [
                'organizations.view', 'organizations.review', 'organizations.approve',
                'organizations.reject', 'organizations.documents.view',
                'listings.view', 'listings.originals.view', 'listings.review', 'listings.approve', 'listings.reject',
                'listing_reports.manage',
                // FR-ADM-14 / INS-ROL-107: D3 project, progress and opportunity review.
                'investments.view', 'investments.review', 'organizations.capabilities.review',
            ],
            /**
             * FR-ADM-06 assigns special discount offers to the sales department.
             * Sales reads packages and subscriptions to quote an offer, but cannot
             * create packages or activate a subscription manually: FR-ADM-05 and
             * FR-ADM-07 reserve those for the administrator.
             */
            'sales' => [
                'organizations.view', 'packages.view', 'subscriptions.view', 'discounts.view', 'discounts.create',
            ],
            /**
             * INS-ROL-106 §2.3: support handles customer support, suspension and
             * reactivation (UC-52), may reveal a seeker or owner number with an
             * access record, and reads offices and their packages.
             */
            'support' => [
                'customers.view', 'customers.suspend', 'customers.reactivate', 'sensitive_data.reveal',
                'organizations.view', 'packages.view', 'subscriptions.view',
                // FR-ADM-08: support claims, updates and annotates service requests.
                'service_requests.view', 'service_requests.update',
                // FR-ADM-13: D2 social publication queue.
                'social_publications.manage',
            ],
            /**
             * Follow-up may reveal numbers, but only on records assigned to them
             * (UC-38/39). The customer reveal path also requires customers.view,
             * which follow-up does not hold, so the grant is inert until assigned
             * request and inquiry records exist.
             */
            'follow_up' => [
                'sensitive_data.reveal',
                // FR-ADM-02/03: assigned requests, offers, inquiries and deals only;
                // the *.view_all grants stay with the administrator.
                'requests.view', 'requests.accept', 'requests.reject', 'requests.merge', 'offers.send',
                'inquiries.view', 'inquiries.update', 'deals.create', 'commissions.record', 'commissions.collect',
                'listings.view', 'listings.follow_up',
            ],
        ];
    }

    /**
     * Gives the role exactly these permissions. A change to a role that
     * existed before this run is audited; a fresh installation is not.
     *
     * @param  list<string>  $permissions
     */
    private function apply(Role $role, array $permissions, bool $isNew): void
    {
        $before = $role->permissions->pluck('name')->sort()->values()->all();
        $after = collect($permissions)->unique()->sort()->values()->all();
        if ($before === $after) {
            return;
        }

        $role->syncPermissions($after);
        if (! $isNew) {
            app(AuditRecorder::class)->record('role.permissions_seeded', null, Role::class, (string) $role->id,
                ['source' => 'seeder'], ['permissions' => $before], ['permissions' => $after]);
        }
    }

    /** An administrator changed this role's permissions from the dashboard at least once. */
    private function editedFromDashboard(Role $role): bool
    {
        return DB::table('audit_logs')->where('event_type', 'role.permissions_changed')
            ->where('target_id', $role->id)->exists();
    }
}
