<?php

namespace App\Shared\Contracts;

/**
 * A module's share of suspending or reactivating a customer account
 * (FR-ADM-15): for example, Listings hides the customer's own listings while
 * the account is suspended. Implementations are tagged
 * `inside.customer_suspension_participants` and are called inside the
 * transaction that changes the account status, so they must not commit on
 * their own. Handling must be idempotent.
 */
interface CustomerSuspensionParticipant
{
    public function customerSuspended(string $userId): void;

    public function customerReactivated(string $userId): void;
}
