<?php

namespace Modules\Brokerage\Providers;

use Illuminate\Support\ServiceProvider;
use Modules\Brokerage\Infrastructure\Workload\InquiryWorkloadCounter;
use Modules\Notifications\Application\Services\NotificationTemplates;

class BrokerageServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->register(RouteServiceProvider::class);
        $this->app->tag([InquiryWorkloadCounter::class], 'inside.staff_workload_counters');
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(module_path('Brokerage', 'database/migrations'));

        /**
         * Inquiry notifications (FR-NTF-01/05). None of them carries the owner's
         * identity; the seeker template names only the listing reference.
         */
        $this->app->make(NotificationTemplates::class)->register([
            'inquiry.received' => [
                'category' => 'operational', 'screen' => 'inquiries',
                'title_ar' => 'وصل استفسارك إلى فريق Inside', 'title_en' => 'INSIDE received your inquiry',
                'body_ar' => 'سيتابع فريق Inside استفسارك عن العقار رقم :listing_reference.',
                'body_en' => 'The INSIDE team will follow up your inquiry about listing :listing_reference.',
            ],
            'inquiry.assigned' => [
                'category' => 'operational', 'screen' => 'inquiries',
                'title_ar' => 'استفسار جديد مسند إليك', 'title_en' => 'An inquiry was assigned to you',
                'body_ar' => 'أُسند إليك استفسار على العقار رقم :listing_reference.',
                'body_en' => 'An inquiry about listing :listing_reference is now assigned to you.',
            ],
            'inquiry.recontacted' => [
                'category' => 'operational', 'screen' => 'inquiries',
                'title_ar' => 'تواصل جديد على استفسار مسند إليك', 'title_en' => 'New contact on your inquiry',
                'body_ar' => 'عاد الباحث للتواصل بخصوص العقار رقم :listing_reference.',
                'body_en' => 'The seeker contacted INSIDE again about listing :listing_reference.',
            ],
        ]);
    }
}
