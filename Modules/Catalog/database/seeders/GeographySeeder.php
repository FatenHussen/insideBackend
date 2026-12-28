<?php

namespace Modules\Catalog\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Catalog\Infrastructure\Persistence\Models\Region;

/**
 * Syrian administrative geography as the two-level hierarchy the search screen
 * uses: a governorate ("المحافظة") and a region within it ("المنطقة").
 *
 * This is genuine reference data, not sample content. The seeder is idempotent:
 * entries are matched on their stable code, so re-running it updates names and
 * ordering without duplicating rows or reactivating anything an administrator
 * deliberately deactivated.
 *
 * Neighborhoods are deliberately not seeded. They are numerous, locally
 * specific and better curated by administrators through the catalog endpoints
 * than guessed at here.
 */
class GeographySeeder extends Seeder
{
    /**
     * Governorates with the districts commonly used for property search.
     *
     * @var array<string, array{ar: string, en: string, districts: array<string, array{ar: string, en: string}>}>
     */
    private const GOVERNORATES = [
        'damascus' => ['ar' => 'دمشق', 'en' => 'Damascus', 'districts' => [
            'damascus-old-city' => ['ar' => 'دمشق القديمة', 'en' => 'Old Damascus'],
            'damascus-mazzeh' => ['ar' => 'المزة', 'en' => 'Mazzeh'],
            'damascus-malki' => ['ar' => 'المالكي', 'en' => 'Malki'],
            'damascus-abu-rummaneh' => ['ar' => 'أبو رمانة', 'en' => 'Abu Rummaneh'],
            'damascus-shaalan' => ['ar' => 'الشعلان', 'en' => 'Shaalan'],
            'damascus-baramkeh' => ['ar' => 'البرامكة', 'en' => 'Baramkeh'],
            'damascus-midan' => ['ar' => 'الميدان', 'en' => 'Midan'],
            'damascus-qanawat' => ['ar' => 'القنوات', 'en' => 'Qanawat'],
            'damascus-salhiyeh' => ['ar' => 'الصالحية', 'en' => 'Salhiyeh'],
            'damascus-rukn-eddin' => ['ar' => 'ركن الدين', 'en' => 'Rukn al-Din'],
            'damascus-qaboun' => ['ar' => 'القابون', 'en' => 'Qaboun'],
            'damascus-barzeh' => ['ar' => 'برزة', 'en' => 'Barzeh'],
            'damascus-kafr-souseh' => ['ar' => 'كفرسوسة', 'en' => 'Kafr Souseh'],
            'damascus-dummar' => ['ar' => 'مشروع دمر', 'en' => 'Dummar Project'],
            'damascus-muhajireen' => ['ar' => 'المهاجرين', 'en' => 'Muhajireen'],
        ]],
        'rural-damascus' => ['ar' => 'ريف دمشق', 'en' => 'Rural Damascus', 'districts' => [
            'rural-damascus-douma' => ['ar' => 'دوما', 'en' => 'Douma'],
            'rural-damascus-harasta' => ['ar' => 'حرستا', 'en' => 'Harasta'],
            'rural-damascus-darayya' => ['ar' => 'داريا', 'en' => 'Darayya'],
            'rural-damascus-qudsaya' => ['ar' => 'قدسيا', 'en' => 'Qudsaya'],
            'rural-damascus-jaramana' => ['ar' => 'جرمانا', 'en' => 'Jaramana'],
            'rural-damascus-sahnaya' => ['ar' => 'صحنايا', 'en' => 'Sahnaya'],
            'rural-damascus-yabroud' => ['ar' => 'يبرود', 'en' => 'Yabroud'],
            'rural-damascus-zabadani' => ['ar' => 'الزبداني', 'en' => 'Zabadani'],
            'rural-damascus-tell' => ['ar' => 'التل', 'en' => 'Tell'],
            'rural-damascus-qatana' => ['ar' => 'قطنا', 'en' => 'Qatana'],
            'rural-damascus-nabk' => ['ar' => 'النبك', 'en' => 'Nabk'],
        ]],
        'aleppo' => ['ar' => 'حلب', 'en' => 'Aleppo', 'districts' => [
            'aleppo-city' => ['ar' => 'مدينة حلب', 'en' => 'Aleppo City'],
            'aleppo-azaz' => ['ar' => 'أعزاز', 'en' => 'Azaz'],
            'aleppo-bab' => ['ar' => 'الباب', 'en' => 'Al-Bab'],
            'aleppo-manbij' => ['ar' => 'منبج', 'en' => 'Manbij'],
            'aleppo-afrin' => ['ar' => 'عفرين', 'en' => 'Afrin'],
            'aleppo-safira' => ['ar' => 'السفيرة', 'en' => 'Safira'],
            'aleppo-jarabulus' => ['ar' => 'جرابلس', 'en' => 'Jarabulus'],
        ]],
        'homs' => ['ar' => 'حمص', 'en' => 'Homs', 'districts' => [
            'homs-city' => ['ar' => 'مدينة حمص', 'en' => 'Homs City'],
            'homs-rastan' => ['ar' => 'الرستن', 'en' => 'Rastan'],
            'homs-talkalakh' => ['ar' => 'تلكلخ', 'en' => 'Talkalakh'],
            'homs-qusayr' => ['ar' => 'القصير', 'en' => 'Qusayr'],
            'homs-palmyra' => ['ar' => 'تدمر', 'en' => 'Palmyra'],
        ]],
        'hama' => ['ar' => 'حماة', 'en' => 'Hama', 'districts' => [
            'hama-city' => ['ar' => 'مدينة حماة', 'en' => 'Hama City'],
            'hama-salamiyah' => ['ar' => 'السلمية', 'en' => 'Salamiyah'],
            'hama-masyaf' => ['ar' => 'مصياف', 'en' => 'Masyaf'],
            'hama-suqaylabiyah' => ['ar' => 'السقيلبية', 'en' => 'Suqaylabiyah'],
        ]],
        'latakia' => ['ar' => 'اللاذقية', 'en' => 'Latakia', 'districts' => [
            'latakia-city' => ['ar' => 'مدينة اللاذقية', 'en' => 'Latakia City'],
            'latakia-jableh' => ['ar' => 'جبلة', 'en' => 'Jableh'],
            'latakia-haffah' => ['ar' => 'الحفة', 'en' => 'Haffah'],
            'latakia-qardaha' => ['ar' => 'القرداحة', 'en' => 'Qardaha'],
        ]],
        'tartus' => ['ar' => 'طرطوس', 'en' => 'Tartus', 'districts' => [
            'tartus-city' => ['ar' => 'مدينة طرطوس', 'en' => 'Tartus City'],
            'tartus-banias' => ['ar' => 'بانياس', 'en' => 'Banias'],
            'tartus-safita' => ['ar' => 'صافيتا', 'en' => 'Safita'],
            'tartus-dreikish' => ['ar' => 'دريكيش', 'en' => 'Dreikish'],
        ]],
        'idlib' => ['ar' => 'إدلب', 'en' => 'Idlib', 'districts' => [
            'idlib-city' => ['ar' => 'مدينة إدلب', 'en' => 'Idlib City'],
            'idlib-maarrat-alnuman' => ['ar' => 'معرة النعمان', 'en' => 'Maarrat al-Numan'],
            'idlib-jisr-alshughur' => ['ar' => 'جسر الشغور', 'en' => 'Jisr al-Shughur'],
            'idlib-harem' => ['ar' => 'حارم', 'en' => 'Harem'],
        ]],
        'daraa' => ['ar' => 'درعا', 'en' => 'Daraa', 'districts' => [
            'daraa-city' => ['ar' => 'مدينة درعا', 'en' => 'Daraa City'],
            'daraa-izraa' => ['ar' => 'إزرع', 'en' => 'Izraa'],
            'daraa-sanamayn' => ['ar' => 'الصنمين', 'en' => 'Sanamayn'],
        ]],
        'suwayda' => ['ar' => 'السويداء', 'en' => 'As-Suwayda', 'districts' => [
            'suwayda-city' => ['ar' => 'مدينة السويداء', 'en' => 'As-Suwayda City'],
            'suwayda-shahba' => ['ar' => 'شهبا', 'en' => 'Shahba'],
            'suwayda-salkhad' => ['ar' => 'صلخد', 'en' => 'Salkhad'],
        ]],
        'quneitra' => ['ar' => 'القنيطرة', 'en' => 'Quneitra', 'districts' => [
            'quneitra-city' => ['ar' => 'مدينة القنيطرة', 'en' => 'Quneitra City'],
            'quneitra-fiq' => ['ar' => 'فيق', 'en' => 'Fiq'],
        ]],
        'deir-ezzor' => ['ar' => 'دير الزور', 'en' => 'Deir ez-Zor', 'districts' => [
            'deir-ezzor-city' => ['ar' => 'مدينة دير الزور', 'en' => 'Deir ez-Zor City'],
            'deir-ezzor-mayadin' => ['ar' => 'الميادين', 'en' => 'Mayadin'],
            'deir-ezzor-bukamal' => ['ar' => 'البوكمال', 'en' => 'Abu Kamal'],
        ]],
        'raqqa' => ['ar' => 'الرقة', 'en' => 'Raqqa', 'districts' => [
            'raqqa-city' => ['ar' => 'مدينة الرقة', 'en' => 'Raqqa City'],
            'raqqa-tabqa' => ['ar' => 'الطبقة', 'en' => 'Tabqa'],
            'raqqa-tell-abyad' => ['ar' => 'تل أبيض', 'en' => 'Tell Abyad'],
        ]],
        'hasakah' => ['ar' => 'الحسكة', 'en' => 'Al-Hasakah', 'districts' => [
            'hasakah-city' => ['ar' => 'مدينة الحسكة', 'en' => 'Al-Hasakah City'],
            'hasakah-qamishli' => ['ar' => 'القامشلي', 'en' => 'Qamishli'],
            'hasakah-ras-alayn' => ['ar' => 'رأس العين', 'en' => 'Ras al-Ayn'],
            'hasakah-malikiyah' => ['ar' => 'المالكية', 'en' => 'Malikiyah'],
        ]],
    ];

