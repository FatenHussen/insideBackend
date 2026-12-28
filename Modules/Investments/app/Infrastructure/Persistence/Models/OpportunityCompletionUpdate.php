<?php

namespace Modules\Investments\Infrastructure\Persistence\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * SRS R05 «تحديث نسبة الاكتمال بعد المراجعة»: a company's new completion
 * percentage for a published opportunity, awaiting review. The opportunity
 * keeps its previous percentage until the update is approved, as a project
 * does with its progress updates.
 *
 * @property string $id
 * @property string $opportunity_id
 * @property int $completion_percentage
 * @property int $previous_percentage
 * @property string|null $note
 * @property string $status
 * @property string|null $pending_opportunity_id
 * @property string|null $submitted_by_user_id
 * @property CarbonImmutable $submitted_at
 * @property CarbonImmutable|null $decided_at
 * @property string|null $decision_reason
 */
final class OpportunityCompletionUpdate extends Model
{
    use HasUuids;

    public const STATUS_PENDING_REVIEW = 'pending_review';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_REJECTED = 'rejected';

    protected $table = 'investment_opportunity_completion_updates';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'completion_percentage' => 'integer',
            'previous_percentage' => 'integer',
            'submitted_at' => 'immutable_datetime',
            'decided_at' => 'immutable_datetime',
        ];
    }
}
