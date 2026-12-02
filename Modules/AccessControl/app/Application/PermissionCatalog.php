<?php

namespace Modules\AccessControl\Application;

final class PermissionCatalog
{
    /** @return array<string, string> Permission => owning module. */
    public static function active(): array
    {
        return [
            'staff.view' => 'AccessControl',
            'staff.create' => 'AccessControl',
            'staff.update' => 'AccessControl',
            'staff.suspend' => 'AccessControl',
            'staff.reactivate' => 'AccessControl',
            'staff.roles.assign' => 'AccessControl',
            'staff.sessions.revoke' => 'AccessControl',
            'staff.mfa.reset' => 'AccessControl',
            'roles.view' => 'AccessControl',
            'roles.manage' => 'AccessControl',
            'permissions.view' => 'AccessControl',
            'permissions.assign' => 'AccessControl',
            'audit.view' => 'Audit',
            'customers.view' => 'Identity',
            'customers.suspend' => 'Identity',
            'customers.reactivate' => 'Identity',
            'sensitive_data.reveal' => 'Identity',
            'audit.export' => 'Audit',
            'promotions.view' => 'Subscriptions',
            'promotions.activate_manually' => 'Subscriptions',
            'settings.view' => 'Settings',
            'settings.manage' => 'Settings',
            'catalog.view' => 'Catalog',
            'catalog.manage' => 'Catalog',
            'organizations.view' => 'Organizations',
            'organizations.manage' => 'Organizations',
            'organizations.review' => 'Organizations',
            'organizations.approve' => 'Organizations',
            'organizations.reject' => 'Organizations',
            'organizations.documents.view' => 'Organizations',
            'exchange_rates.view' => 'Settings',
            'exchange_rates.manage' => 'Settings',
            'brokerage_terms.view' => 'Brokerage',
            'brokerage_terms.manage' => 'Brokerage',
            'brokerage_terms.publish' => 'Brokerage',
            'packages.view' => 'Subscriptions',
            'packages.manage' => 'Subscriptions',
            'subscriptions.view' => 'Subscriptions',
            'subscriptions.activate_manually' => 'Subscriptions',
            'discounts.view' => 'Subscriptions',
            'discounts.create' => 'Subscriptions',
        ];
    }

    /** @return list<string> */
    public static function builtInRoles(): array
    {
        return ['admin', 'reviewer', 'follow_up', 'support', 'sales'];
    }

    /** @return list<string> */
    public static function criticalAdministrationPermissions(): array
    {
        return ['staff.create', 'staff.roles.assign', 'staff.reactivate', 'roles.manage', 'permissions.assign'];
    }
}
