<?php

namespace Modules\PropertyRequests\Application\Services;

use Carbon\CarbonImmutable;
use Modules\PropertyRequests\Infrastructure\Persistence\Models\PropertyRequest;
use Modules\PropertyRequests\Infrastructure\Persistence\Models\PropertyRequestEvent;

/**
 * Appends entries to a request's timeline (FR-ADM-02 AC-4). The timeline is
 * never rewritten: editing basic criteria or merging adds entries and keeps
 * every earlier one (UC-13, UC-37 A2).
 */
final class RequestTimeline
{
    /**
     * @param  array<string, scalar|list<string>|null>  $payload  Non-sensitive event details.
     */
    public function record(
        PropertyRequest $request,
        string $eventType,
        string $actorType,
        ?string $actorId,
        array $payload = [],
        ?string $fromStatus = null,
        ?string $toStatus = null,
        bool $visibleToSeeker = true,
        ?CarbonImmutable $occurredAt = null,
    ): PropertyRequestEvent {
        return PropertyRequestEvent::query()->create([
            'request_id' => $request->id,
            'event_type' => $eventType,
            'actor_type' => $actorType,
            'actor_id' => $actorId,
            'from_status' => $fromStatus,
            'to_status' => $toStatus,
            'payload' => $payload,
            'visible_to_seeker' => $visibleToSeeker,
            'occurred_at' => $occurredAt ?? CarbonImmutable::now(),
        ]);
    }
}
