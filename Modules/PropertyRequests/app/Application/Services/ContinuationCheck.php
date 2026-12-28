<?php

namespace Modules\PropertyRequests\Application\Services;

use App\Shared\Contracts\NotificationDispatcher;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Modules\PropertyRequests\Infrastructure\Persistence\Models\PropertyRequest;
use Modules\PropertyRequests\Infrastructure\Persistence\Models\PropertyRequestEvent;

/**
 * FR-REQ-06 / UC-15 daily job.
 *
 * 1. An open request with no activity for 30 days and no pending question is
 *    asked "still searching?" once (notification plus a pending question on
 *    the request).
 * 2. A question unanswered for 7 days marks the request "no response" for
 *    the assigned employee. The request is NOT closed automatically.
 *
 * Both steps re-check the locked row and the notifications carry stable
 * deduplication keys, so running the job twice changes nothing more.
 */
final class ContinuationCheck
{
    /** FR-REQ-06 / BR-10. */
    public const INACTIVITY_DAYS = 30;

    /** UC-15 A2. */
    public const NO_RESPONSE_DAYS = 7;

    public function __construct(
        private RequestTimeline $timeline,
        private NotificationDispatcher $notifications,
        private RequestSummary $summary,
    ) {}

    /** @return array{asked: int, flagged: int} */
    public function run(?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now();

        return ['asked' => $this->askInactive($now), 'flagged' => $this->flagUnanswered($now)];
    }

    private function askInactive(CarbonImmutable $now): int
    {
        $asked = 0;
        $threshold = $now->subDays(self::INACTIVITY_DAYS);

        PropertyRequest::query()->open()
            ->whereNull('continuation_asked_at')
            ->where('last_activity_at', '<=', $threshold)
            ->lazyById(200)
            ->each(function (PropertyRequest $candidate) use ($now, $threshold, &$asked): void {
                $changed = DB::transaction(function () use ($candidate, $now, $threshold): bool {
                    $request = PropertyRequest::query()->whereKey($candidate->id)->lockForUpdate()->first();
                    if (! $request instanceof PropertyRequest || ! $request->isOpen()
                        || $request->continuation_asked_at !== null || $request->last_activity_at->greaterThan($threshold)) {
                        return false;
                    }

                    $request->forceFill(['continuation_asked_at' => $now])->save();
                    $this->timeline->record($request, 'request.continuation_asked', PropertyRequestEvent::ACTOR_SYSTEM, null,
                        [], null, null, true, $now);
                    /**
                     * «ما زلت تبحث عن «شقة للشراء في المزة»؟» (screen 1:10441). The
                     * in-app question (1:10538) also names the request and the
                     * inactivity period, so both travel in data.
                     */
                    $this->notifications->toCustomer($request->seeker_user_id, 'request.continuation_question', [
                        'request_id' => $request->id,
                        'reference' => $request->reference,
                        'inactive_days' => self::INACTIVITY_DAYS,
                        ...$this->summary->notificationData($request),
                    ], 'request.continuation:'.$request->id.':'.$request->last_activity_at->getTimestamp());

                    return true;
                });
                if ($changed) {
                    $asked++;
                }
            });

        return $asked;
    }

    private function flagUnanswered(CarbonImmutable $now): int
    {
        $flagged = 0;
        $threshold = $now->subDays(self::NO_RESPONSE_DAYS);

        PropertyRequest::query()->open()
            ->whereNotNull('continuation_asked_at')
            ->whereNull('no_response_flagged_at')
            ->where('continuation_asked_at', '<=', $threshold)
            ->lazyById(200)
            ->each(function (PropertyRequest $candidate) use ($now, $threshold, &$flagged): void {
                $changed = DB::transaction(function () use ($candidate, $now, $threshold): bool {
                    $request = PropertyRequest::query()->whereKey($candidate->id)->lockForUpdate()->first();
                    if (! $request instanceof PropertyRequest || ! $request->isOpen() || $request->no_response_flagged_at !== null
                        || $request->continuation_asked_at === null || $request->continuation_asked_at->greaterThan($threshold)) {
                        return false;
                    }

                    $request->forceFill(['no_response_flagged_at' => $now])->save();
                    $this->timeline->record($request, 'request.no_response_flagged', PropertyRequestEvent::ACTOR_SYSTEM, null,
                        [], null, null, false, $now);
                    if ($request->assigned_staff_id !== null) {
                        $this->notifications->toStaff($request->assigned_staff_id, 'request.no_response', [
                            'request_id' => $request->id,
                            'reference' => $request->reference,
                        ], 'request.no_response:'.$request->id.':'.$request->continuation_asked_at->getTimestamp());
                    }

                    return true;
                });
                if ($changed) {
                    $flagged++;
                }
            });

        return $flagged;
    }
}
