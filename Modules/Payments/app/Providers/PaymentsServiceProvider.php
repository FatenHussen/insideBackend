<?php

namespace Modules\Payments\Providers;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\ServiceProvider;
use Modules\Notifications\Application\Services\NotificationTemplates;
use Modules\Payments\Console\ExpireOverduePayments;
use Modules\Payments\Infrastructure\Gateways\PaymentGateways;

class PaymentsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->register(RouteServiceProvider::class);
        $this->app->scoped(PaymentGateways::class);
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(module_path('Payments', 'database/migrations'));
        $this->commands([ExpireOverduePayments::class]);

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->command('payments:expire-pending')->everyFiveMinutes()->withoutOverlapping();
        });

        /** UC-20 step 7 / UC-26 step 8: the payer hears the result of the payment. */
        $this->app->make(NotificationTemplates::class)->register([
            'payment.succeeded' => [
                'category' => 'operational', 'screen' => 'payment',
                'title_ar' => 'تمت عملية الدفع', 'title_en' => 'Payment received',
                'body_ar' => 'استلمنا دفعتك :reference. رقم الإيصال :receipt_number.',
                'body_en' => 'We received your payment :reference. Receipt :receipt_number.',
            ],
            'payment.failed' => [
                'category' => 'operational', 'screen' => 'payment',
                'title_ar' => 'لم تكتمل عملية الدفع', 'title_en' => 'Payment not completed',
                'body_ar' => 'لم تكتمل الدفعة :reference ولم يُخصم شيء. يمكنك المحاولة مجدداً.',
                'body_en' => 'Payment :reference was not completed and nothing was charged. You can try again.',
            ],
        ]);
    }
}
