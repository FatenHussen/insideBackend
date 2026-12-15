<?php

namespace Modules\Catalog\Infrastructure\Persistence\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A type-specific listing attribute. `display_group` and `icon_key` are
 * presentation metadata for the listing page (specifications, features and
 * facilities); they never change how a value is validated.
 *
 * @property string $id
 * @property string $code
 * @property string $label_ar
 * @property string $label_en
 * @property string $value_type
 * @property string $display_group
 * @property string|null $icon_key
 * @property string|null $unit
 * @property bool $is_active
 */
final class AttributeDefinition extends Model
{
    use HasUuids;

    public const GROUP_SPECIFICATION = 'specification';

    public const GROUP_FEATURE = 'feature';

    public const GROUP_FACILITY = 'facility';

    /** @var list<string> The listing page's sections, in the order it shows them. */
    public const DISPLAY_GROUPS = [self::GROUP_SPECIFICATION, self::GROUP_FEATURE, self::GROUP_FACILITY];

    protected $table = 'catalog_attribute_definitions';

    protected $guarded = ['id'];

    /**
     * Mirrors the column defaults so a freshly created definition serialises
     * its presentation fields without a reload.
     *
     * @var array<string, mixed>
     */
    protected $attributes = ['display_group' => self::GROUP_SPECIFICATION, 'icon_key' => null];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'numeric_min' => 'decimal:6', 'numeric_max' => 'decimal:6'];
    }

    /**
     * @return HasMany<AttributeOption, $this>
     */
    public function options(): HasMany
    {
        return $this->hasMany(AttributeOption::class);
    }
}
