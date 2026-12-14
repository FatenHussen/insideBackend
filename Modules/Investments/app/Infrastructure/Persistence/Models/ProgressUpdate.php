<?php

namespace Modules\Investments\Infrastructure\Persistence\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * FR-INV-03 / UC-32: a completion update awaiting review. The project keeps
 * its previous percentage until the update is approved; approved updates form
 * the public timeline (AC-1, AC-2).
 *
 * @property string $id
 * @property string $project_id
 * @property int $percentage
 * @property int $previous_percentage
 * @property string $note
 * @property bool $is_decrease
 * @property string|null $decrease_reason
 * @property string $status
 * @property string|null $pending_project_id
 * @property string|null $submitted_by_user_id
 * @property CarbonImmutable $submitted_at
 * @property CarbonImmutable|null $decided_at
 * @property string|null $decision_reason
 */
final class ProgressUpdate extends Model
{
    use HasUuids;

    public const STATUS_PENDING_REVIEW = 'pending_review';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_REJECTED = 'rejected';

    protected $table = 'investment_progress_updates';

    protected $guarded = ['id'];

    /** @return HasMany<ProjectMedia, $this> */
    public function images(): HasMany
    {
        return $this->hasMany(ProjectMedia::class, 'progress_update_id')->orderBy('display_order');
    }

    protected function casts(): array
    {
        return [
            'percentage' => 'integer',
            'previous_percentage' => 'integer',
            'is_decrease' => 'boolean',
            'submitted_at' => 'immutable_datetime',
            'decided_at' => 'immutable_datetime',
        ];
    }
}