    public function run(): void
    {
        $governorateOrder = 0;

        foreach (self::GOVERNORATES as $code => $governorate) {
            $governorateOrder += 10;
            $parent = $this->upsertRegion($code, $governorate['ar'], $governorate['en'], 'governorate', $governorateOrder, null);

            $districtOrder = 0;
            foreach ($governorate['districts'] as $districtCode => $district) {
                $districtOrder += 10;
                $this->upsertRegion($districtCode, $district['ar'], $district['en'], 'region', $districtOrder, $parent->id);
            }
        }
    }

    /**
     * Matches on the stable code so a re-run updates rather than duplicates.
     * is_active is set only when the row is created, leaving a deliberate
     * administrative deactivation untouched.
     */
    private function upsertRegion(string $code, string $nameAr, string $nameEn, string $kind, int $displayOrder, ?string $parentId): Region
    {
        $region = Region::query()->where('code', $code)->first();

        if ($region instanceof Region) {
            $region->forceFill([
                'name_ar' => $nameAr, 'name_en' => $nameEn, 'kind' => $kind,
                'display_order' => $displayOrder, 'parent_id' => $parentId,
            ])->save();

            return $region;
        }

        $region = new Region;
        $region->forceFill([
            'code' => $code, 'name_ar' => $nameAr, 'name_en' => $nameEn, 'kind' => $kind,
            'display_order' => $displayOrder, 'parent_id' => $parentId, 'is_active' => true,
        ]);
        $region->save();

        return $region;
    }
}
