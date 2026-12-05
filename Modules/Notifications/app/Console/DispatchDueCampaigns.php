<?php

namespace Modules\Notifications\Console;

use Illuminate\Console\Command;
use Modules\Notifications\Application\Services\CampaignService;

/** Sends scheduled campaigns whose time has come; safe to run every minute. */
final class DispatchDueCampaigns extends Command
{
    protected $signature = 'notifications:dispatch-campaigns';

    protected $description = 'Send scheduled targeted notification campaigns that are due (FR-ADM-09).';

    public function handle(CampaignService $campaigns): int
    {
        $this->info('Campaigns dispatched: '.$campaigns->dispatchDue());

        return self::SUCCESS;
    }
}
