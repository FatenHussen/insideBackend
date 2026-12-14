<?php

namespace App\Shared\Contracts;

/**
 * FR-AUTH-07: a module's share of an irreversible account deletion (close open
 * requests, archive listings, unregister push devices). Implementations are
 * tagged `inside.customer_deletion_participants`; Identity runs each one whose
 * key is still pending on the deletion request. Handling must be idempotent,
 * because an interrupted run is retried.
 */
interface CustomerDeletionParticipant
{
    /** The pending-integration key this participant completes, e.g. `listings.archive`. */
    public function key(): string;

    public function handle(string $userId): void;
}
