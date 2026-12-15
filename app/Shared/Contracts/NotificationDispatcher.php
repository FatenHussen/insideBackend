<?php

namespace App\Shared\Contracts;

/**
 * Cross-module entry point for operational notifications (FR-NTF-01–05).
 *
 * Business modules state *what* happened through a template type and its data;
 * the Notifications module owns wording, localisation, inbox storage, push
 * delivery and deduplication. A repeated call with the same deduplication key
 * creates no second notification, so a retried job cannot notify twice.
 */
interface NotificationDispatcher
{
    /**
     * Notify a mobile customer (seeker, owner or office owner).
     *
     * @param  string  $type  Template type registered in the Notifications template catalog.
     * @param  array<string, scalar|list<scalar>|null>  $data  Template placeholders and deep-link identifiers; list values are carried in the data only, never rendered.
     */
    public function toCustomer(string $userId, string $type, array $data = [], ?string $dedupeKey = null): void;

    /**
     * Notify a staff member inside the dashboard (FR-NTF-05).
     *
     * @param  array<string, scalar|list<scalar>|null>  $data
     */
    public function toStaff(string $staffId, string $type, array $data = [], ?string $dedupeKey = null): void;
}
