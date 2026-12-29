<?php

namespace Modules\Catalog\Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Catalog\Infrastructure\Persistence\Models\AttributeDefinition;
use Modules\Catalog\Infrastructure\Persistence\Models\AttributeOption;
use Modules\Catalog\Infrastructure\Persistence\Models\PropertyType;

/**
 * The dynamic attributes the listing page shows as specifications, features
 * and facilities, mapped to the residential and commercial property types.
 *
 * Reference data, not sample content, and idempotent on the stable code:
 * labels, grouping, icons and bounds are refreshed on a re-run, while
 * is_active and the value type are set only at creation, so a deliberate
 * deactivation survives and a mapped value type is never rewritten. Existing
 * type mappings are left exactly as an administrator configured them.
 *
 * Runs after {@see PropertyReferenceSeeder}; a property type that does not
 * exist is skipped rather than created here.
 */
class PropertyAttributeSeeder extends Seeder
{
    /** @var list<string> */
    private const RESIDENTIAL = ['house', 'apartment', 'villa', 'building', 'rest_house', 'room', 'studio', 'chalet'];

    /** @var list<string> */
    private const COMMERCIAL = ['office', 'shop', 'warehouse'];

    /**
     * @var array<string, array{
     *     ar: string, en: string, type: string, group: string, icon: string|null, scope: string,
     *     min?: int, max?: int, options?: array<string, array{ar: string, en: string}>,
     *     also?: list<string>, filterable?: bool
     * }>
     *
     * `also` maps a definition to further types (the farm and land details in
     * Figma 1:11713); `filterable` marks the search filters of Figma 1:1875
     * («الإكساء», «الوضع القانوني») on new mappings.
     */
    private const DEFINITIONS = [
        'finishing' => ['ar' => 'الإكساء', 'en' => 'Finishing', 'type' => 'select', 'group' => 'specification', 'icon' => 'finishing', 'scope' => 'all', 'also' => ['farm'], 'filterable' => true, 'options' => [
            'super_deluxe' => ['ar' => 'سوبر ديلوكس', 'en' => 'Super deluxe'],
            'deluxe' => ['ar' => 'ديلوكس', 'en' => 'Deluxe'],
            'standard' => ['ar' => 'عادي', 'en' => 'Standard'],
            'unfinished' => ['ar' => 'على العظم', 'en' => 'Unfinished'],
        ]],
        'ownership_type' => ['ar' => 'الوضع القانوني', 'en' => 'Legal status', 'type' => 'select', 'group' => 'specification', 'icon' => 'ownership', 'scope' => 'all', 'also' => ['farm', 'land'], 'filterable' => true, 'options' => [
            'green_tabu' => ['ar' => 'طابو أخضر', 'en' => 'Green title deed'],
            'court_ruling' => ['ar' => 'حكم محكمة', 'en' => 'Court ruling'],
            'notary_agency' => ['ar' => 'كاتب عدل', 'en' => 'Notarized power of attorney'],
            'housing_allocation' => ['ar' => 'تخصص سكني', 'en' => 'Housing allocation'],
            'other' => ['ar' => 'أخرى', 'en' => 'Other'],
        ]],
        'direction' => ['ar' => 'الاتجاه', 'en' => 'Direction', 'type' => 'select', 'group' => 'feature', 'icon' => 'direction', 'scope' => 'all', 'options' => [
            'south' => ['ar' => 'قبلي', 'en' => 'South'],
            'north' => ['ar' => 'شمالي', 'en' => 'North'],
            'east' => ['ar' => 'شرقي', 'en' => 'East'],
            'west' => ['ar' => 'غربي', 'en' => 'West'],
        ]],
        'ac_units' => ['ar' => 'مكيّف', 'en' => 'AC units', 'type' => 'numeric', 'group' => 'facility', 'icon' => 'ac', 'scope' => 'all', 'min' => 0, 'max' => 50],
        'has_pool' => ['ar' => 'مسبح', 'en' => 'Swimming pool', 'type' => 'boolean', 'group' => 'facility', 'icon' => 'pool', 'scope' => 'residential'],
        'has_balcony' => ['ar' => 'بلكون', 'en' => 'Balcony', 'type' => 'boolean', 'group' => 'facility', 'icon' => 'balcony', 'scope' => 'residential'],
        'has_rooftop' => ['ar' => 'سطح', 'en' => 'Rooftop', 'type' => 'boolean', 'group' => 'feature', 'icon' => 'rooftop', 'scope' => 'residential'],
        'internet_4g' => ['ar' => 'واي فاي 4G', 'en' => '4G Wi-Fi', 'type' => 'boolean', 'group' => 'feature', 'icon' => 'wifi', 'scope' => 'all'],
        'air_conditioning' => ['ar' => 'تكييف', 'en' => 'Air conditioning', 'type' => 'boolean', 'group' => 'feature', 'icon' => 'air_conditioning', 'scope' => 'all'],
        'serviced_area' => ['ar' => 'منطقة مخدّمة', 'en' => 'Serviced area', 'type' => 'boolean', 'group' => 'feature', 'icon' => 'serviced_area', 'scope' => 'all'],
        'prime_location' => ['ar' => 'موقع ممتاز', 'en' => 'Prime location', 'type' => 'boolean', 'group' => 'feature', 'icon' => 'prime_location', 'scope' => 'all'],
    ];

