<?php

namespace Modules\AccessControl\Application;

/**
 * Declarative map from dashboard sections to the permissions that unlock them.
 *
 * The staff dashboard is a single application for every role. Navigation is not
 * derived from a role name: each section lists the permissions that reveal it
 * and the permissions that enable each action inside it. A role created by an
 * administrator with an arbitrary permission subset therefore produces a
 * correct menu with no further code change.
 *
 * A section's view list mirrors every grant its main list endpoint accepts
 * (for example requests.view or requests.view_all), so the section is shown
 * exactly when its list can be read.
 */
final class DashboardCatalog
{
    /**
     * @return array<string, array{label: string, module: string, view: list<string>, actions: array<string, list<string>>, feature?: string}>
     */
    public static function sections(): array
    {
        return [
            'staff' => [
                'label' => 'Staff accounts',
                'module' => 'AccessControl',
                'view' => ['staff.view'],
                'actions' => [
                    'create' => ['staff.create'],
                    'update' => ['staff.update'],
                    'suspend' => ['staff.suspend'],
                    'reactivate' => ['staff.reactivate'],
                    'assign_roles' => ['staff.roles.assign'],
                    'revoke_sessions' => ['staff.sessions.revoke'],
                    'reset_mfa' => ['staff.mfa.reset'],
                ],
            ],
            'roles' => [
                'label' => 'Roles and permissions',
                'module' => 'AccessControl',
                'view' => ['roles.view', 'permissions.view'],
                'actions' => [
                    'create' => ['roles.manage'],
                    'update' => ['roles.manage'],
                    'delete' => ['roles.manage'],
                    'assign_permissions' => ['roles.manage', 'permissions.assign'],
                ],
            ],
            'customers' => [
                'label' => 'Customers',
                'module' => 'Identity',
                'view' => ['customers.view'],
                'actions' => [
                    'suspend' => ['customers.suspend'],
                    'reactivate' => ['customers.reactivate'],
                    'reveal_phone' => ['customers.view', 'sensitive_data.reveal'],
                ],
            ],
            'organizations' => [
                'label' => 'Offices and verification',
                'module' => 'Organizations',
                'view' => ['organizations.view'],
                'actions' => [
                    'create' => ['organizations.create'],
                    'review' => ['organizations.review'],
                    'approve' => ['organizations.approve'],
                    'reject' => ['organizations.reject'],
                    'view_documents' => ['organizations.documents.view'],
                    'suspend' => ['organizations.manage'],
                    'reactivate' => ['organizations.manage'],
                ],
            ],
            'catalog' => [
                'label' => 'Catalog and geography',
                'module' => 'Catalog',
                'view' => ['catalog.view'],
                'actions' => ['manage' => ['catalog.manage']],
            ],
            'packages' => [
                'label' => 'Packages and subscriptions',
                'module' => 'Subscriptions',
                'view' => ['packages.view', 'subscriptions.view'],
                'actions' => [
                    'manage_packages' => ['packages.manage'],
                    'activate_manually' => ['subscriptions.activate_manually'],
                ],
            ],
            'discounts' => [
                'label' => 'Special discounts',
                'module' => 'Subscriptions',
                'view' => ['discounts.view'],
                'actions' => ['create' => ['discounts.create']],
            ],
            'promotions' => [
                'label' => 'Manual promotion',
                'module' => 'Subscriptions',
                'view' => ['promotions.view'],
                'actions' => [
                    'activate' => ['promotions.activate_manually'],
                    'cancel' => ['promotions.activate_manually'],
                ],
            ],
            'brokerage_terms' => [
                'label' => 'Brokerage terms',
                'module' => 'Brokerage',
                'view' => ['brokerage_terms.view'],
                'actions' => [
                    'manage' => ['brokerage_terms.manage'],
                    'publish' => ['brokerage_terms.publish'],
                ],
            ],
            'exchange_rates' => [
                'label' => 'Exchange rates',
                'module' => 'Settings',
                'view' => ['exchange_rates.view'],
                'actions' => ['manage' => ['exchange_rates.manage']],
            ],
            'settings' => [
                'label' => 'Operational settings',
                'module' => 'Settings',
                'view' => ['settings.view'],
                'actions' => ['manage' => ['settings.manage']],
            ],
            'listings' => [
                'label' => 'Listings',
                'module' => 'Listings',
                'view' => ['listings.view'],
                'actions' => [
                    'create' => ['listings.create'],
                    'hide' => ['listings.manage'],
                    'transfer' => ['listings.manage'],
                    'view_originals' => ['listings.originals.view'],
                    'contact_tasks' => ['listings.follow_up'],
                    'settings' => ['listings.settings.manage'],
                ],
            ],
            'reviews' => [
                'label' => 'Listing review queues',
                'module' => 'Moderation',
                'view' => ['listings.review'],
                'actions' => [
                    'approve' => ['listings.approve'],
                    'reject' => ['listings.reject'],
                    'reports' => ['listing_reports.manage'],
                    'rejection_reasons' => ['rejection_reasons.manage'],
                ],
            ],
            'requests' => [
                'label' => 'Property requests',
                'module' => 'PropertyRequests',
                'view' => ['requests.view', 'requests.view_all'],
                'actions' => [
                    'accept' => ['requests.accept'],
                    'reject' => ['requests.reject'],
                    'merge' => ['requests.merge'],
                    'assign' => ['requests.assign'],
                    'send_offers' => ['offers.send'],
                ],
            ],
            'inquiries' => [
                'label' => 'Inquiries and deals',
                'module' => 'Brokerage',
                'view' => ['inquiries.view', 'inquiries.view_all', 'inquiries.assign'],
                'actions' => [
                    'update' => ['inquiries.update'],
                    'assign' => ['inquiries.assign'],
                    'record_deal' => ['deals.create'],
                    'record_commission' => ['commissions.record'],
                    'collect_commission' => ['commissions.collect'],
                    'adjust_commission' => ['commissions.adjust'],
                    'reports' => ['brokerage_reports.view'],
                    'export_reports' => ['brokerage_reports.view', 'brokerage_reports.export'],
                ],
            ],
            'service_requests' => [
                'label' => 'Additional services',
                'module' => 'Services',
                'view' => ['service_requests.view', 'service_requests.view_all'],
                'actions' => [
                    'assign' => ['service_requests.assign'],
                    'update' => ['service_requests.update'],
                    'manage_catalog' => ['service_catalog.manage'],
                ],
            ],
            'campaigns' => [
                'label' => 'Targeted notifications',
                'module' => 'Notifications',
                'view' => ['campaigns.view'],
                'actions' => [
                    'manage' => ['campaigns.manage'],
                    'send' => ['campaigns.send'],
                ],
            ],
            'content' => [
                'label' => 'Banners and content',
                'module' => 'Content',
                'view' => ['content.view'],
                'actions' => ['manage' => ['content.manage']],
            ],
            'analytics' => [
                'label' => 'Metrics and reports',
                'module' => 'Analytics',
                'view' => ['analytics.view'],
                'actions' => ['export' => ['analytics.export']],
            ],
            'social_publications' => [
                'label' => 'Social publication requests',
                'module' => 'Subscriptions',
                'feature' => 'social_publication',
                'view' => ['social_publications.manage'],
                'actions' => ['manage' => ['social_publications.manage']],
            ],
            'payments' => [
                'label' => 'Payments, receipts and account transactions',
                'module' => 'Payments',
                'feature' => 'payments',
                'view' => ['payments.view'],
                'actions' => [
                    'export' => ['payments.export'],
                    'reconcile' => ['payments.reconcile'],
                    'review_transfers' => ['payments.reconcile'],
                    'manage_settings' => ['payments.manage'],
                ],
            ],
            'investments' => [
                'label' => 'Projects and investment opportunities',
                'module' => 'Investments',
                'feature' => 'investments',
                'view' => ['investments.view'],
                'actions' => [
                    'review' => ['investments.review'],
                    'publish_inside' => ['investments.publish_inside'],
                    'export_interests' => ['investment_interests.export'],
                    'manage_disclaimer' => ['investment_disclaimer.manage'],
                    'review_capabilities' => ['organizations.capabilities.review'],
                ],
            ],
            'audit' => [
                'label' => 'Action and access log',
                'module' => 'Audit',
                'view' => ['audit.view'],
                'actions' => ['export' => ['audit.export']],
            ],
        ];
    }
}
