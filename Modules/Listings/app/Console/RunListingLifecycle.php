<?php

namespace Modules\Listings\Console;

use Illuminate\Console\Command;
use Modules\Listings\Application\Services\ListingViewCounter;
use Modules\Listings\Application\Services\ListingVisibility;

/**
 * Scheduled listing lifecycle: the FR-LST-06 availability cycle and the
 * FR-OFC-05 package-driven visibility of office listings, and pruning of the
 * view dedupe rows. Idempotent.
 */
final class RunListingLifecycle extends Command
{
    protected $signature = 'listings:run-lifecycle';

    protected $description = 'Ask availability questions, apply unanswered outcomes and sync office listing visibility with packages.';

    public function handle(ListingVisibility $visibility, ListingViewCounter $views): int
    {
        $availability = $visibility->runAvailabilityCycle();
        $subscription = $visibility->syncSubscriptionVisibility();
        $pruned = $views->prune();

        $this->info(sprintf(
            'asked=%d hidden_unanswered=%d contact_tasks=%d hidden_no_package=%d restored=%d over_limit=%d view_days_pruned=%d',
            $availability['asked'], $availability['hidden'], $availability['contact_tasks'], $subscription['hidden'], $subscription['restored'], $subscription['over_limit'], $pruned,
        ));

        return self::SUCCESS;
    }
}
