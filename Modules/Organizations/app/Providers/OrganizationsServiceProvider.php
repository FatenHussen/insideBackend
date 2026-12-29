<?php

namespace Modules\Organizations\Providers;

use Illuminate\Support\ServiceProvider;
use Modules\Notifications\Application\Services\NotificationTemplates;
use Modules\Organizations\Domain\Contracts\OrganizationEntitlements;
use Modules\Organizations\Infrastructure\Entitlements\NoOrganizationEntitlements;
use Modules\Organizations\Infrastructure\Integrations\CapabilityWorkloadCounter;
use Modules\Organizations\Infrastructure\Integrations\CloseOrganizationsOnDeletion;

class OrganizationsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->register(RouteServiceProvider::class);
        /**
         * Grants nothing unless an entitlement source is bound. Subscriptions
         * replaces this binding when that module is enabled.
         */
        $this->app->bindIf(OrganizationEntitlements::class, NoOrganizationEntitlements::class);
        $this->app->tag([CapabilityWorkloadCounter::class], 'inside.staff_workload_counters');
        $this->app->tag([CloseOrganizationsOnDeletion::class], 'inside.customer_deletion_participants');
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(module_path('Organizations', 'database/migrations'));

        $this->app->make(NotificationTemplates::class)->register(self::notificationTemplates());
    }

    /**
     * FR-NTF-03 office verification outcomes. The deep link opens the owner's
     * office screen, where the decision reason is shown.
     *
     * @return array<string, array{category: string, screen: string, title_ar: string, title_en: string, body_ar: string, body_en: string}>
     */
    private static function notificationTemplates(): array
    {
        return [
            'organization.verification_approved' => [
                'category' => 'operational', 'screen' => 'my_office',
                'title_ar' => 'تم توثيق مكتبك', 'title_en' => 'Your office is verified',
                'body_ar' => 'تم توثيق مكتب «:commercial_name». يمكنك الآن تفعيل التجربة المجانية.',
                'body_en' => '":commercial_name" is verified. You can now start your free trial.',
            ],
            'organization.verification_rejected' => [
                'category' => 'operational', 'screen' => 'my_office',
                'title_ar' => 'لم يُقبل توثيق مكتبك', 'title_en' => 'Office verification was not accepted',
                'body_ar' => 'لم يُقبل طلب توثيق «:commercial_name». السبب: :reason',
                'body_en' => 'Verification of ":commercial_name" was not accepted. Reason: :reason',
            ],
            'organization.verification_changes_requested' => [
                'category' => 'operational', 'screen' => 'my_office',
                'title_ar' => 'مطلوب تعديل على طلب التوثيق', 'title_en' => 'Changes requested for verification',
                'body_ar' => 'يحتاج طلب توثيق «:commercial_name» إلى تعديل: :reason',
                'body_en' => 'Verification of ":commercial_name" needs changes: :reason',
            ],
            'organization.profile_change_approved' => [
                'category' => 'operational', 'screen' => 'my_office',
                'title_ar' => 'تم اعتماد تعديل بيانات مكتبك', 'title_en' => 'Your office details were updated',
                'body_ar' => 'صار اسم مكتبك على Inside «:commercial_name».',
                'body_en' => 'Your office now appears on Inside as ":commercial_name".',
            ],
            'organization.profile_change_rejected' => [
                'category' => 'operational', 'screen' => 'my_office',
                'title_ar' => 'ما انقبل تعديل بيانات مكتبك', 'title_en' => 'Office details change not accepted',
                'body_ar' => 'ما انقبل تغيير بيانات «:commercial_name». السبب: :reason',
                'body_en' => 'The change to ":commercial_name" was not accepted. Reason: :reason',
            ],
            'organization.capability_approved' => [
                'category' => 'operational', 'screen' => 'my_office',
                'title_ar' => 'تم تفعيل الحساب', 'title_en' => 'Account capability activated',
                'body_ar' => 'تم توثيق «:commercial_name» وتفعيل الحساب المطلوب.',
                'body_en' => '":commercial_name" is verified and the requested capability is active.',
            ],
            'organization.capability_rejected' => [
                'category' => 'operational', 'screen' => 'my_office',
                'title_ar' => 'لم يُقبل طلب التفعيل', 'title_en' => 'Capability request not accepted',
                'body_ar' => 'لم يُقبل طلب «:commercial_name». السبب: :reason',
                'body_en' => 'The request for ":commercial_name" was not accepted. Reason: :reason',
            ],
            'organization.capability_changes_requested' => [
                'category' => 'operational', 'screen' => 'my_office',
                'title_ar' => 'مطلوب تعديل على طلب التفعيل', 'title_en' => 'Changes requested for your capability request',
                'body_ar' => 'يحتاج طلب «:commercial_name» إلى تعديل: :reason',
                'body_en' => 'The request for ":commercial_name" needs changes: :reason',
            ],
        ];
    }
}
