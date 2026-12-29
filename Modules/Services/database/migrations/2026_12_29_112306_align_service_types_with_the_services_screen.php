<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * «الخدمات المضافة» (Figma 1:6440): the wording and the two prices the
 * approved screen shows. A field changes only while it still holds what the
 * first seed wrote (or is empty), so the dashboard's wording and prices stay.
 */
return new class extends Migration
{
    /** @var array<string, array{name_ar: string, name_en: string, description_ar: string, description_en: string}> */
    private const FIRST_SEED = [
        'social_media_marketing' => ['name_ar' => 'تسويق العقار على السوشال ميديا', 'name_en' => 'Social media property marketing', 'description_ar' => 'ترويج عقارك عبر حسابات التواصل الاجتماعي.', 'description_en' => 'Promotion of your property on social media accounts.'],
        'inspection' => ['name_ar' => 'كشف ومعاينة', 'name_en' => 'Inspection and viewing', 'description_ar' => 'كشف ومعاينة ميدانية للعقار.', 'description_en' => 'On-site inspection and viewing of the property.'],
        'legal_consultation' => ['name_ar' => 'استشارة قانونية', 'name_en' => 'Legal consultation', 'description_ar' => 'استشارة قانونية حول العقار أو المعاملة.', 'description_en' => 'Legal advice about a property or a transaction.'],
        'professional_photography' => ['name_ar' => 'تصوير احترافي', 'name_en' => 'Professional photography', 'description_ar' => 'تصوير احترافي للعقار.', 'description_en' => 'Professional photography of the property.'],
    ];

    /** @var array<string, array{name_ar: string, name_en: string, description_ar: string, description_en: string, price: string|null}> */
    private const SCREEN = [
        'social_media_marketing' => ['name_ar' => 'تسويق السوشال', 'name_en' => 'Social media marketing', 'description_ar' => 'نشر عقارك على حسابات Inside مع تصميم منشور احترافي.', 'description_en' => 'Your property posted on INSIDE accounts with a professionally designed post.', 'price' => null],
        'inspection' => ['name_ar' => 'كشف ومعاينة', 'name_en' => 'Inspection and viewing', 'description_ar' => 'زيارة مهندس للكشف على العقار وتقرير حالة مختصر.', 'description_en' => 'An engineer visits the property and writes a short condition report.', 'price' => '25.0000'],
        'legal_consultation' => ['name_ar' => 'استشارة قانونية', 'name_en' => 'Legal consultation', 'description_ar' => 'مراجعة الوضع القانوني والعقود قبل البيع أو الشراء.', 'description_en' => 'A review of the legal status and contracts before buying or selling.', 'price' => null],
        'professional_photography' => ['name_ar' => 'تصوير احترافي', 'name_en' => 'Professional photography', 'description_ar' => 'جلسة تصوير للعقار مع معالجة الصور خلال 48 ساعة.', 'description_en' => 'A photo session of the property, with edited photos within 48 hours.', 'price' => '25.0000'],
    ];

    public function up(): void
    {
        foreach (self::SCREEN as $code => $screen) {
            $row = DB::table('service_types')->where('code', $code)->first();
            if ($row === null) {
                continue;
            }

            $changes = [];
            foreach (['name_ar', 'name_en', 'description_ar', 'description_en'] as $field) {
                $current = $row->{$field};
                if ($current === null || $current === '' || $current === self::FIRST_SEED[$code][$field]) {
                    $changes[$field] = $screen[$field];
                }
            }
            // «يحدد عند التواصل» stays without a price; only an unset price takes the screen's.
            if ($screen['price'] !== null && $row->price_amount === null) {
                $changes += ['price_amount' => $screen['price'], 'price_currency' => 'USD'];
            }

            if ($changes !== []) {
                DB::table('service_types')->where('code', $code)->update($changes + ['updated_at' => now()]);
            }
        }
    }

    public function down(): void
    {
        // Wording and prices are the administrator's from here on.
    }
};
