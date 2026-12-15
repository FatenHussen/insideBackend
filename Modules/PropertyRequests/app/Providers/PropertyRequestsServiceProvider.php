<?php

namespace Modules\PropertyRequests\Providers;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Modules\Listings\Domain\Events\ListingPublished;
use Modules\Listings\Domain\Events\ListingRestored;
use Modules\Listings\Domain\Events\ListingWithdrawn;
use Modules\Notifications\Application\Services\NotificationTemplates;
use Modules\PropertyRequests\Application\Listeners\SyncListingMatches;
use Modules\PropertyRequests\Application\Services\CatalogLabels;
use Modules\PropertyRequests\Console\AskContinuationQuestions;
use Modules\PropertyRequests\Console\RefreshRequestMatches;
use Modules\PropertyRequests\Console\SendMatchDigests;
use Modules\PropertyRequests\Infrastructure\Audience\RequestInterestAudienceSource;
use Modules\PropertyRequests\Infrastructure\Integrations\CloseRequestsOnDeletion;
use Modules\PropertyRequests\Infrastructure\Workload\RequestWorkloadCounter;

class PropertyRequestsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->register(RouteServiceProvider::class);
        /** One label cache per request or job, so a list primes it once for every row. */
        $this->app->scoped(CatalogLabels::class);
        $this->app->tag([RequestWorkloadCounter::class], 'inside.staff_workload_counters');
        $this->app->tag([RequestInterestAudienceSource::class], 'inside.campaign_audience_sources');
        $this->app->tag([CloseRequestsOnDeletion::class], 'inside.customer_deletion_participants');
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(module_path('PropertyRequests', 'database/migrations'));
        $this->commands([AskContinuationQuestions::class, SendMatchDigests::class, RefreshRequestMatches::class]);

        Event::listen(ListingPublished::class, [SyncListingMatches::class, 'published']);
        Event::listen(ListingRestored::class, [SyncListingMatches::class, 'restored']);
        Event::listen(ListingWithdrawn::class, [SyncListingMatches::class, 'withdrawn']);

        $this->app->make(NotificationTemplates::class)->register($this->templates());

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->command('property-requests:ask-continuation')->dailyAt('08:00')->withoutOverlapping();
            $schedule->command('property-requests:refresh-matches')->dailyAt('16:30')->withoutOverlapping();
            $schedule->command('property-requests:send-match-digests')->dailyAt('17:00')->withoutOverlapping();
        });
    }

    /**
     * FR-NTF-01 seeker notifications and FR-NTF-05 staff notifications for
     * requests and offers.
     *
     * @return array<string, array{category: string, screen: string, title_ar: string, title_en: string, body_ar: string, body_en: string}>
     */
    private function templates(): array
    {
        return [
            'request.accepted' => [
                'category' => 'operational', 'screen' => 'property_request',
                'title_ar' => 'تم قبول طلبك', 'title_en' => 'Your request was accepted',
                'body_ar' => 'طلبك رقم :reference مقبول، ونحن نبحث لك الآن.', 'body_en' => 'Request :reference was accepted. We are now searching for you.',
            ],
            'request.rejected' => [
                'category' => 'operational', 'screen' => 'property_request',
                'title_ar' => 'تعذّر قبول طلبك', 'title_en' => 'Your request was not accepted',
                'body_ar' => 'لم يُقبل طلبك رقم :reference. السبب: :reason_ar', 'body_en' => 'Request :reference was not accepted. Reason: :reason_en',
            ],
            'request.closed' => [
                'category' => 'operational', 'screen' => 'property_request',
                'title_ar' => 'أُغلق طلبك', 'title_en' => 'Your request was closed',
                'body_ar' => 'أُغلق طلبك رقم :reference.', 'body_en' => 'Request :reference was closed.',
            ],
            'offer.received' => [
                'category' => 'operational', 'screen' => 'property_request_offers',
                'title_ar' => 'وصلتك عروض من Inside', 'title_en' => 'New offers from INSIDE',
                'body_ar' => 'وصلك :count عرض جديد لطلبك رقم :reference.', 'body_en' => ':count new offer(s) for request :reference.',
            ],
            'request.matches_digest' => [
                'category' => 'operational', 'screen' => 'my_requests',
                'title_ar' => 'عقارات مطابقة جديدة', 'title_en' => 'New matching properties',
                'body_ar' => 'لديك :count عقار مطابق جديد لطلباتك.', 'body_en' => 'You have :count new matching properties for your requests.',
            ],
            'request.continuation_question' => [
                'category' => 'operational', 'screen' => 'property_request',
                'title_ar' => 'ما زلت تبحث؟', 'title_en' => 'Still searching?',
                'body_ar' => 'هل ما زلت تبحث عن عقار لطلبك رقم :reference؟', 'body_en' => 'Are you still looking for a property for request :reference?',
            ],
            'request.assigned' => [
                'category' => 'operational', 'screen' => 'admin_property_request',
                'title_ar' => 'طلب عقار مسند إليك', 'title_en' => 'Property request assigned to you',
                'body_ar' => 'أُسند إليك الطلب رقم :reference.', 'body_en' => 'Request :reference is now assigned to you.',
            ],
            'offer.want_viewing' => [
                'category' => 'operational', 'screen' => 'admin_property_request',
                'title_ar' => 'الباحث يريد معاينة', 'title_en' => 'Seeker wants a viewing',
                'body_ar' => 'طلب الباحث معاينة العقار :listing_reference ضمن الطلب :reference.', 'body_en' => 'The seeker wants to view property :listing_reference for request :reference.',
            ],
            'offer.not_suitable' => [
                'category' => 'operational', 'screen' => 'admin_property_request',
                'title_ar' => 'عرض غير مناسب', 'title_en' => 'Offer not suitable',
                'body_ar' => 'رأى الباحث أن العقار :listing_reference لا يناسب الطلب :reference.', 'body_en' => 'The seeker found property :listing_reference not suitable for request :reference.',
            ],
            'request.no_response' => [
                'category' => 'operational', 'screen' => 'admin_property_request',
                'title_ar' => 'لا رد من الباحث', 'title_en' => 'No response from seeker',
                'body_ar' => 'لم يرد الباحث على سؤال «ما زلت تبحث؟» للطلب :reference خلال 7 أيام.', 'body_en' => 'The seeker has not answered "still searching?" for request :reference within 7 days.',
            ],
            'request.updated_by_seeker' => [
                'category' => 'operational', 'screen' => 'admin_property_request',
                'title_ar' => 'عُدّل طلب', 'title_en' => 'Request updated',
                'body_ar' => 'عدّل الباحث الطلب :reference.', 'body_en' => 'The seeker updated request :reference.',
            ],
            'request.closed_by_seeker' => [
                'category' => 'operational', 'screen' => 'admin_property_request',
                'title_ar' => 'أغلق الباحث طلبًا', 'title_en' => 'Seeker closed a request',
                'body_ar' => 'أغلق الباحث الطلب :reference.', 'body_en' => 'The seeker closed request :reference.',
            ],
        ];
    }
}
