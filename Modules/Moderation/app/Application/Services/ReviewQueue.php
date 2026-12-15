<?php

namespace Modules\Moderation\Application\Services;

use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Modules\Identity\Infrastructure\Persistence\Models\StaffUser;
use Modules\Listings\Application\Services\ListingReviewOutcomes;
use Modules\Listings\Infrastructure\Persistence\Models\ListingRevision;
use Modules\Moderation\Domain\Exceptions\ModerationException;
use Modules\Moderation\Infrastructure\Persistence\Models\RejectionReason;
use Modules\Moderation\Infrastructure\Persistence\Models\ReviewTask;

/**
 * FR-ADM-01 listing review queues.
 *
 * Opening an item claims it for a limited time (AC-4); while the claim lives
 * the item is read-only for other reviewers (TS-35-05). A decision requires the
 * deciding reviewer's live claim and is applied once: the task row is locked,
 * its status checked, and the Listings contract re-checks that the revision is
 * still current, so a stale or concurrent decision is refused. Review time is
 * measured from submission to decision (AC-3).
 */
final class ReviewQueue
{
    public function __construct(private ListingReviewOutcomes $outcomes, private DuplicateDetector $duplicates) {}

    /** Opens a task for a submitted revision; a repeated event is a no-op. */
    public function openForRevision(string $listingId, string $revisionId, bool $isEdit): ?ReviewTask
    {
        $revision = ListingRevision::query()->find($revisionId);
        if (! $revision instanceof ListingRevision) {
            return null;
        }

        try {
            $task = ReviewTask::query()->create([
                'subject_type' => ReviewTask::SUBJECT_LISTING_REVISION,
                'subject_id' => $revisionId,
                'listing_id' => $listingId,
                'queue' => $isEdit ? ReviewTask::QUEUE_EDITED : ReviewTask::QUEUE_NEW,
                'status' => ReviewTask::STATUS_OPEN,
                'submitted_at' => $revision->submitted_at ?? CarbonImmutable::now(),
            ]);
        } catch (UniqueConstraintViolationException) {
            return null;
        }

        $this->duplicates->detect($revisionId);

        return $task;
    }

    /**
     * Closes the open task of an archived listing. Archiving is final and the
     * Listings contract refuses to decide an archived listing, so the task
     * would otherwise stay in the queue and its counters forever. Any live
     * claim is dropped with it.
     */
    public function cancelForListing(string $listingId): int
    {
        return ReviewTask::query()
            ->where('listing_id', $listingId)
            ->where('status', ReviewTask::STATUS_OPEN)
            ->update([
                'status' => ReviewTask::STATUS_CANCELLED,
                'claimed_by' => null,
                'claim_token' => null,
                'claim_expires_at' => null,
                'updated_at' => CarbonImmutable::now(),
            ]);
    }

    /** @return array{task: ReviewTask, claim_token: string} */
    public function claim(ReviewTask $task, StaffUser $staff, ?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now();

        return DB::transaction(function () use ($task, $staff, $now): array {
            $locked = ReviewTask::query()->whereKey($task->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== ReviewTask::STATUS_OPEN) {
                throw ModerationException::alreadyDecided();
            }
            if ($locked->hasLiveClaim($now) && $locked->claimed_by !== $staff->id) {
                throw ModerationException::lockedByAnotherReviewer();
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
            if ($locked->claimed_by === $staff->id) {
                $locked->forceFill(['claimed_by' => null, 'claim_token' => null, 'claim_expires_at' => null])->save();
            }

            return $locked;
        });
    }

    /**
     * Applies a decision. The claim token proves the decision comes from the
     * reviewer's current session on this item, so a reviewer whose claim
     * expired and was taken over cannot commit a stale decision.
     */
    public function decide(ReviewTask $task, StaffUser $staff, string $claimToken, string $decision, ?string $reasonCode, ?string $note, ?CarbonImmutable $now = null): ReviewTask
    {
        $now ??= CarbonImmutable::now();

        if ($decision !== ReviewTask::DECISION_APPROVE
            && ($reasonCode === null || ! RejectionReason::query()->where('code', $reasonCode)->where('is_active', true)->exists())) {
            throw ModerationException::unknownRejectionReason();
        }

        return DB::transaction(function () use ($task, $staff, $claimToken, $decision, $reasonCode, $note, $now): ReviewTask {
            $locked = ReviewTask::query()->whereKey($task->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== ReviewTask::STATUS_OPEN) {
                throw ModerationException::alreadyDecided();
            }
            if (! $locked->isClaimedBy($staff->id, $now) || ! hash_equals((string) $locked->claim_token, hash('sha256', $claimToken))) {
                throw ModerationException::claimRequired();
            }

            match ($decision) {
                ReviewTask::DECISION_APPROVE => $this->outcomes->approve($locked->subject_id, $staff->id, $now),
                ReviewTask::DECISION_REJECT => $this->outcomes->reject($locked->subject_id, $staff->id, (string) $reasonCode, $note, $now),
                default => $this->outcomes->requestChanges($locked->subject_id, $staff->id, (string) $reasonCode, $note, $now),
            };

            $locked->forceFill([
                'status' => ReviewTask::STATUS_DECIDED,
                'decision' => $decision,
                'reason_code' => $decision === ReviewTask::DECISION_APPROVE ? null : $reasonCode,
                'reason_note' => $note,
                'decided_by' => $staff->id,
                'decided_at' => $now,
                'review_seconds' => max(0, $now->getTimestamp() - $locked->submitted_at->getTimestamp()),
                'claim_token' => null,
                'claim_expires_at' => null,
            ])->save();

            return $locked;
        });
    }
}
