<?php

namespace Modules\Services\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Services\Infrastructure\Persistence\Models\ServiceType;

/**
 * The four D1 value-added services (FR-SRV-01, UC-16 step 2) as reference
 * data, worded and priced as the approved services screen shows them
 * (Figma 1:6440). A service without a price reads «يحدد عند التواصل».
 *
 * Idempotent on the stable code. An existing entry is left untouched, so the
 * administrator's wording, price, order and deactivation survive a re-run.
 */
class ServicesDatabaseSeeder extends Seeder
{
    /** @var array<string, array{name_ar: string, name_en: string, description_ar: string, description_en: string, price_amount: string|null}> */
    private const SERVICES = [
        'social_media_marketing' => [
            'name_ar' => 'تسويق السوشال',
            'name_en' => 'Social media marketing',
            'description_ar' => 'نشر عقارك على حسابات Inside مع تصميم منشور احترافي.',
            'description_en' => 'Your property posted on INSIDE accounts with a professionally designed post.',
            'price_amount' => null,
        ],
        'inspection' => [
            'name_ar' => 'كشف ومعاينة',
            'name_en' => 'Inspection and viewing',
            'description_ar' => 'زيارة مهندس للكشف على العقار وتقرير حالة مختصر.',
            'description_en' => 'An engineer visits the property and writes a short condition report.',
            'price_amount' => '25.0000',
        ],
        'legal_consultation' => [
            'name_ar' => 'استشارة قانونية',
            'name_en' => 'Legal consultation',
            'description_ar' => 'مراجعة الوضع القانوني والعقود قبل البيع أو الشراء.',
            'description_en' => 'A review of the legal status and contracts before buying or selling.',
            'price_amount' => null,
        ],
        'professional_photography' => [
            'name_ar' => 'تصوير احترافي',
            'name_en' => 'Professional photography',
            'description_ar' => 'جلسة تصوير للعقار مع معالجة الصور خلال 48 ساعة.',
            'description_en' => 'A photo session of the property, with edited photos within 48 hours.',
            'price_amount' => '25.0000',
        ],
    ];

    public function run(): void
    {
        $order = 0;

        foreach (self::SERVICES as $code => $service) {
            $order += 10;
            ServiceType::query()->firstOrCreate(['code' => $code], $service + [
                'price_currency' => $service['price_amount'] === null ? null : 'USD',
                'is_active' => true,
                'display_order' => $order,
            ]);
        }
    }
}
