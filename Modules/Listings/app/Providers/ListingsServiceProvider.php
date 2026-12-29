<?php

namespace Modules\Listings\Providers;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\ServiceProvider;
use Modules\Listings\Console\RunListingLifecycle;
use Modules\Listings\Infrastructure\Integrations\ArchiveListingsOnDeletion;
use Modules\Listings\Infrastructure\Integrations\FeaturingPaymentFulfiller;
use Modules\Listings\Infrastructure\Integrations\HideListingsOnSuspension;
use Modules\Listings\Infrastructure\Integrations\ListingOfficeDirectory;
use Modules\Listings\Infrastructure\Integrations\ListingOwnerAudienceSource;
use Modules\Listings\Infrastructure\Integrations\ListingWorkloadCounter;
use Modules\Listings\Infrastructure\Integrations\SyncListingsOnEntitlementChange;
use Modules\Notifications\Application\Services\NotificationTemplates;
use Modules\Subscriptions\Domain\Contracts\OfficeListingDirectory;

class ListingsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->register(RouteServiceProvider::class);
        $this->app->bind(OfficeListingDirectory::class, ListingOfficeDirectory::class);
        $this->app->tag([ListingOwnerAudienceSource::class], 'inside.campaign_audience_sources');
        $this->app->tag([ListingWorkloadCounter::class], 'inside.staff_workload_counters');
        $this->app->tag([ArchiveListingsOnDeletion::class], 'inside.customer_deletion_participants');
        $this->app->tag([HideListingsOnSuspension::class], 'inside.customer_suspension_participants');
        $this->app->tag([HideListingsOnSuspension::class], 'inside.organization_suspension_participants');
        $this->app->tag([SyncListingsOnEntitlementChange::class], 'inside.organization_entitlement_participants');
        $this->app->tag([FeaturingPaymentFulfiller::class], 'inside.payment_fulfillers');
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(module_path('Listings', 'database/migrations'));
        $this->commands([RunListingLifecycle::class]);

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->command('listings:run-lifecycle')->everyFifteenMinutes()->withoutOverlapping();
        });

        $this->app->make(NotificationTemplates::class)->register(self::notificationTemplates());
    }

    /**
     * FR-NTF-02 publisher notifications: review result and availability.
     *
     * @return array<string, array{category: string, screen: string, title_ar: string, title_en: string, body_ar: string, body_en: string}>
     */
    private static function notificationTemplates(): array
    {
        return [
            'listing.approved' => [
                'category' => 'operational', 'screen' => 'my_listing',
                'title_ar' => 'تم قبول إعلانك', 'title_en' => 'Your listing was approved',
                'body_ar' => 'الإعلان :reference منشور الآن.', 'body_en' => 'Listing :reference is now published.',
            ],
            'listing.featuring_not_applied' => [
                'category' => 'operational', 'screen' => 'my_listing',
                'title_ar' => 'انقبل إعلانك بدون تمييز', 'title_en' => 'Listing approved without featuring',
                'body_ar' => 'الإعلان :reference منشور، بس ما قدرنا نميّزه لأن رصيد التمييز بباقتك خلص أو الإعلان مو ظاهر. فيك تميّزه من «الإتاحة والتمييز».',
                'body_en' => 'Listing :reference is published, but it could not be featured: the package has no featuring credit left or the listing is not visible. You can feature it from Availability and featuring.',
            ],
            'listing.rejected' => [
                'category' => 'operational', 'screen' => 'my_listing',
                'title_ar' => 'لم يُقبل إعلانك', 'title_en' => 'Your listing was not approved',
                'body_ar' => 'الإعلان :reference: :reason_ar. يمكنك تعديله وإعادة إرساله.', 'body_en' => 'Listing :reference: :reason_en. You can edit and resubmit it.',
            ],
            'listing.changes_requested' => [
                'category' => 'operational', 'screen' => 'my_listing',
                'title_ar' => 'إعلانك يحتاج تعديلاً', 'title_en' => 'Your listing needs changes',
                'body_ar' => ':reason_ar', 'body_en' => ':reason_en',
            ],
            'listing.availability_question' => [
                'category' => 'operational', 'screen' => 'listing_availability',
                'title_ar' => 'هل ما زال «:title» متاحًا؟', 'title_en' => 'Is “:title” still available?',
                'body_ar' => 'أكّد إتاحة الإعلان :reference أو علّمه «بيع» أو «أُجّر».', 'body_en' => 'Confirm listing :reference is available, or mark it sold or rented.',
            ],
        ];
    }
}
