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
        /**
         * INS-ROL-107: the reviewer works the listing, duplicate, report and
         * office queues (FR-ADM-01). The reviewer may not reveal a personal
         * number, so sensitive_data.reveal is deliberately absent.
         */
        Role::findByName('reviewer', 'staff')->syncPermissions([
            'organizations.view', 'organizations.review', 'organizations.approve',
            'organizations.reject', 'organizations.documents.view',
            'listings.view', 'listings.originals.view', 'listings.review', 'listings.approve', 'listings.reject',
            'listing_reports.manage',
            // FR-ADM-14 / INS-ROL-107: D3 project, progress and opportunity review.
            'investments.view', 'investments.review', 'organizations.capabilities.review',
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
            // FR-ADM-08: support claims, updates and annotates service requests.
            'service_requests.view', 'service_requests.update',
            // FR-ADM-13: D2 social publication queue.
            'social_publications.manage',
        ]);
        /**
         * Follow-up may reveal numbers, but only on records assigned to them
         * (UC-38/39). The customer reveal path also requires customers.view,
         * which follow-up does not hold, so the grant is inert until assigned
         * request and inquiry records exist.
         */
        Role::findByName('follow_up', 'staff')->syncPermissions([
            'sensitive_data.reveal',
            // FR-ADM-02/03: assigned requests, offers, inquiries and deals only;
            // the *.view_all grants stay with the administrator.
            'requests.view', 'requests.accept', 'requests.reject', 'requests.merge', 'offers.send',
            'inquiries.view', 'inquiries.update', 'deals.create', 'commissions.record', 'commissions.collect',
            'listings.view', 'listings.follow_up',
        ]);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
