<?php

namespace Modules\Organizations\Infrastructure\Persistence\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * Private evidence for a developer or investment-company capability. Files stay
 * on the private disk and are served to staff only through a logged route.
 *
 * @property string $id
 * @property string $organization_id
 * @property string $capability_type
 * @property string $requirement_id
 * @property string $document_type
 * @property string $disk
 * @property string $path
 * @property string $original_name
 * @property string $mime_type
 * @property int $size_bytes
 * @property string $sha256
 * @property int $version
 * @property string|null $replaces_document_id
 * @property CarbonImmutable|null $replaced_at
 * @property CarbonImmutable|null $created_at
 */
final class CapabilityDocument extends Model
{
    use HasUuids;

    protected $table = 'organization_capability_documents';

    protected $guarded = ['id'];

    protected $hidden = ['path', 'disk', 'sha256'];

    protected function casts(): array
    {
        return ['replaced_at' => 'immutable_datetime', 'created_at' => 'immutable_datetime', 'version' => 'integer', 'size_bytes' => 'integer'];
    }
}
