<?php

namespace Modules\Moderation\Application\Services;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Identity\Infrastructure\Persistence\Models\StaffUser;
use Modules\Moderation\Domain\Exceptions\ModerationException;
use Modules\Moderation\Infrastructure\Persistence\Models\DuplicateCandidate;
use Modules\Moderation\Infrastructure\Persistence\Models\ListingReport;
use Modules\Moderation\Infrastructure\Persistence\Models\ReviewTask;

/**
 * FR-ADM-01 AC-4 for the reported and duplicate queues.
 *
 * Opening an item claims it for ReviewTask::CLAIM_MINUTES, so a second
 * reviewer sees it read-only and cannot decide it. Unlike a listing review
 * these decisions carry no claim token: the claim keeps other reviewers out,
 * and an item nobody holds can still be decided directly.
 *
 * Every open report on a listing is resolved together, so one report claim
 * covers all of them.
 */
final class QueueClaims
{
    public function claimReports(ListingReport $report, StaffUser $staff, ?CarbonImmutable $now = null): ListingReport
    {
        $now ??= CarbonImmutable::now();

        return DB::transaction(function () use ($report, $staff, $now): ListingReport {
            $open = $this->lockOpenReports($report, $staff, $now);
            ListingReport::query()->whereKey($open->modelKeys())->update([
                'claimed_by' => $staff->id,
                'claim_expires_at' => $now->addMinutes(ReviewTask::CLAIM_MINUTES),
                'updated_at' => $now,
            ]);

            return $report->refresh();
        });
    }

    /** Drops the caller's claim; a claim held by someone else is left alone. */
    public function releaseReports(ListingReport $report, StaffUser $staff): ListingReport
    {
        ListingReport::query()
            ->where('listing_id', $report->listing_id)
            ->where('status', ListingReport::STATUS_OPEN)
            ->where('claimed_by', $staff->id)
            ->update(['claimed_by' => null, 'claim_expires_at' => null, 'updated_at' => CarbonImmutable::now()]);

        return $report->refresh();
    }

    /**
     * Locks every open report on the listing of the given one, inside the
     * caller's transaction, and refuses when the report is closed or another
     * reviewer holds the listing's reports.
     *
     * @return Collection<int, ListingReport>
     */
    public function lockOpenReports(ListingReport $report, StaffUser $staff, CarbonImmutable $now): Collection
    {
        $locked = ListingReport::query()->whereKey($report->id)->lockForUpdate()->firstOrFail();
        if ($locked->status !== ListingReport::STATUS_OPEN) {
            throw ModerationException::reportAlreadyResolved();
        }
        $open = ListingReport::query()
            ->where('listing_id', $locked->listing_id)
            ->where('status', ListingReport::STATUS_OPEN)
            ->lockForUpdate()
            ->get();
        if ($open->contains(fn (ListingReport $item): bool => $item->hasLiveClaim($now) && $item->claimed_by !== $staff->id)) {
            throw ModerationException::lockedByAnotherReviewer();
        }

        return $open;
    }

    public function claimDuplicate(DuplicateCandidate $candidate, StaffUser $staff, ?CarbonImmutable $now = null): DuplicateCandidate
    {
        $now ??= CarbonImmutable::now();

        return DB::transaction(function () use ($candidate, $staff, $now): DuplicateCandidate {
            $locked = $this->lockOpenDuplicate($candidate, $staff, $now);
            $locked->forceFill([
                'claimed_by' => $staff->id,
                'claim_expires_at' => $now->addMinutes(ReviewTask::CLAIM_MINUTES),
            ])->save();

            return $locked;
        });
    }

    /** Drops the caller's claim; a claim held by someone else is left alone. */
    public function releaseDuplicate(DuplicateCandidate $candidate, StaffUser $staff): DuplicateCandidate
    {
        DuplicateCandidate::query()
            ->whereKey($candidate->id)
            ->where('status', DuplicateCandidate::STATUS_OPEN)
            ->where('claimed_by', $staff->id)
            ->update(['claimed_by' => null, 'claim_expires_at' => null, 'updated_at' => CarbonImmutable::now()]);

        return $candidate->refresh();
    }

    /**
     * Locks an open candidate inside the caller's transaction and refuses
     * when it is decided or another reviewer holds it.
     */
    public function lockOpenDuplicate(DuplicateCandidate $candidate, StaffUser $staff, CarbonImmutable $now): DuplicateCandidate
    {
        $locked = DuplicateCandidate::query()->whereKey($candidate->id)->lockForUpdate()->firstOrFail();
        if ($locked->status !== DuplicateCandidate::STATUS_OPEN) {
            throw ModerationException::candidateAlreadyDecided();
        }
        if ($locked->hasLiveClaim($now) && $locked->claimed_by !== $staff->id) {
            throw ModerationException::lockedByAnotherReviewer();
        }

        return $locked;
    }
}
