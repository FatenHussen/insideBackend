<?php

namespace Modules\Investments\Infrastructure\Persistence\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * FR-INV-02 AC-1: one unit with its details, area and exact decimal price.
 *
 * @property string $id
 * @property string $project_id
 * @property string $details
 * @property string $area_sqm
 * @property string $price_amount
 * @property string $price_currency
 * @property int $display_order
 */
final class ProjectUnit extends Model
{
    use HasUuids;

    protected $table = 'investment_project_units';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['area_sqm' => 'decimal:2', 'price_amount' => 'decimal:4', 'display_order' => 'integer'];
    }
}
