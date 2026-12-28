<?php

namespace Modules\Organizations\Infrastructure\Persistence\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * FR-INV-01 AC-2: a document an organization type must (or may) provide,
 * managed from the dashboard per type.
 *
 * @property string $id
 * @property string $organization_type
 * @property string $code
 * @property string $name_ar
 * @property string $name_en
 * @property bool $is_required
 * @property bool $is_active
 * @property int $display_order
 */
final class DocumentRequirement extends Model
{
    use HasUuids;

    protected $table = 'organization_document_requirements';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_required' => 'boolean', 'is_active' => 'boolean', 'display_order' => 'integer'];
    }
}
