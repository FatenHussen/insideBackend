<?php

namespace Modules\Organizations\Infrastructure\Persistence\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $id
 * @property string $organization_id
 * @property string $document_type
 * @property string $disk
 * @property string $path
 * @property string $original_name
 * @property int $version
 */
final class OrganizationDocument extends Model
{
    use HasUuids;

    protected $guarded = ['id'];

    protected $hidden = ['path', 'disk', 'sha256'];

    protected function casts(): array
    {
        return ['replaced_at' => 'immutable_datetime', 'version' => 'integer', 'size_bytes' => 'integer'];
    }
}
