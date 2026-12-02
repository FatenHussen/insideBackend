<?php

namespace Modules\AccessControl\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\AccessControl\Application\PermissionCatalog;
use Modules\AccessControl\Infrastructure\Persistence\Models\Permission;
use Modules\AccessControl\Infrastructure\Persistence\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class AccessControlDatabaseSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (array_keys(PermissionCatalog::active()) as $name) {
            Permission::findOrCreate($name, 'staff');
        }

        foreach (PermissionCatalog::builtInRoles() as $name) {
            Role::findOrCreate($name, 'staff');
        }

        Role::findByName('admin', 'staff')->syncPermissions(array_keys(PermissionCatalog::active()));
        Role::findByName('reviewer', 'staff')->syncPermissions([
            'organizations.view', 'organizations.review', 'organizations.approve',
            'organizations.reject', 'organizations.documents.view',
        ]);
        /**
         * FR-ADM-06 assigns special discount offers to the sales department.
         * Sales reads packages and subscriptions to quote an offer, but cannot
         * create packages or activate a subscription manually: FR-ADM-05 and
         * FR-ADM-07 reserve those for the administrator.
         */
        Role::findByName('sales', 'staff')->syncPermissions([
            'organizations.view', 'packages.view', 'subscriptions.view', 'discounts.view', 'discounts.create',
        ]);
        /**
         * INS-ROL-106 §2.3: support handles customer support, suspension and
         * reactivation (UC-52), may reveal a seeker or owner number with an
         * access record, and reads offices and their packages.
         */
        Role::findByName('support', 'staff')->syncPermissions([
            'customers.view', 'customers.suspend', 'customers.reactivate', 'sensitive_data.reveal',
            'organizations.view', 'packages.view', 'subscriptions.view',
        ]);
        /**
         * Follow-up may reveal numbers, but only on records assigned to them
         * (UC-38/39). The customer reveal path also requires customers.view,
         * which follow-up does not hold, so the grant is inert until assigned
         * request and inquiry records exist.
         */
        Role::findByName('follow_up', 'staff')->syncPermissions(['sensitive_data.reveal']);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
