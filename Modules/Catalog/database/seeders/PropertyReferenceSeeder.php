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
 * deliberate deactivation survives a re-run. Rows are never deleted.
 *
 * The types follow the app design's type grid (Figma 1:1875, 1:11142: منزل،
 * فيلا، مبنى، مزرعة، شقة، استراحة، محل، غرفة، مكتب، استوديو، مستودع، شاليه),
 * with land, which the grid does not show, kept last. A house and an
 * apartment are distinct types; re-running this on an existing database
 * renames the `apartment` row to شقة and re-sequences display_order.
 */
class PropertyReferenceSeeder extends Seeder
{
    /** @var array<string, array{ar: string, en: string, icon: string}> */
    private const TYPES = [
        'house' => ['ar' => 'منزل', 'en' => 'House', 'icon' => 'home'],
        'villa' => ['ar' => 'فيلا', 'en' => 'Villa', 'icon' => 'villa'],
        'building' => ['ar' => 'مبنى', 'en' => 'Building', 'icon' => 'building'],
        'farm' => ['ar' => 'مزرعة', 'en' => 'Farm', 'icon' => 'farm'],
        'apartment' => ['ar' => 'شقة', 'en' => 'Apartment', 'icon' => 'apartment'],
        'rest_house' => ['ar' => 'استراحة', 'en' => 'Rest house', 'icon' => 'rest_house'],
        'shop' => ['ar' => 'محل', 'en' => 'Shop', 'icon' => 'shop'],
        'room' => ['ar' => 'غرفة', 'en' => 'Room', 'icon' => 'room'],
        'office' => ['ar' => 'مكتب', 'en' => 'Office', 'icon' => 'office'],
        'studio' => ['ar' => 'استوديو', 'en' => 'Studio', 'icon' => 'studio'],
        'warehouse' => ['ar' => 'مستودع', 'en' => 'Warehouse', 'icon' => 'warehouse'],
        'chalet' => ['ar' => 'شاليه', 'en' => 'Chalet', 'icon' => 'chalet'],
        'land' => ['ar' => 'أرض', 'en' => 'Land', 'icon' => 'land'],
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
