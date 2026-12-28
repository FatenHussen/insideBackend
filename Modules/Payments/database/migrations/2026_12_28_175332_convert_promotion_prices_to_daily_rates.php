<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Promoted placement prices become daily rates (screen «الظهور المروّج»:
 * «6 USD يومياً», «6 USD × 14 يوماً»). Each stored option keeps its
 * placement, target and duration; its total becomes total ÷ days, rounded
 * half-up to the cent. The total is computed from the rate from now on.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->rewrite(function (array $option): array {
            if (isset($option['price_per_day_usd']) || ! isset($option['price_usd'])) {
                return $option;
            }
            $days = max(1, (int) ($option['days'] ?? 1));

            return [
                'placement' => $option['placement'] ?? null,
                'target_type' => $option['target_type'] ?? null,
                'days' => $days,
                'price_per_day_usd' => bcadd(bcdiv((string) $option['price_usd'], (string) $days, 6), '0.005', 2),
            ];
        });
    }

    /** Back to a stored total per duration: rate × days. */
    public function down(): void
    {
        $this->rewrite(function (array $option): array {
            if (! isset($option['price_per_day_usd'])) {
                return $option;
            }
            $days = max(1, (int) ($option['days'] ?? 1));

            return [
                'placement' => $option['placement'] ?? null,
                'target_type' => $option['target_type'] ?? null,
                'days' => $days,
                'price_usd' => bcmul((string) $option['price_per_day_usd'], (string) $days, 2),
            ];
        });
    }

    /** @param  callable(array<string, mixed>): array<string, mixed>  $convert */
    private function rewrite(callable $convert): void
    {
        $value = DB::table('payment_settings')->where('key', 'promotion_options')->value('value');
        $options = is_string($value) ? json_decode($value, true) : null;
        if (! is_array($options)) {
            return;
        }
        $converted = array_map(fn (mixed $option): mixed => is_array($option) ? $convert($option) : $option, $options);

        DB::table('payment_settings')->where('key', 'promotion_options')->update(['value' => json_encode(array_values($converted)), 'updated_at' => now()]);
    }
};
