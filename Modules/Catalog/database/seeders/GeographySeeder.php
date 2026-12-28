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
 * than guessed at here. Damascus is the exception at region level: the approved
 * picker treats well-known city areas as regions because the governorate has
 * no separate official districts.
 */
class GeographySeeder extends Seeder
{
    /**
     * Governorates with official districts, commonly searched towns, and the
     * approved Damascus picker areas.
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
            'damascus-qassa' => ['ar' => 'القصاع', 'en' => 'Qassa'],
            'damascus-bab-touma' => ['ar' => 'باب توما', 'en' => 'Bab Touma'],
            'damascus-bab-sharqi' => ['ar' => 'باب شرقي', 'en' => 'Bab Sharqi'],
            'damascus-shaghour' => ['ar' => 'الشاغور', 'en' => 'Shaghour'],
            'damascus-amara' => ['ar' => 'العمارة', 'en' => 'Amara'],
            'damascus-sarouja' => ['ar' => 'ساروجة', 'en' => 'Sarouja'],
            'damascus-qaymariyya' => ['ar' => 'القيمرية', 'en' => 'Qaymariyya'],
            'damascus-amin' => ['ar' => 'الأمين', 'en' => 'Amin'],
            'damascus-uqaybah' => ['ar' => 'العقيبة', 'en' => 'Uqaybah'],
            'damascus-qabr-atika' => ['ar' => 'قبر عاتكة', 'en' => 'Qabr Atika'],
            'damascus-mazraa' => ['ar' => 'المزرعة', 'en' => 'Mazraa'],
            'damascus-tijara' => ['ar' => 'التجارة', 'en' => 'Tijara'],
            'damascus-adawi' => ['ar' => 'العدوي', 'en' => 'Adawi'],
            'damascus-jisr-abyad' => ['ar' => 'الجسر الأبيض', 'en' => 'Jisr al-Abyad'],
            'damascus-maysat' => ['ar' => 'الميسات', 'en' => 'Maysat'],
            'damascus-rawda' => ['ar' => 'الروضة', 'en' => 'Rawda'],
            'damascus-halbouni' => ['ar' => 'الحلبوني', 'en' => 'Halbouni'],
            'damascus-dummar-balad' => ['ar' => 'دمر البلد', 'en' => 'Dummar Balad'],
            'damascus-jobar' => ['ar' => 'جوبر', 'en' => 'Jobar'],
            'damascus-masaken-barzeh' => ['ar' => 'مساكن برزة', 'en' => 'Masaken Barzeh'],
            'damascus-ush-wirwir' => ['ar' => 'عش الورور', 'en' => 'Ush al-Wirwir'],
            'damascus-qadam' => ['ar' => 'القدم', 'en' => 'Qadam'],
            'damascus-asali' => ['ar' => 'العسالي', 'en' => 'Asali'],
            'damascus-tadamon' => ['ar' => 'التضامن', 'en' => 'Tadamon'],
            'damascus-hajar-aswad' => ['ar' => 'الحجر الأسود', 'en' => 'Hajar al-Aswad'],
            'damascus-zahira' => ['ar' => 'الزاهرة', 'en' => 'Zahira'],
            'damascus-duwaylaa' => ['ar' => 'الدويلعة', 'en' => 'Duwaylaa'],
            'damascus-nahr-isha' => ['ar' => 'نهر عيشة', 'en' => 'Nahr Isheh'],
            'damascus-yarmouk' => ['ar' => 'اليرموك', 'en' => 'Yarmouk'],
            'damascus-rabwah' => ['ar' => 'الربوة', 'en' => 'Rabwah'],
            'damascus-qusour' => ['ar' => 'القصور', 'en' => 'Qusour'],
            'damascus-sheikh-muhiddin' => ['ar' => 'الشيخ محي الدين', 'en' => 'Sheikh Muhiddin'],
            'damascus-faihaa' => ['ar' => 'الفيحاء', 'en' => 'Faihaa'],
            'damascus-bab-musalla' => ['ar' => 'باب مصلى', 'en' => 'Bab Musalla'],
            'damascus-mujtahid' => ['ar' => 'المجتهد', 'en' => 'Mujtahid'],
        ]],
        'rural-damascus' => ['ar' => 'ريف دمشق', 'en' => 'Rural Damascus', 'districts' => [
            'rural-damascus-markaz' => ['ar' => 'مركز ريف دمشق', 'en' => 'Markaz Rif Dimashq'],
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
            'rural-damascus-qutayfah' => ['ar' => 'القطيفة', 'en' => 'Qutayfah'],
            'rural-damascus-kiswah' => ['ar' => 'الكسوة', 'en' => 'Kiswah'],
            'rural-damascus-babbila' => ['ar' => 'ببيلا', 'en' => 'Babbila'],
            'rural-damascus-malihah' => ['ar' => 'المليحة', 'en' => 'Malihah'],
            'rural-damascus-kafr-batna' => ['ar' => 'كفربطنا', 'en' => 'Kafr Batna'],
            'rural-damascus-arbin' => ['ar' => 'عربين', 'en' => 'Arbin'],
            'rural-damascus-dumayr' => ['ar' => 'الضمير', 'en' => 'Dumayr'],
            'rural-damascus-nashabiyah' => ['ar' => 'النشابية', 'en' => 'Nashabiyah'],
            'rural-damascus-ghizlaniyah' => ['ar' => 'الغزلانية', 'en' => 'Ghizlaniyah'],
            'rural-damascus-harran-awamid' => ['ar' => 'حران العواميد', 'en' => 'Harran al-Awamid'],
            'rural-damascus-deir-atiyah' => ['ar' => 'دير عطية', 'en' => 'Deir Atiyah'],
            'rural-damascus-qara' => ['ar' => 'قارة', 'en' => 'Qara'],
            'rural-damascus-beit-jen' => ['ar' => 'بيت جن', 'en' => 'Beit Jen'],
            'rural-damascus-sasa' => ['ar' => 'سعسع', 'en' => 'Saasa'],
            'rural-damascus-dimas' => ['ar' => 'الديماس', 'en' => 'Dimas'],
            'rural-damascus-ain-fijah' => ['ar' => 'عين الفيجة', 'en' => 'Ain al-Fijah'],
            'rural-damascus-jayroud' => ['ar' => 'جيرود', 'en' => 'Jayroud'],
            'rural-damascus-maaloula' => ['ar' => 'معلولا', 'en' => 'Maaloula'],
            'rural-damascus-ruhaybah' => ['ar' => 'الرحيبة', 'en' => 'Ruhaybah'],
            'rural-damascus-saidnaya' => ['ar' => 'صيدنايا', 'en' => 'Saidnaya'],
            'rural-damascus-rankous' => ['ar' => 'رنكوس', 'en' => 'Rankous'],
            'rural-damascus-assal-ward' => ['ar' => 'عسال الورد', 'en' => 'Assal al-Ward'],
            'rural-damascus-madaya' => ['ar' => 'مضايا', 'en' => 'Madaya'],
            'rural-damascus-serghaya' => ['ar' => 'سرغايا', 'en' => 'Serghaya'],
            'rural-damascus-muadamiyat' => ['ar' => 'معضمية الشام', 'en' => 'Muadamiyat al-Sham'],
            'rural-damascus-hamah' => ['ar' => 'الهامة', 'en' => 'Hamah'],
            'rural-damascus-artouz' => ['ar' => 'عرطوز', 'en' => 'Artouz'],
            'rural-damascus-jdaydet-artouz' => ['ar' => 'جديدة عرطوز', 'en' => 'Jdaydet Artouz'],
        ]],
        'aleppo' => ['ar' => 'حلب', 'en' => 'Aleppo', 'districts' => [
            'aleppo-city' => ['ar' => 'مدينة حلب', 'en' => 'Aleppo City'],
            'aleppo-mount-simeon' => ['ar' => 'جبل سمعان', 'en' => 'Mount Simeon'],
            'aleppo-azaz' => ['ar' => 'أعزاز', 'en' => 'Azaz'],
            'aleppo-bab' => ['ar' => 'الباب', 'en' => 'Al-Bab'],
            'aleppo-manbij' => ['ar' => 'منبج', 'en' => 'Manbij'],
            'aleppo-afrin' => ['ar' => 'عفرين', 'en' => 'Afrin'],
            'aleppo-safira' => ['ar' => 'السفيرة', 'en' => 'Safira'],
            'aleppo-jarabulus' => ['ar' => 'جرابلس', 'en' => 'Jarabulus'],
            'aleppo-atarib' => ['ar' => 'الأتارب', 'en' => 'Atarib'],
            'aleppo-ayn-arab' => ['ar' => 'عين العرب', 'en' => 'Ayn al-Arab'],
            'aleppo-deir-hafir' => ['ar' => 'دير حافر', 'en' => 'Deir Hafir'],
            'aleppo-tell-daman' => ['ar' => 'تل الضمان', 'en' => 'Tell Daman'],
            'aleppo-haritan' => ['ar' => 'حريتان', 'en' => 'Haritan'],
            'aleppo-darat-izza' => ['ar' => 'دارة عزة', 'en' => 'Darat Izza'],
            'aleppo-zirbah' => ['ar' => 'الزربة', 'en' => 'Zirbah'],
            'aleppo-hadher' => ['ar' => 'الحاضر', 'en' => 'Hadher'],
            'aleppo-jindires' => ['ar' => 'جنديرس', 'en' => 'Jindires'],
            'aleppo-rajo' => ['ar' => 'راجو', 'en' => 'Rajo'],
            'aleppo-bulbul' => ['ar' => 'بلبل', 'en' => 'Bulbul'],
            'aleppo-nubl' => ['ar' => 'نبل', 'en' => 'Nubl'],
            'aleppo-tell-rifaat' => ['ar' => 'تل رفعت', 'en' => 'Tell Rifaat'],
            'aleppo-mare' => ['ar' => 'مارع', 'en' => 'Mare'],
            'aleppo-maskanah' => ['ar' => 'مسكنة', 'en' => 'Maskanah'],
            'aleppo-khanasir' => ['ar' => 'خناصر', 'en' => 'Khanasir'],
        ]],
        'homs' => ['ar' => 'حمص', 'en' => 'Homs', 'districts' => [
            'homs-city' => ['ar' => 'مدينة حمص', 'en' => 'Homs City'],
            'homs-rastan' => ['ar' => 'الرستن', 'en' => 'Rastan'],
            'homs-talkalakh' => ['ar' => 'تلكلخ', 'en' => 'Talkalakh'],
            'homs-qusayr' => ['ar' => 'القصير', 'en' => 'Qusayr'],
            'homs-palmyra' => ['ar' => 'تدمر', 'en' => 'Palmyra'],
            'homs-mukharram' => ['ar' => 'المخرم', 'en' => 'Mukharram'],
            'homs-taldou' => ['ar' => 'تلدو', 'en' => 'Taldou'],
            'homs-talbiseh' => ['ar' => 'تلبيسة', 'en' => 'Talbiseh'],
            'homs-qaryatayn' => ['ar' => 'القريتين', 'en' => 'Qaryatayn'],
            'homs-sukhnah' => ['ar' => 'السخنة', 'en' => 'Sukhnah'],
            'homs-hisya' => ['ar' => 'حسياء', 'en' => 'Hisya'],
            'homs-mahin' => ['ar' => 'مهين', 'en' => 'Mahin'],
            'homs-shin' => ['ar' => 'شين', 'en' => 'Shin'],
            'homs-kafr-laha' => ['ar' => 'كفرلاها', 'en' => 'Kafr Laha'],
        ]],
        'hama' => ['ar' => 'حماة', 'en' => 'Hama', 'districts' => [
            'hama-city' => ['ar' => 'مدينة حماة', 'en' => 'Hama City'],
            'hama-salamiyah' => ['ar' => 'السلمية', 'en' => 'Salamiyah'],
            'hama-masyaf' => ['ar' => 'مصياف', 'en' => 'Masyaf'],
            'hama-suqaylabiyah' => ['ar' => 'السقيلبية', 'en' => 'Suqaylabiyah'],
            'hama-mahardah' => ['ar' => 'محردة', 'en' => 'Mahardah'],
            'hama-salhab' => ['ar' => 'سلحب', 'en' => 'Salhab'],
            'hama-suran' => ['ar' => 'صوران', 'en' => 'Suran'],
            'hama-kafr-zita' => ['ar' => 'كفرزيتا', 'en' => 'Kafr Zita'],
            'hama-qalaat-madiq' => ['ar' => 'قلعة المضيق', 'en' => 'Qalaat al-Madiq'],
            'hama-wadi-uyun' => ['ar' => 'وادي العيون', 'en' => 'Wadi al-Uyun'],
            'hama-karnaz' => ['ar' => 'كرناز', 'en' => 'Karnaz'],
        ]],
        'latakia' => ['ar' => 'اللاذقية', 'en' => 'Latakia', 'districts' => [
            'latakia-city' => ['ar' => 'مدينة اللاذقية', 'en' => 'Latakia City'],
            'latakia-jableh' => ['ar' => 'جبلة', 'en' => 'Jableh'],
            'latakia-haffah' => ['ar' => 'الحفة', 'en' => 'Haffah'],
            'latakia-qardaha' => ['ar' => 'القرداحة', 'en' => 'Qardaha'],
            'latakia-kessab' => ['ar' => 'كسب', 'en' => 'Kessab'],
            'latakia-slinfah' => ['ar' => 'صلنفة', 'en' => 'Slinfah'],
            'latakia-rabia' => ['ar' => 'ربيعة', 'en' => 'Rabia'],
            'latakia-qastal-maaf' => ['ar' => 'قسطل معاف', 'en' => 'Qastal Maaf'],
            'latakia-beit-yashout' => ['ar' => 'بيت ياشوط', 'en' => 'Beit Yashout'],
            'latakia-ayn-sharqiyah' => ['ar' => 'عين الشرقية', 'en' => 'Ayn al-Sharqiyah'],
        ]],
        'tartus' => ['ar' => 'طرطوس', 'en' => 'Tartus', 'districts' => [
            'tartus-city' => ['ar' => 'مدينة طرطوس', 'en' => 'Tartus City'],
            'tartus-banias' => ['ar' => 'بانياس', 'en' => 'Banias'],
            'tartus-safita' => ['ar' => 'صافيتا', 'en' => 'Safita'],
            'tartus-dreikish' => ['ar' => 'دريكيش', 'en' => 'Dreikish'],
            'tartus-sheikh-badr' => ['ar' => 'الشيخ بدر', 'en' => 'Sheikh Badr'],
            'tartus-qadmus' => ['ar' => 'القدموس', 'en' => 'Qadmus'],
            'tartus-arwad' => ['ar' => 'أرواد', 'en' => 'Arwad'],
            'tartus-hamidiyah' => ['ar' => 'الحميدية', 'en' => 'Hamidiyah'],
            'tartus-mashta-helu' => ['ar' => 'مشتى الحلو', 'en' => 'Mashta al-Helu'],
        ]],
        'idlib' => ['ar' => 'إدلب', 'en' => 'Idlib', 'districts' => [
            'idlib-city' => ['ar' => 'مدينة إدلب', 'en' => 'Idlib City'],
            'idlib-maarrat-alnuman' => ['ar' => 'معرة النعمان', 'en' => 'Maarrat al-Numan'],
            'idlib-jisr-alshughur' => ['ar' => 'جسر الشغور', 'en' => 'Jisr al-Shughur'],
            'idlib-harem' => ['ar' => 'حارم', 'en' => 'Harem'],
            'idlib-arihah' => ['ar' => 'أريحا', 'en' => 'Arihah'],
            'idlib-khan-shaykhun' => ['ar' => 'خان شيخون', 'en' => 'Khan Shaykhun'],
            'idlib-saraqib' => ['ar' => 'سراقب', 'en' => 'Saraqib'],
            'idlib-maarat-misrin' => ['ar' => 'معرة مصرين', 'en' => 'Maarrat Misrin'],
            'idlib-binnish' => ['ar' => 'بنش', 'en' => 'Binnish'],
            'idlib-salqin' => ['ar' => 'سلقين', 'en' => 'Salqin'],
            'idlib-dana' => ['ar' => 'الدانا', 'en' => 'Dana'],
            'idlib-kafr-nabl' => ['ar' => 'كفرنبل', 'en' => 'Kafr Nabl'],
            'idlib-darkush' => ['ar' => 'دركوش', 'en' => 'Darkush'],
        ]],
        'daraa' => ['ar' => 'درعا', 'en' => 'Daraa', 'districts' => [
            'daraa-city' => ['ar' => 'مدينة درعا', 'en' => 'Daraa City'],
            'daraa-izraa' => ['ar' => 'إزرع', 'en' => 'Izraa'],
            'daraa-sanamayn' => ['ar' => 'الصنمين', 'en' => 'Sanamayn'],
            'daraa-nawa' => ['ar' => 'نوى', 'en' => 'Nawa'],
            'daraa-busra' => ['ar' => 'بصرى الشام', 'en' => 'Busra al-Sham'],
            'daraa-jasim' => ['ar' => 'جاسم', 'en' => 'Jasim'],
            'daraa-dael' => ['ar' => 'داعل', 'en' => 'Dael'],
            'daraa-hirak' => ['ar' => 'الحراك', 'en' => 'Hirak'],
            'daraa-sheikh-maskin' => ['ar' => 'الشيخ مسكين', 'en' => 'Sheikh Maskin'],
            'daraa-tafsil' => ['ar' => 'طفس', 'en' => 'Tafas'],
            'daraa-muzayrib' => ['ar' => 'المزيريب', 'en' => 'Muzayrib'],
        ]],
        'suwayda' => ['ar' => 'السويداء', 'en' => 'As-Suwayda', 'districts' => [
            'suwayda-city' => ['ar' => 'مدينة السويداء', 'en' => 'As-Suwayda City'],
            'suwayda-shahba' => ['ar' => 'شهبا', 'en' => 'Shahba'],
            'suwayda-salkhad' => ['ar' => 'صلخد', 'en' => 'Salkhad'],
            'suwayda-mazraa' => ['ar' => 'المزرعة', 'en' => 'Mazraa'],
            'suwayda-qurayya' => ['ar' => 'القريا', 'en' => 'Qurayya'],
            'suwayda-shaqqa' => ['ar' => 'شقا', 'en' => 'Shaqqa'],
        ]],
        'quneitra' => ['ar' => 'القنيطرة', 'en' => 'Quneitra', 'districts' => [
            'quneitra-city' => ['ar' => 'مدينة القنيطرة', 'en' => 'Quneitra City'],
            'quneitra-fiq' => ['ar' => 'فيق', 'en' => 'Fiq'],
            'quneitra-khan-arnabah' => ['ar' => 'خان أرنبة', 'en' => 'Khan Arnabah'],
            'quneitra-masadeh' => ['ar' => 'مسعدة', 'en' => 'Masadeh'],
        ]],
        'deir-ezzor' => ['ar' => 'دير الزور', 'en' => 'Deir ez-Zor', 'districts' => [
            'deir-ezzor-city' => ['ar' => 'مدينة دير الزور', 'en' => 'Deir ez-Zor City'],
            'deir-ezzor-mayadin' => ['ar' => 'الميادين', 'en' => 'Mayadin'],
            'deir-ezzor-bukamal' => ['ar' => 'البوكمال', 'en' => 'Abu Kamal'],
            'deir-ezzor-busayrah' => ['ar' => 'البصيرة', 'en' => 'Busayrah'],
            'deir-ezzor-kasrah' => ['ar' => 'الكسرة', 'en' => 'Kasrah'],
            'deir-ezzor-muhasan' => ['ar' => 'محكان', 'en' => 'Muhasan'],
            'deir-ezzor-tabni' => ['ar' => 'التبني', 'en' => 'Tabni'],
            'deir-ezzor-hajin' => ['ar' => 'هجين', 'en' => 'Hajin'],
            'deir-ezzor-asharah' => ['ar' => 'العشارة', 'en' => 'Asharah'],
        ]],
        'raqqa' => ['ar' => 'الرقة', 'en' => 'Raqqa', 'districts' => [
            'raqqa-city' => ['ar' => 'مدينة الرقة', 'en' => 'Raqqa City'],
            'raqqa-tabqa' => ['ar' => 'الطبقة', 'en' => 'Tabqa'],
            'raqqa-tell-abyad' => ['ar' => 'تل أبيض', 'en' => 'Tell Abyad'],
            'raqqa-ayn-issa' => ['ar' => 'عين عيسى', 'en' => 'Ayn Issa'],
            'raqqa-karama' => ['ar' => 'الكرامة', 'en' => 'Karama'],
            'raqqa-sabkhah' => ['ar' => 'السبخة', 'en' => 'Sabkhah'],
            'raqqa-mansurah' => ['ar' => 'المنصورة', 'en' => 'Mansurah'],
        ]],
        'hasakah' => ['ar' => 'الحسكة', 'en' => 'Al-Hasakah', 'districts' => [
            'hasakah-city' => ['ar' => 'مدينة الحسكة', 'en' => 'Al-Hasakah City'],
            'hasakah-qamishli' => ['ar' => 'القامشلي', 'en' => 'Qamishli'],
            'hasakah-ras-alayn' => ['ar' => 'رأس العين', 'en' => 'Ras al-Ayn'],
            'hasakah-malikiyah' => ['ar' => 'المالكية', 'en' => 'Malikiyah'],
            'hasakah-shaddadah' => ['ar' => 'الشدادي', 'en' => 'Shaddadah'],
            'hasakah-amuda' => ['ar' => 'عامودا', 'en' => 'Amuda'],
            'hasakah-darbasiyah' => ['ar' => 'الدرباسية', 'en' => 'Darbasiyah'],
            'hasakah-tell-tamer' => ['ar' => 'تل تمر', 'en' => 'Tell Tamer'],
            'hasakah-yaarubiyah' => ['ar' => 'اليعربية', 'en' => 'Yaarubiyah'],
            'hasakah-qamishli-qahtaniyah' => ['ar' => 'القحطانية', 'en' => 'Qahtaniyah'],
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
