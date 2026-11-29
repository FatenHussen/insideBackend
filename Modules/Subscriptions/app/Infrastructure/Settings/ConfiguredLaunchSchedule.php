<?php

namespace Modules\Subscriptions\Infrastructure\Settings;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Config\Repository;
use Modules\Subscriptions\Domain\Contracts\LaunchSchedule;

/**
 * Reads the operational launch date from configuration. An unset or unparsable
 * value means "no launch date approved yet", which keeps trials starting at
 * activation time instead of inventing a schedule.
 */
final class ConfiguredLaunchSchedule implements LaunchSchedule
{
    public function __construct(private Repository $config) {}

    public function launchAt(): ?CarbonImmutable
    {
        $configured = $this->config->get('inside.launch_at');
        if (! is_string($configured) || trim($configured) === '') {
            return null;
        }

        try {
            return CarbonImmutable::parse($configured);
        } catch (\Throwable) {
            return null;
        }
    }

    public function isBeforeLaunch(CarbonImmutable $at): bool
    {
        $launchAt = $this->launchAt();

        return $launchAt !== null && $at->lessThan($launchAt);
    }
}
