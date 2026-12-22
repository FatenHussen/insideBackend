<?php

namespace Modules\Payments\Application\Services;

use Illuminate\Support\Facades\DB;

/**
 * Administrator-managed payment values: the featuring durations and their USD
 * prices offered for paid featuring (FR-LST-09 AC-1, UC-20 step 2), and the
 * promoted placement prices and per-placement caps (FR-OFC-09, UC-28). No
 * price is assumed: until the administration sets options, neither can be
 * bought.
 */
final class PaymentSettings
{
    /** @return list<array{days: int, price_usd: string}> */
    public function featuringOptions(): array
    {
        $value = DB::table('payment_settings')->where('key', 'featuring_options')->value('value');
        $options = is_string($value) ? json_decode($value, true) : null;
        if (! is_array($options)) {
            return [];
        }

        $normalized = array_map(fn (array $option): array => ['days' => (int) $option['days'], 'price_usd' => bcadd((string) $option['price_usd'], '0', 2)], $options);
        usort($normalized, fn (array $a, array $b): int => $a['days'] <=> $b['days']);

        return $normalized;
    }

    /**
     * @param  list<array{days: int|string, price_usd: string|int|float}>  $options
     * @return list<array{days: int, price_usd: string}>
     */
    public function updateFeaturingOptions(array $options, string $staffId): array
    {
        $normalized = array_map(fn (array $option): array => ['days' => (int) $option['days'], 'price_usd' => bcadd((string) $option['price_usd'], '0', 2)], $options);
        usort($normalized, fn (array $a, array $b): int => $a['days'] <=> $b['days']);
        DB::table('payment_settings')->updateOrInsert(
            ['key' => 'featuring_options'],
            ['value' => json_encode($normalized), 'updated_by' => $staffId, 'updated_at' => now(), 'created_at' => now()],
        );

        return $normalized;
    }

    /**
     * FR-OFC-09 / UC-28 (D3): the promoted placements on offer, priced in USD
     * per placement, target and duration. No price is assumed: until the
     * administration sets options, promotion cannot be bought.
     *
     * @return list<array{placement: string, target_type: string, days: int, price_usd: string}>
     */
    public function promotionOptions(): array
    {
        $value = DB::table('payment_settings')->where('key', 'promotion_options')->value('value');
        $options = is_string($value) ? json_decode($value, true) : null;

        return is_array($options) ? $this->normalizePromotionOptions($options) : [];
    }

    /**
     * How many promotions may run at once in each placement (UC-28 ر1); null
     * means the administration set no cap.
     *
     * @return array{home: int|null, search: int|null}
     */
    public function promotionCapacity(): array
    {
        $value = DB::table('payment_settings')->where('key', 'promotion_capacity')->value('value');
        $capacity = is_string($value) ? json_decode($value, true) : null;
        $capacity = is_array($capacity) ? $capacity : [];

        return [
            'home' => isset($capacity['home']) ? (int) $capacity['home'] : null,
            'search' => isset($capacity['search']) ? (int) $capacity['search'] : null,
        ];
    }

    /**
     * @param  list<array{placement: string, target_type: string, days: int|string, price_usd: string|int|float}>  $options
     * @return list<array{placement: string, target_type: string, days: int, price_usd: string}>
     */
    public function updatePromotionOptions(array $options, string $staffId): array
    {
        $normalized = $this->normalizePromotionOptions($options);
        $this->store('promotion_options', $normalized, $staffId);

        return $normalized;
    }

    /**
     * @param  array{home?: int|string|null, search?: int|string|null}  $capacity
     * @return array{home: int|null, search: int|null}
     */
    public function updatePromotionCapacity(array $capacity, string $staffId): array
    {
        $normalized = [
            'home' => isset($capacity['home']) ? (int) $capacity['home'] : null,
            'search' => isset($capacity['search']) ? (int) $capacity['search'] : null,
        ];
        $this->store('promotion_capacity', $normalized, $staffId);

        return $normalized;
    }

    /**
     * @param  array<int, mixed>  $options
     * @return list<array{placement: string, target_type: string, days: int, price_usd: string}>
     */
    private function normalizePromotionOptions(array $options): array
    {
        $normalized = [];
        foreach ($options as $option) {
            if (! is_array($option)) {
                continue;
            }
            $normalized[] = [
                'placement' => (string) $option['placement'],
                'target_type' => (string) $option['target_type'],
                'days' => (int) $option['days'],
                'price_usd' => bcadd((string) $option['price_usd'], '0', 2),
            ];
        }
        usort($normalized, fn (array $a, array $b): int => [$a['placement'], $a['target_type'], $a['days']] <=> [$b['placement'], $b['target_type'], $b['days']]);

        return $normalized;
    }

    private function store(string $key, mixed $value, string $staffId): void
    {
        DB::table('payment_settings')->updateOrInsert(
            ['key' => $key],
            ['value' => json_encode($value), 'updated_by' => $staffId, 'updated_at' => now(), 'created_at' => now()],
        );
    }
}
