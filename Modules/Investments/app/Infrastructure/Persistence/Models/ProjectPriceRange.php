<?php

namespace Modules\Investments\Infrastructure\Persistence\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * FR-INV-02 AC-2: the lowest and highest unit price per currency, derived by
 * the system whenever the units change; never written by a publisher.
 *
 * @property string $id
 * @property string $project_id
 * @property string $currency
 * @property string $min_price
 * @property string $max_price
 * @property int $unit_count
 */
final class ProjectPriceRange extends Model
{
    use HasUuids;

    protected $table = 'investment_project_price_ranges';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['min_price' => 'decimal:4', 'max_price' => 'decimal:4', 'unit_count' => 'integer'];
    }
}
