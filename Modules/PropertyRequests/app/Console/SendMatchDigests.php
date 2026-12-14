<?php

namespace Modules\PropertyRequests\Console;

use Illuminate\Console\Command;
use Modules\PropertyRequests\Application\Services\MatchDigest;

/** BR-32 / UC-53 daily digest of new matches; at most one per seeker per day. */
final class SendMatchDigests extends Command
{
    protected $signature = 'property-requests:send-match-digests';

    protected $description = 'Notify each seeker once a day about new properties matching their requests (FR-REQ-04 AC-3).';

    public function handle(MatchDigest $digest): int
    {
        $this->info('Seekers notified: '.$digest->send());

        return self::SUCCESS;
    }
}
