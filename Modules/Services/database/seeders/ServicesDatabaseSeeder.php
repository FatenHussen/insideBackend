<?php

namespace Modules\Services\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Services\Infrastructure\Persistence\Models\ServiceType;

/**
 * The four D1 value-added services (FR-SRV-01, UC-16 step 2) as reference
 * data. They remain administrator-managed: prices are not seeded, so none is
 * shown until the dashboard sets one (AC-3).
 *
 * Idempotent on the stable code. An existing entry is left untouched, so the
 * administrator's wording, price, order and deactivation survive a re-run.
 */
class ServicesDatabaseSeeder extends Seeder
{
    /** @var array<string, array{name_ar: string, name_en: string, description_ar: string, description_en: string}> */
    private const SERVICES = [
        'social_media_marketing' => [
            'name_ar' => 'تسويق العقار على السوشال ميديا',
            'name_en' => 'Social media property marketing',
            'description_ar' => 'ترويج عقارك عبر حسابات التواصل الاجتماعي.',
            'description_en' => 'Promotion of your property on social media accounts.',
        ],
        'inspection' => [
            'name_ar' => 'كشف ومعاينة',
            'name_en' => 'Inspection and viewing',
            'description_ar' => 'كشف ومعاينة ميدانية للعقار.',
            'description_en' => 'On-site inspection and viewing of the property.',
        ],
        'legal_consultation' => [
            'name_ar' => 'استشارة قانونية',
            'name_en' => 'Legal consultation',
            'description_ar' => 'استشارة قانونية حول العقار أو المعاملة.',
            'description_en' => 'Legal advice about a property or a transaction.',
        ],
        'professional_photography' => [
            'name_ar' => 'تصوير احترافي',
            'name_en' => 'Professional photography',
            'description_ar' => 'تصوير احترافي للعقار.',
            'description_en' => 'Professional photography of the property.',
        ],
    ];

    public function run(): void
    {
        $order = 0;

        foreach (self::SERVICES as $code => $service) {
            $order += 10;
            ServiceType::query()->firstOrCreate(['code' => $code], $service + ['is_active' => true, 'display_order' => $order]);
        }
    }
}