    public function run(): void
    {
        $types = PropertyType::query()->whereIn('code', [...self::RESIDENTIAL, ...self::COMMERCIAL, 'farm', 'land'])->pluck('id', 'code');

        DB::transaction(function () use ($types): void {
            $order = 0;
            foreach (self::DEFINITIONS as $code => $definition) {
                $order += 10;
                $record = $this->upsertDefinition($code, $definition);

                $optionOrder = 0;
                foreach ($definition['options'] ?? [] as $optionCode => $option) {
                    $optionOrder += 10;
                    $this->upsertOption($record, $optionCode, $option['ar'], $option['en'], $optionOrder);
                }

                $typeCodes = $definition['scope'] === 'residential' ? self::RESIDENTIAL : [...self::RESIDENTIAL, ...self::COMMERCIAL];
                foreach ([...$typeCodes, ...($definition['also'] ?? [])] as $typeCode) {
                    if ($types->has($typeCode)) {
                        $this->mapToType((string) $types->get($typeCode), $record->id, $order, $definition['filterable'] ?? false);
                    }
                }
            }
        });
    }

    /**
     * @param  array{ar: string, en: string, type: string, group: string, icon: string|null, scope: string, min?: int, max?: int}  $definition
     */
    private function upsertDefinition(string $code, array $definition): AttributeDefinition
    {
        $attributes = [
            'label_ar' => $definition['ar'], 'label_en' => $definition['en'],
            'display_group' => $definition['group'], 'icon_key' => $definition['icon'],
            'numeric_min' => $definition['min'] ?? null, 'numeric_max' => $definition['max'] ?? null,
        ];

        $record = AttributeDefinition::query()->where('code', $code)->first();
        if ($record instanceof AttributeDefinition) {
            $record->forceFill($attributes)->save();

            return $record;
        }

        $record = new AttributeDefinition;
        $record->forceFill($attributes + ['code' => $code, 'value_type' => $definition['type'], 'is_active' => true]);
        $record->save();

        return $record;
    }

    private function upsertOption(AttributeDefinition $definition, string $code, string $labelAr, string $labelEn, int $displayOrder): void
    {
        $option = AttributeOption::query()->where('attribute_definition_id', $definition->id)->where('code', $code)->first();
        if ($option instanceof AttributeOption) {
            $option->forceFill(['label_ar' => $labelAr, 'label_en' => $labelEn, 'display_order' => $displayOrder])->save();

            return;
        }

        $option = new AttributeOption;
        $option->forceFill([
            'attribute_definition_id' => $definition->id, 'code' => $code, 'label_ar' => $labelAr,
            'label_en' => $labelEn, 'display_order' => $displayOrder, 'is_active' => true,
        ]);
        $option->save();
    }

    /** Adds the mapping once; an existing mapping keeps the administrator's settings. */
    private function mapToType(string $propertyTypeId, string $definitionId, int $displayOrder, bool $filterable): void
    {
        $key = ['property_type_id' => $propertyTypeId, 'attribute_definition_id' => $definitionId];
        if (DB::table('catalog_property_type_attributes')->where($key)->exists()) {
            return;
        }

        DB::table('catalog_property_type_attributes')->insert($key + [
            'id' => (string) Str::uuid(), 'is_required' => false, 'is_filterable' => $filterable,
            'display_order' => $displayOrder, 'validation_overrides' => null,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}
