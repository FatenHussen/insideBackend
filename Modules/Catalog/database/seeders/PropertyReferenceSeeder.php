<?php

namespace Modules\Catalog\Database\Seeders;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Seeder;
use Modules\Catalog\Infrastructure\Persistence\Models\PropertyPurpose;
use Modules\Catalog\Infrastructure\Persistence\Models\PropertyType;

/**
 * Property types and purposes as reference data. Both remain administrator-
 * managed dynamic catalogs (NFR-MNT-01): this seeds the starting set the
 * interface shows, it does not turn either into a fixed enum.
 *
 * Idempotent on the stable code, and is_active is set only at creation so a
 * deliberate deactivation survives a re-run.
 */
class PropertyReferenceSeeder extends Seeder
{
    /** @var array<string, array{ar: string, en: string, icon: string}> */
    private const TYPES = [
        'apartment' => ['ar' => 'منزل', 'en' => 'Apartment', 'icon' => 'home'],
        'villa' => ['ar' => 'فيلا', 'en' => 'Villa', 'icon' => 'villa'],
        'building' => ['ar' => 'مبنى', 'en' => 'Building', 'icon' => 'building'],
        'land' => ['ar' => 'أرض', 'en' => 'Land', 'icon' => 'land'],
        'farm' => ['ar' => 'مزرعة', 'en' => 'Farm', 'icon' => 'farm'],
        'office' => ['ar' => 'مكتب', 'en' => 'Office', 'icon' => 'office'],
        'shop' => ['ar' => 'محل تجاري', 'en' => 'Shop', 'icon' => 'shop'],
        'warehouse' => ['ar' => 'مستودع', 'en' => 'Warehouse', 'icon' => 'warehouse'],
    ];

    /** @var array<string, array{ar: string, en: string}> */
    private const PURPOSES = [
        'sale' => ['ar' => 'بيع', 'en' => 'For sale'],
        'rent' => ['ar' => 'إيجار', 'en' => 'For rent'],
    ];

    public function run(): void
    {
        $order = 0;
        foreach (self::TYPES as $code => $type) {
            $order += 10;
            $this->upsert(PropertyType::class, $code, [
                'name_ar' => $type['ar'], 'name_en' => $type['en'],
                'icon_key' => $type['icon'], 'display_order' => $order,
            ]);
        }

        $order = 0;
        foreach (self::PURPOSES as $code => $purpose) {
            $order += 10;
            $this->upsert(PropertyPurpose::class, $code, [
                'name_ar' => $purpose['ar'], 'name_en' => $purpose['en'], 'display_order' => $order,
            ]);
        }
    }

    /**
     * @param  class-string<Model>  $model
     * @param  array<string, mixed>  $attributes
     */
    private function upsert(string $model, string $code, array $attributes): void
    {
        $record = $model::query()->where('code', $code)->first();

        if ($record instanceof Model) {
            $record->forceFill($attributes)->save();

            return;
        }

        $record = new $model;
        $record->forceFill($attributes + ['code' => $code, 'is_active' => true]);
        $record->save();
    }
}
