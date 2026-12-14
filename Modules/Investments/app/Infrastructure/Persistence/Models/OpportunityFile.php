<?php

namespace Modules\Investments\Infrastructure\Persistence\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * An opportunity image or document. Review-only documents are seen by the
 * publisher and staff; public files are served once the opportunity is
 * published.
 *
 * @property string $id
 * @property string $opportunity_id
 * @property string $kind
 * @property bool $is_public
 * @property string $disk
 * @property string $path
 * @property string $original_name
 * @property string $mime_type
 * @property int $size_bytes
 * @property string $sha256
 * @property int $display_order
 */
final class OpportunityFile extends Model
{
    use HasUuids;

    public const KIND_IMAGE = 'image';

    public const KIND_DOCUMENT = 'document';

    public const KINDS = [self::KIND_IMAGE, self::KIND_DOCUMENT];

    protected $table = 'investment_opportunity_files';

    protected $guarded = ['id'];

    protected $hidden = ['disk', 'path', 'sha256'];

    protected function casts(): array
    {
        return ['is_public' => 'boolean', 'size_bytes' => 'integer', 'display_order' => 'integer'];
    }
}
