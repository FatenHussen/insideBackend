<?php

namespace Modules\Investments\Application\Services;

use App\Shared\Contracts\AuditRecorder;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Modules\Identity\Infrastructure\Persistence\Models\StaffUser;
use Modules\Investments\Domain\Exceptions\InvestmentException;
use Modules\Investments\Infrastructure\Persistence\Models\ReviewTask;

/**
 * FR-ADM-14 / UC-51 review queue for projects, progress updates,
 * opportunities and opportunity completion updates, following the
 * Moderation claim model (FR-ADM-01 AC-4, TS-35-05): opening an item claims
 * it for a limited time, a decision needs
 * the deciding reviewer's live claim token, and the task row is locked and
 * must still be open, so a second or stale decision is refused with 409.
 */
final class InvestmentReviewQueue
{
    public function __construct(private InvestmentReviewOutcomes $outcomes, private AuditRecorder $audit) {}

    /** Called inside the submitting transaction. */
    public function open(string $subjectType, string $subjectId, int $submissionVersion, ?string $projectId, ?string $opportunityId, CarbonImmutable $submittedAt): ReviewTask
    {
        return ReviewTask::query()->create([
            'subject_type' => $subjectType,
            'subject_id' => $subjectId,
            'submission_version' => $submissionVersion,
            'project_id' => $projectId,
            'opportunity_id' => $opportunityId,
            'status' => ReviewTask::STATUS_OPEN,
            'submitted_at' => $submittedAt,
        ]);
    }

    /** @return array{task: ReviewTask, claim_token: string} */
    public function claim(ReviewTask $task, StaffUser $staff, ?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now();

        return DB::transaction(function () use ($task, $staff, $now): array {
            $locked = ReviewTask::query()->whereKey($task->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== ReviewTask::STATUS_OPEN) {
                throw InvestmentException::reviewAlreadyDecided();
            }
            if ($locked->hasLiveClaim($now) && $locked->claimed_by !== $staff->id) {
                throw InvestmentException::reviewLocked();
            }

            $token = bin2hex(random_bytes(32));
            $locked->forceFill([
                'claimed_by' => $staff->id,
                'claim_token' => hash('sha256', $token),
                'claim_expires_at' => $now->addMinutes(ReviewTask::CLAIM_MINUTES),
            ])->save();

            return ['task' => $locked, 'claim_token' => $token];
        });
    }

    public function release(ReviewTask $task, StaffUser $staff): ReviewTask
    {
        return DB::transaction(function () use ($task, $staff): ReviewTask {
            $locked = ReviewTask::query()->whereKey($task->id)->lockForUpdate()->firstOrFail();
            if ($locked->claimed_by === $staff->id && $locked->status === ReviewTask::STATUS_OPEN) {
                $locked->forceFill(['claimed_by' => null, 'claim_token' => null, 'claim_expires_at' => null])->save();
            }

            return $locked;
        });
    }

    public function decide(ReviewTask $task, StaffUser $staff, string $claimToken, string $decision, ?string $reason, ?CarbonImmutable $now = null): ReviewTask
    {
        $now ??= CarbonImmutable::now();
        $isUpdate = in_array($task->subject_type, [ReviewTask::SUBJECT_PROGRESS_UPDATE, ReviewTask::SUBJECT_COMPLETION_UPDATE], true);
        if ($isUpdate && $decision === ReviewTask::DECISION_CHANGES) {
            throw InvestmentException::decisionNotAllowed();
        }

        $decided = DB::transaction(function () use ($task, $staff, $claimToken, $decision, $reason, $now): ReviewTask {
            $locked = ReviewTask::query()->whereKey($task->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== ReviewTask::STATUS_OPEN) {
                throw InvestmentException::reviewAlreadyDecided();
            }
            if (! $locked->isClaimedBy($staff->id, $now) || ! hash_equals((string) $locked->claim_token, hash('sha256', $claimToken))) {
                throw InvestmentException::claimRequired();
            }

            $this->outcomes->apply($locked, $decision, $reason, $now);

            $locked->forceFill([
                'status' => ReviewTask::STATUS_DECIDED,
                'decision' => $decision,
                'decision_reason' => $decision === ReviewTask::DECISION_APPROVE ? null : $reason,
                'decided_by' => $staff->id,
                'decided_at' => $now,
                'review_seconds' => max(0, $now->getTimestamp() - $locked->submitted_at->getTimestamp()),
                'claim_token' => null,
                'claim_expires_at' => null,
            ])->save();
            $this->audit->record('investment.review_decided', $staff, 'investment_review_task', $locked->id, [
                'subject_type' => $locked->subject_type, 'subject_id' => $locked->subject_id,
                'submission_version' => $locked->submission_version, 'decision' => $decision, 'reason' => $reason,
            ]);

            return $locked;
        }, 3);

        $this->outcomes->afterDecision($decided);

        return $decided;
    }
}
