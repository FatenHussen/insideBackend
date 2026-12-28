<?php

namespace Modules\Investments\Providers;

use Illuminate\Support\ServiceProvider;
use Modules\Investments\Infrastructure\Integrations\InvestmentWorkloadCounter;
use Modules\Notifications\Application\Services\NotificationTemplates;

class InvestmentsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->register(RouteServiceProvider::class);
        $this->app->tag([InvestmentWorkloadCounter::class], 'inside.staff_workload_counters');
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(module_path('Investments', 'database/migrations'));

        $this->app->make(NotificationTemplates::class)->register(self::notificationTemplates());
    }

    /**
     * UC-51 step 3 / alternative a1: the publisher learns each review outcome
     * (projects, progress updates, opportunities and completion updates),
     * and INSIDE staff learn of a new registration of interest (UC-34 step 6).
     *
     * @return array<string, array{category: string, screen: string, title_ar: string, title_en: string, body_ar: string, body_en: string}>
     */
    private static function notificationTemplates(): array
    {
        return [
            'investment.project_approved' => [
                'category' => 'operational', 'screen' => 'my_investment_project',
                'title_ar' => 'تم نشر مشروعك', 'title_en' => 'Your project is published',
                'body_ar' => 'المشروع «:name» منشور الآن.', 'body_en' => 'Project ":name" is now published.',
            ],
            'investment.project_rejected' => [
                'category' => 'operational', 'screen' => 'my_investment_project',
                'title_ar' => 'لم يُقبل مشروعك', 'title_en' => 'Your project was not approved',
                'body_ar' => 'المشروع «:name»: :reason', 'body_en' => 'Project ":name": :reason',
            ],
            'investment.project_changes_requested' => [
                'category' => 'operational', 'screen' => 'my_investment_project',
                'title_ar' => 'مطلوب تعديل على مشروعك', 'title_en' => 'Changes requested on your project',
                'body_ar' => 'المشروع «:name»: :reason', 'body_en' => 'Project ":name": :reason',
            ],
            'investment.progress_update_approved' => [
                'category' => 'operational', 'screen' => 'my_investment_project',
                'title_ar' => 'تم قبول تحديث الإنجاز', 'title_en' => 'Progress update approved',
                'body_ar' => 'نسبة إنجاز «:name» الآن :percentage٪.', 'body_en' => '":name" is now :percentage% complete.',
            ],
            'investment.progress_update_rejected' => [
                'category' => 'operational', 'screen' => 'my_investment_project',
                'title_ar' => 'لم يُقبل تحديث الإنجاز', 'title_en' => 'Progress update not approved',
                'body_ar' => 'تحديث «:name»: :reason', 'body_en' => 'Update for ":name": :reason',
            ],
            'investment.opportunity_approved' => [
                'category' => 'operational', 'screen' => 'my_investment_opportunity',
                'title_ar' => 'تم نشر الفرصة', 'title_en' => 'Your opportunity is published',
                'body_ar' => 'الفرصة «:title» منشورة الآن.', 'body_en' => 'Opportunity ":title" is now published.',
            ],
            'investment.opportunity_rejected' => [
                'category' => 'operational', 'screen' => 'my_investment_opportunity',
                'title_ar' => 'لم تُقبل الفرصة', 'title_en' => 'Your opportunity was not approved',
                'body_ar' => 'الفرصة «:title»: :reason', 'body_en' => 'Opportunity ":title": :reason',
            ],
            'investment.opportunity_changes_requested' => [
                'category' => 'operational', 'screen' => 'my_investment_opportunity',
                'title_ar' => 'مطلوب تعديل على الفرصة', 'title_en' => 'Changes requested on your opportunity',
                'body_ar' => 'الفرصة «:title»: :reason', 'body_en' => 'Opportunity ":title": :reason',
            ],
            'investment.completion_update_approved' => [
                'category' => 'operational', 'screen' => 'my_investment_opportunity',
                'title_ar' => 'تم قبول تحديث نسبة الاكتمال', 'title_en' => 'Completion update approved',
                'body_ar' => 'نسبة اكتمال «:title» الآن :percentage٪.', 'body_en' => '":title" is now :percentage% complete.',
            ],
            'investment.completion_update_rejected' => [
                'category' => 'operational', 'screen' => 'my_investment_opportunity',
                'title_ar' => 'لم يُقبل تحديث نسبة الاكتمال', 'title_en' => 'Completion update not approved',
                'body_ar' => 'تحديث «:title»: :reason', 'body_en' => 'Update for ":title": :reason',
            ],
            'investment.interest_registered' => [
                'category' => 'operational', 'screen' => 'investment_interests',
                'title_ar' => 'تسجيل اهتمام جديد', 'title_en' => 'New registration of interest',
                'body_ar' => 'سُجّل اهتمام جديد بالفرصة «:title».', 'body_en' => 'A new registration of interest in ":title".',
            ],
        ];
    }
}
