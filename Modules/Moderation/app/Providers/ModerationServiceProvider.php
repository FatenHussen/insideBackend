<?php

namespace Modules\Moderation\Providers;

use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Modules\Listings\Domain\Events\ListingArchived;
use Modules\Listings\Domain\Events\ListingRevisionSubmitted;
use Modules\Moderation\Application\Services\ReviewQueue;
use Modules\Moderation\Infrastructure\Integrations\ModerationWorkloadCounter;

class ModerationServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->register(RouteServiceProvider::class);
        $this->mergeConfigFrom(module_path('Moderation', 'config/moderation.php'), 'moderation');
        $this->app->tag([ModerationWorkloadCounter::class], 'inside.staff_workload_counters');
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(module_path('Moderation', 'database/migrations'));

        /**
         * A submitted revision enters the new or edited queue, and duplicate
         * detection runs against it (FR-ADM-01, FR-LST-10).
         */
        Event::listen(ListingRevisionSubmitted::class, function (ListingRevisionSubmitted $event): void {
            $this->app->make(ReviewQueue::class)->openForRevision($event->listingId, $event->revisionId, $event->isEdit);
        });

        /** An archived listing can no longer be decided, so its open task is cancelled. */
        Event::listen(ListingArchived::class, function (ListingArchived $event): void {
            $this->app->make(ReviewQueue::class)->cancelForListing($event->listingId);
        });
    }
}
