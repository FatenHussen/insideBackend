<?php

namespace Modules\AccessControl\Application\Services;

use Modules\AccessControl\Infrastructure\Persistence\Models\Role;
use Modules\Identity\Infrastructure\Persistence\Models\StaffUser;
use Modules\Identity\Infrastructure\Persistence\Models\User;
use Modules\Organizations\Infrastructure\Persistence\Models\Organization;
use Modules\Organizations\Infrastructure\Persistence\Models\VerificationRequest;
use Modules\Subscriptions\Infrastructure\Persistence\Models\Subscription;
use Modules\Subscriptions\Infrastructure\Persistence\Models\SubscriptionPromotion;

/**
 * Permission-gated overview counters for the staff dashboard.
 *
 * Each metric is keyed by the permission that governs reading the underlying
 * records. An actor without that grant receives no key at all: an absent
 * counter cannot be mistaken for a genuine zero, and no count leaks the size
 * of a collection the actor may not read.
 */
final class DashboardSummary
{
    /** @return array<string, int> */
    public function for(StaffUser $staff): array
    {
        $metrics = [];

        if ($staff->hasPermissionTo('staff.view', 'staff')) {
            $metrics['staff_active'] = StaffUser::query()->where('status', 'active')->count();
            $metrics['staff_suspended'] = StaffUser::query()->where('status', 'suspended')->count();
        }

        if ($staff->hasPermissionTo('roles.view', 'staff')) {
            $metrics['roles_total'] = Role::query()->where('guard_name', 'staff')->count();
        }

        if ($staff->hasPermissionTo('customers.view', 'staff')) {
            $metrics['customers_active'] = User::query()->where('status', 'active')->count();
            $metrics['customers_suspended'] = User::query()->where('status', 'suspended')->count();
        }

        if ($staff->hasPermissionTo('organizations.view', 'staff')) {
            $metrics['organizations_verified'] = Organization::query()->where('verification_status', 'verified')->count();
            $metrics['organizations_suspended'] = Organization::query()->where('account_status', 'suspended')->count();
        }

        /** The queue size follows the grant that opens the queue, not office read access. */
        if ($staff->hasPermissionTo('organizations.review', 'staff')) {
            $metrics['organization_verifications_pending'] = VerificationRequest::query()
                ->where('status', 'pending')->count();
        }

        if ($staff->hasPermissionTo('subscriptions.view', 'staff')) {
            $metrics['subscriptions_active'] = Subscription::query()
                ->where('status', Subscription::STATUS_ACTIVE)->count();
        }

        if ($staff->hasPermissionTo('promotions.view', 'staff')) {
            $metrics['promotions_active'] = SubscriptionPromotion::query()->inStatus('active')->count();
        }

        return $metrics;
    }
}
