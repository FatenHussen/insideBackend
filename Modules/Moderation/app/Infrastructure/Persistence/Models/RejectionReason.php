<?php

namespace Modules\Moderation\Infrastructure\Persistence\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * FR-LST-04 AC-2: an administrator-editable rejection reason.
 *
 * @property string $id
 * @property string $code
 * @property string $label_ar
 * @property string $label_en
 * @property bool $is_active
 * @property int $display_order
 */
final class RejectionReason extends Model
{
    use HasUuids;

    protected $table = 'moderation_rejection_reasons';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'display_order' => 'integer'];
    }
}
