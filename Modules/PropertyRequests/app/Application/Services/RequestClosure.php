<?php

namespace Modules\PropertyRequests\Application\Services;

use Carbon\CarbonImmutable;
use Modules\PropertyRequests\Infrastructure\Persistence\Models\PropertyRequest;
use Modules\PropertyRequests\Infrastructure\Persistence\Models\PropertyRequestEvent;

/**
 * Open → closed (FR-REQ-03 AC-4, FR-REQ-06 AC-2, UC-38 step 7). Shared by the
 * seeker, the "still searching?" answer and the follow-up employee so every
 * closure leaves the same timeline entry and drops the request's matches.
 */
final class RequestClosure
{
    public function __construct(private RequestTimeline $timeline, private RequestMatching $matching) {}

    /**
     * Close a request row the caller has locked inside a transaction.
     */
    public function close(
        PropertyRequest $locked,
        string $reason,
        ?string $note,
        string $closedByType,
        string $actorType,
        ?string $actorId,
        CarbonImmutable $now,
    ): PropertyRequestEvent {
        $from = $locked->status;
        $locked->forceFill([
            'status' => PropertyRequest::STATUS_CLOSED,
            'closure_reason' => $reason,
            'closure_note' => $note,
            'closed_by_type' => $closedByType,
            'closed_at' => $now,
            'continuation_asked_at' => null,
        ])->save();

        $this->matching->deactivateForRequest($locked, 'request_closed', $now);

        return $this->timeline->record($locked, 'request.closed', $actorType, $actorId, [
            'reason' => $reason,
            'closed_by' => $closedByType,
        ], $from, PropertyRequest::STATUS_CLOSED, true, $now);
    }
}
