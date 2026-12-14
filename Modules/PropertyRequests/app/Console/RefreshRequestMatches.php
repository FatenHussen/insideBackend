<?php

namespace Modules\PropertyRequests\Console;

use Illuminate\Console\Command;
use Modules\PropertyRequests\Application\Services\RequestMatching;
use Modules\PropertyRequests\Infrastructure\Persistence\Models\PropertyRequest;

/**
 * Recomputes every accepted open request's matches. It catches listings whose
 * availability window lapsed without an event and applies a changed budget
 * margin; it runs daily before the digest.
 */
final class RefreshRequestMatches extends Command
{
    protected $signature = 'property-requests:refresh-matches';

    protected $description = 'Recompute matching properties for every accepted open request (FR-REQ-04).';

    public function handle(RequestMatching $matching): int
    {
        $requests = 0;
        PropertyRequest::query()->accepted()->lazyById(100)->each(function (PropertyRequest $request) use ($matching, &$requests): void {
            $matching->refreshForRequest($request);
            $requests++;
        });
        $this->info('Requests refreshed: '.$requests);

        return self::SUCCESS;
    }
}
