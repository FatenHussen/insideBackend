<?php

namespace Modules\Investments\Application\Services;

use App\Shared\Contracts\AuditRecorder;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Modules\Identity\Infrastructure\Persistence\Models\User;
use Modules\Investments\Domain\Exceptions\InvestmentException;
use Modules\Investments\Infrastructure\Persistence\Models\Opportunity;
use Modules\Investments\Infrastructure\Persistence\Models\OpportunityCompletionUpdate;
use Modules\Investments\Infrastructure\Persistence\Models\ReviewTask;

/**
 * SRS R05 «تحديث نسبة الاكتمال بعد المراجعة»: the company submits a new
 * completion percentage for a published opportunity. As with a project's
 * progress update, the update waits for review while the approved
 * percentage stays public, and one update may be pending at a time.
 */
final class OpportunityCompletionUpdates
{
    public function __construct(private AuditRecorder $audit, private InvestmentReviewQueue $reviews) {}

    public function submit(Opportunity $opportunity, User $submitter, int $percentage, ?string $note): OpportunityCompletionUpdate
    {
        return DB::transaction(function () use ($opportunity, $submitter, $percentage, $note): OpportunityCompletionUpdate {
            $locked = Opportunity::query()->whereKey($opportunity->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== Opportunity::STATUS_PUBLISHED) {
                throw InvestmentException::opportunityNotPublished();
            }
            if (OpportunityCompletionUpdate::query()->where('pending_opportunity_id', $locked->id)->exists()) {
                throw InvestmentException::completionUpdatePending();
            }

            $now = CarbonImmutable::now();
            try {
                $update = OpportunityCompletionUpdate::query()->create([
                    'opportunity_id' => $locked->id,
                    'completion_percentage' => $percentage,
                    'previous_percentage' => $locked->completion_percentage,
                    'note' => $note,
                    'status' => OpportunityCompletionUpdate::STATUS_PENDING_REVIEW,
                    'pending_opportunity_id' => $locked->id,
                    'submitted_by_user_id' => $submitter->id,
                    'submitted_at' => $now,
                ]);
            } catch (UniqueConstraintViolationException) {
                throw InvestmentException::completionUpdatePending();
            }

            $this->reviews->open(ReviewTask::SUBJECT_COMPLETION_UPDATE, $update->id, 1, null, $locked->id, $now);
            $this->audit->record('investment.completion_update_submitted', $submitter, 'investment_completion_update', $update->id, [
                'opportunity_id' => $locked->id, 'completion_percentage' => $percentage, 'previous_percentage' => $update->previous_percentage,
            ]);

            return $update;
        });
    }
}
