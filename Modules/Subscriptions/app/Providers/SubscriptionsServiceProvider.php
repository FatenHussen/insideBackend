<?php

namespace Modules\Subscriptions\Providers;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\ServiceProvider;
use Modules\Notifications\Application\Services\NotificationTemplates;
use Modules\Organizations\Domain\Contracts\OrganizationEntitlements;
use Modules\Subscriptions\Console\ProcessSubscriptionLifecycle;
use Modules\Subscriptions\Domain\Contracts\LaunchSchedule;
use Modules\Subscriptions\Infrastructure\Entitlements\SubscriptionEntitlements;
use Modules\Subscriptions\Infrastructure\Integrations\EndSubscriptionsOnDeletion;
use Modules\Subscriptions\Infrastructure\Payments\PromotionPaymentFulfiller;
use Modules\Subscriptions\Infrastructure\Payments\SubscriptionPaymentFulfiller;
use Modules\Subscriptions\Infrastructure\Settings\ConfiguredLaunchSchedule;

class SubscriptionsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->register(RouteServiceProvider::class);
        $this->app->bind(LaunchSchedule::class, ConfiguredLaunchSchedule::class);
        $this->app->tag([SubscriptionPaymentFulfiller::class, PromotionPaymentFulfiller::class], 'inside.payment_fulfillers');
        $this->app->tag([EndSubscriptionsOnDeletion::class], 'inside.customer_deletion_participants');
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(module_path('Subscriptions', 'database/migrations'));
        /**
         * Bound in boot so this module is the entitlement source regardless of
         * the order the two providers were registered in.
         */
        $this->app->bind(OrganizationEntitlements::class, SubscriptionEntitlements::class);
        $this->commands([ProcessSubscriptionLifecycle::class]);

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->command('subscriptions:process-lifecycle')->hourly()->withoutOverlapping();
        });

        $this->app->make(NotificationTemplates::class)->register(self::notificationTemplates());
    }

    /**
     * FR-NTF-03 office notifications. Payment-result notices are D2.
     *
     * @return array<string, array{category: string, screen: string, title_ar: string, title_en: string, body_ar: string, body_en: string}>
     */
    private static function notificationTemplates(): array
    {
        return [
            'subscription.activated' => [
                'category' => 'operational', 'screen' => 'subscription',
                'title_ar' => 'تم تفعيل باقتك', 'title_en' => 'Your package is active',
                'body_ar' => 'باقتك فعّالة حتى :ends_at.', 'body_en' => 'Your package is active until :ends_at.',
            ],
            // :subject_* is "باقتك" or "تجربة المكتب"; :action_* the next step (renew or subscribe).
            'subscription.expiring_seven_days' => [
                'category' => 'operational', 'screen' => 'subscription',
                'title_ar' => 'تنتهي :subject_ar خلال 7 أيام', 'title_en' => 'Your :subject_en ends in 7 days',
                'body_ar' => 'تنتهي في :ends_at. :action_ar', 'body_en' => 'It ends on :ends_at. :action_en',
            ],
            // Figma 1:16069: «اشتراكك بينتهي بعد يوم · جدّد الآن حتى ما تنخفى عقاراتك».
            'subscription.expiring_one_day' => [
                'category' => 'operational', 'screen' => 'subscription',
                'title_ar' => ':last_day_ar', 'title_en' => ':last_day_en',
                'body_ar' => ':act_now_ar', 'body_en' => ':act_now_en',
            ],
            'subscription.expired' => [
                'category' => 'operational', 'screen' => 'subscription',
                'title_ar' => 'انتهت :subject_ar', 'title_en' => 'Your :subject_en has ended',
                'body_ar' => 'أُخفيت عقاراتك ولم يُحذف شيء. :action_ar', 'body_en' => 'Your listings are hidden; nothing was deleted. :action_en',
            ],
            // Figma 1:16069: «إلك عرض خاص: خصم 20% … · ساري لحد 31 كانون الأول».
            'subscription.special_discount_offered' => [
                'category' => 'operational', 'screen' => 'subscription',
                'title_ar' => 'إلك عرض خاص: خصم :discount على باقة :package_ar', 'title_en' => 'A special offer: :discount off the :package_en package',
                'body_ar' => 'ساري لحد :valid_until_ar', 'body_en' => 'Valid until :valid_until_en',
            ],
            'social_publication.scheduled' => [
                'category' => 'operational', 'screen' => 'social_publications',
                'title_ar' => 'تمت جدولة نشر عقارك', 'title_en' => 'Your listing post is scheduled',
                'body_ar' => 'سيُنشر العقار :listing_reference على حسابات Inside في :scheduled_for.', 'body_en' => 'Listing :listing_reference will be posted on INSIDE accounts on :scheduled_for.',
            ],
            // Figma 1:16069: «نشرنا «شقة مفروشة في المالكي» على حسابات Inside · اضغط لفتح رابط المنشور». The app opens data.post_url.
            'social_publication.published' => [
                'category' => 'operational', 'screen' => 'social_publications',
                'title_ar' => 'نشرنا «:listing_title» على حسابات Inside', 'title_en' => 'We posted “:listing_title” on INSIDE accounts',
                'body_ar' => 'اضغط لفتح رابط المنشور', 'body_en' => 'Tap to open the post',
            ],
        ];
    }
}
