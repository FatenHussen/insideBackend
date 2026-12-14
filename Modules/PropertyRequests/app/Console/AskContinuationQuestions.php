<?php

namespace Modules\PropertyRequests\Console;

use Illuminate\Console\Command;
use Modules\PropertyRequests\Application\Services\ContinuationCheck;

/** FR-REQ-06 / UC-15 daily job; safe to run more than once a day. */
final class AskContinuationQuestions extends Command
{
    protected $signature = 'property-requests:ask-continuation';

    protected $description = 'Ask "still searching?" on requests inactive for 30 days and mark 7-day silences as no response (FR-REQ-06).';

    public function handle(ContinuationCheck $check): int
    {
        $result = $check->run();
        $this->info('Questions asked: '.$result['asked'].'; no-response marks: '.$result['flagged']);

        return self::SUCCESS;
    }
}
