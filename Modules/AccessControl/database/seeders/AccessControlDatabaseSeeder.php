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
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
