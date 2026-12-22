<?php

namespace Modules\Payments\Console;

use Illuminate\Console\Command;
use Modules\Payments\Application\Services\PaymentSettlement;

/** UC-20 ر2: close checkouts the gateway never confirmed in time. */
final class ExpireOverduePayments extends Command
{
    protected $signature = 'payments:expire-pending';

    protected $description = 'Expire pending payments past their checkout window, asking the gateway first when it can be asked.';

    public function handle(PaymentSettlement $settlement): int
    {
        $expired = $settlement->expireOverdue();
        $this->info("Expired {$expired} payment(s).");

        return self::SUCCESS;
    }
}
