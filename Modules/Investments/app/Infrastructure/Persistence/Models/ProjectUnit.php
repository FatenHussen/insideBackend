<?php

namespace Modules\Investments\Infrastructure\Persistence\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * FR-INV-02 AC-1: one unit with its details, area and exact decimal price,
 * plus the optional unit code ("A-302"), room count and availability shown
 * on the project's units tab.
 *
 * @property string $id
 * @property string $project_id
 * @property string|null $unit_code
 * @property string|null $property_type_id
 * @property string $details
 * @property int|null $rooms
 * @property string $area_sqm
 * @property string $price_amount
 * @property string $price_currency
 * @property string $availability
 * @property int $display_order
 */
final class ProjectUnit extends Model
{
    use HasUuids;

    public const AVAILABILITY_AVAILABLE = 'available';

    public const AVAILABILITY_RESERVED = 'reserved';

    public const AVAILABILITY_SOLD = 'sold';

    public const AVAILABILITIES = [self::AVAILABILITY_AVAILABLE, self::AVAILABILITY_RESERVED, self::AVAILABILITY_SOLD];

    protected $table = 'investment_project_units';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['rooms' => 'integer', 'area_sqm' => 'decimal:2', 'price_amount' => 'decimal:4', 'display_order' => 'integer'];
    }
}
