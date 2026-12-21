<?php

namespace Modules\Services\Providers;

use Illuminate\Support\ServiceProvider;
use Modules\Notifications\Application\Services\NotificationTemplates;
use Modules\Services\Infrastructure\Workload\ServiceRequestWorkloadCounter;

class ServicesServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->register(RouteServiceProvider::class);
        $this->app->tag([ServiceRequestWorkloadCounter::class], 'inside.staff_workload_counters');
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(module_path('Services', 'database/migrations'));

        /**
         * FR-NTF-04: the requester hears about every status change; FR-NTF-05:
         * staff hear about assignments and customer cancellations.
         */
        $this->app->make(NotificationTemplates::class)->register([
            'service_request.status_changed' => [
                'category' => 'operational', 'screen' => 'service_request',
                'title_ar' => 'تحديث على طلب الخدمة', 'title_en' => 'Service request update',
                'body_ar' => 'أصبحت حالة طلب الخدمة :reference «:status_ar».',
                'body_en' => 'Your service request :reference is now ":status_en".',
            ],
            'service_request.rescheduled' => [
                'category' => 'operational', 'screen' => 'service_request',
                'title_ar' => 'تغيّر موعد طلب الخدمة', 'title_en' => 'Service appointment changed',
                'body_ar' => 'تم تحديد موعد جديد لطلب الخدمة :reference.',
                'body_en' => 'Your service request :reference has a new appointment.',
            ],
            'service_request.assigned' => [
                'category' => 'operational', 'screen' => 'service_request',
                'title_ar' => 'طلب خدمة مسند إليك', 'title_en' => 'Service request assigned to you',
                'body_ar' => 'أُسند إليك طلب الخدمة :reference.',
                'body_en' => 'Service request :reference has been assigned to you.',
            ],
            'service_request.cancelled_by_customer' => [
                'category' => 'operational', 'screen' => 'service_request',
                'title_ar' => 'ألغى العميل طلب الخدمة', 'title_en' => 'Service request cancelled by the customer',
                'body_ar' => 'ألغى العميل طلب الخدمة :reference المسند إليك.',
                'body_en' => 'The customer cancelled service request :reference assigned to you.',
            ],
        ]);
    }
}
