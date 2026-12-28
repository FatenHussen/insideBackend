<?php

namespace App\Shared\Contracts;

use Carbon\CarbonImmutable;

/**
 * A deletion step that may only run after a waiting period, such as the
 * retention policy's purge of the profile. Until it is due, the step stays
 * pending without being reported as a failure.
 */
interface DeferredCustomerDeletionParticipant extends CustomerDeletionParticipant
{
    public function isDue(string $userId, CarbonImmutable $confirmedAt): bool;
}
