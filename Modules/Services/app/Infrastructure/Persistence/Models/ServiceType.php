<?php

namespace Modules\Services\Infrastructure\Persistence\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A value-added service offered under FR-SRV-01. The price is informational
 * and shown only when both amount and currency are set (AC-3); BR-28 collects
 * it outside the application.
 *
 * @property string $id
 * @property string $code
 * @property string $name_ar
 * @property string $name_en
 * @property string|null $description_ar
 * @property string|null $description_en
 * @property string|null $price_amount
 * @property string|null $price_currency
 * @property bool $is_active
 * @property int $display_order
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
final class ServiceType extends Model
{
    use HasUuids;

    protected $table = 'service_types';

    protected $fillable = [
        'code', 'name_ar', 'name_en', 'description_ar', 'description_en',
        'price_amount', 'price_currency', 'is_active', 'display_order',
    ];

    /** @return array{amount: string, currency: string}|null */
    public function displayedPrice(): ?array
    {
        if ($this->price_amount === null || $this->price_currency === null) {
            return null;
        }

        return ['amount' => $this->price_amount, 'currency' => $this->price_currency];
    }

    protected function casts(): array
    {
        return [
            'price_amount' => 'decimal:4',
            'is_active' => 'boolean',
            'display_order' => 'integer',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
