<?php

namespace Modules\Payments\Providers;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\ServiceProvider;
use Modules\Notifications\Application\Services\NotificationTemplates;
use Modules\Payments\Console\ExpireOverduePayments;
use Modules\Payments\Infrastructure\Gateways\PaymentGateways;
use Modules\Payments\Infrastructure\Integrations\AnonymizePaymentsOnDeletion;
use Modules\Payments\Infrastructure\Integrations\PaymentWorkloadCounter;

class PaymentsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->register(RouteServiceProvider::class);
        $this->app->scoped(PaymentGateways::class);
        $this->app->tag([PaymentWorkloadCounter::class], 'inside.staff_workload_counters');
        $this->app->tag([AnonymizePaymentsOnDeletion::class], 'inside.customer_deletion_participants');
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(module_path('Payments', 'database/migrations'));
        $this->commands([ExpireOverduePayments::class]);

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->command('payments:expire-pending')->everyFiveMinutes()->withoutOverlapping();
        });

        /**
         * UC-20 step 7 / UC-26 step 8: the payer hears the result of the
         * payment, worded as the screen «الإشعارات/الدفع والسوشال»:
         * «تم الدفع · باقة نخبة فعّالة» / «الإيصال RCP-… · 9.33 USD».
         */
        $this->app->make(NotificationTemplates::class)->register([
            'payment.succeeded' => [
                'category' => 'operational', 'screen' => 'payment',
                'title_ar' => 'تم الدفع · :headline_ar', 'title_en' => 'Payment received · :headline_en',
                'body_ar' => 'الإيصال :receipt_number · :amount_usd :price_currency',
                'body_en' => 'Receipt :receipt_number · :amount_usd :price_currency',
            ],
            'payment.failed' => [
                'category' => 'operational', 'screen' => 'payment',
                'title_ar' => 'فشل الدفع', 'title_en' => 'Payment failed',
                'body_ar' => ':reference · ما انخصم شي، فيك تعيد المحاولة',
                'body_en' => ':reference · Nothing was charged. You can try again.',
            ],
            // Manual transfer (Sham Cash by QR code): staff found no matching transfer.
            'payment.transfer_rejected' => [
                'category' => 'operational', 'screen' => 'payment',
                'title_ar' => 'لم نتمكن من تأكيد دفعتك', 'title_en' => 'We could not confirm your payment',
                'body_ar' => 'الدفعة :reference: :reason',
                'body_en' => 'Payment :reference: :reason',
            ],
            // Staff: a payer uploaded a transfer receipt to review.
            'payment.transfer_receipt_submitted' => [
                'category' => 'operational', 'screen' => 'payment',
                'title_ar' => 'إيصال دفع بانتظار المراجعة', 'title_en' => 'Payment receipt to review',
                'body_ar' => 'رفع الدافع إيصال الدفعة :reference بمبلغ :amount :currency.',
                'body_en' => 'The payer uploaded the receipt of payment :reference for :amount :currency.',
            ],
        ]);
    }
}
