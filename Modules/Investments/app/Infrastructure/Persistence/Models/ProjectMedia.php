<?php

namespace Modules\Investments\Infrastructure\Persistence\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A project image or plan, or a progress-update image. Files live on the
 * private disk and are streamed by controllers that check visibility.
 *
 * @property string $id
 * @property string $project_id
 * @property string|null $progress_update_id
 * @property string $kind
 * @property string $disk
 * @property string $path
 * @property string $original_name
 * @property string $mime_type
 * @property int $size_bytes
 * @property string $sha256
 * @property int $display_order
 */
final class ProjectMedia extends Model
{
    use HasUuids;

    public const KIND_CURRENT_STATE = 'current_state';

    public const KIND_RENDER = 'render';

    public const KIND_PLAN = 'plan';

    public const KIND_PROGRESS = 'progress';

    /** Kinds a publisher uploads on the project itself. */
    public const PROJECT_KINDS = [self::KIND_CURRENT_STATE, self::KIND_RENDER, self::KIND_PLAN];

    protected $table = 'investment_project_media';

    protected $guarded = ['id'];

    protected $hidden = ['disk', 'path', 'sha256'];

    protected function casts(): array
    {
        return ['size_bytes' => 'integer', 'display_order' => 'integer'];
    }
}
