<?php

namespace Modules\Investments\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Investments\Infrastructure\Persistence\Models\DisclaimerVersion;

/**
 * BR-27 / FR-INV-06: publishes the first disclaimer version so projects and
 * opportunities can be submitted. Runs only while no version exists; staff
 * publish later versions from the dashboard.
 */
class InvestmentDisclaimerSeeder extends Seeder
{
    public function run(): void
    {
        if (DisclaimerVersion::query()->exists()) {
            return;
        }

        DisclaimerVersion::query()->create([
            'version_number' => 1,
            'body_ar' => 'الأرقام والبيانات الواردة مسؤولية ناشرها، ولا تستلم Inside أي أموال عبر التطبيق. تسجيل الاهتمام لا يمثل التزامًا ماليًا.',
            'body_en' => 'All figures and information are the publisher\'s responsibility. INSIDE does not receive any money through the app. Registering interest is not a financial commitment.',
            'published_by' => null,
            'published_at' => now(),
        ]);
    }
}
