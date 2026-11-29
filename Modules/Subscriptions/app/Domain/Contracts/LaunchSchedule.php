<?php

namespace Modules\Subscriptions\Domain\Contracts;

use Carbon\CarbonImmutable;

/**
 * BR-14 needs the platform launch date to decide whether a trial starts at
 * activation time or is scheduled to begin on launch day. The date is an
 * operational setting, so it is read through this contract rather than being
 * hardcoded; no fabricated default launch date is assumed.
 */
interface LaunchSchedule
{
    /** Null when no launch date has been configured yet. */
    public function launchAt(): ?CarbonImmutable;

    /** True when the platform has not yet launched at the given moment. */
    public function isBeforeLaunch(CarbonImmutable $at): bool;
}
