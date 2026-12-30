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
            'organizations.create' => 'Organizations',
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
            'listings.view' => 'Listings',
            'listings.manage' => 'Listings',
            'listings.create' => 'Listings',
            'listings.originals.view' => 'Listings',
            'listings.follow_up' => 'Listings',
            'listings.settings.manage' => 'Listings',
            'listings.review' => 'Moderation',
            'listings.approve' => 'Moderation',
            'listings.reject' => 'Moderation',
            'listing_reports.manage' => 'Moderation',
            'rejection_reasons.manage' => 'Moderation',
            'requests.view' => 'PropertyRequests',
            'requests.view_all' => 'PropertyRequests',
            'requests.accept' => 'PropertyRequests',
            'requests.reject' => 'PropertyRequests',
            'requests.assign' => 'PropertyRequests',
            'requests.merge' => 'PropertyRequests',
            'offers.send' => 'PropertyRequests',
            'inquiries.view' => 'Brokerage',
            'inquiries.view_all' => 'Brokerage',
            'inquiries.assign' => 'Brokerage',
            'inquiries.update' => 'Brokerage',
            'deals.create' => 'Brokerage',
            'commissions.record' => 'Brokerage',
            'commissions.collect' => 'Brokerage',
            'commissions.adjust' => 'Brokerage',
            'brokerage_reports.view' => 'Brokerage',
            'brokerage_reports.export' => 'Brokerage',
            'service_requests.view' => 'Services',
            'service_requests.view_all' => 'Services',
            'service_requests.assign' => 'Services',
            'service_requests.update' => 'Services',
            'service_catalog.manage' => 'Services',
            'campaigns.view' => 'Notifications',
            'campaigns.manage' => 'Notifications',
            'campaigns.send' => 'Notifications',
            'content.view' => 'Content',
            'content.manage' => 'Content',
            'analytics.view' => 'Analytics',
            'analytics.export' => 'Analytics',
            'social_publications.manage' => 'Subscriptions',
            'payments.view' => 'Payments',
            'payments.export' => 'Payments',
            'payments.reconcile' => 'Payments',
            'payments.manage' => 'Payments',
            'investments.view' => 'Investments',
            'investments.review' => 'Investments',
            'investments.publish_inside' => 'Investments',
            'investment_interests.export' => 'Investments',
            'investment_disclaimer.manage' => 'Investments',
            'organizations.capabilities.review' => 'Organizations',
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
