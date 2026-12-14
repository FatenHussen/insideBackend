<?php

namespace Modules\PropertyRequests\Application\Services;

use App\Shared\Contracts\AnalyticsRecorder;
use App\Shared\Contracts\NotificationDispatcher;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Modules\Catalog\Infrastructure\Persistence\Models\Neighborhood;
use Modules\Catalog\Infrastructure\Persistence\Models\PropertyPurpose;
use Modules\Identity\Infrastructure\Persistence\Models\User;
use Modules\PropertyRequests\Domain\Exceptions\PropertyRequestException;
use Modules\PropertyRequests\Infrastructure\Persistence\Models\PropertyRequest;
use Modules\PropertyRequests\Infrastructure\Persistence\Models\PropertyRequestEvent;

/**
 * Seeker-side request operations (FR-REQ-01/02/03/06, UC-12/13/15).
 *
 * Every write locks a stable row: submission locks the seeker's identity row
 * so two concurrent submissions cannot both count two open requests (locking
 * only the existing requests would not serialize an empty set); later writes
 * lock the request row itself.
 */
final class SeekerRequests
{
    /** @var list<string> */
    public const CRITERIA_FIELDS = [
        'purpose_id', 'property_type_id', 'region_id', 'neighborhood_id',
        'budget_min', 'budget_max', 'budget_currency',
        'rooms', 'area_sqm', 'floor', 'finishing', 'furnishing', 'legal_status', 'description', 'rent_duration_months',
    ];

    private const REFERENCE_ALPHABET = '23456789ABCDEFGHJKLMNPQRSTUVWXYZ';

    public function __construct(
        private RequestTimeline $timeline,
        private RequestMatching $matching,
        private RequestClosure $closure,
        private NotificationDispatcher $notifications,
        private AnalyticsRecorder $analytics,
    ) {}

    /**
     * FR-REQ-01/02: create a request in `pending_review` with a reference.
     *
     * @param  array<string, mixed>  $criteria
     *
     * @throws PropertyRequestException
     */
    public function submit(User $seeker, array $criteria, ?CarbonImmutable $now = null): PropertyRequest
    {
        $now ??= CarbonImmutable::now();
        $criteria = $this->normalize(array_intersect_key($criteria, array_flip(self::CRITERIA_FIELDS)), null);

        return DB::transaction(function () use ($seeker, $criteria, $now): PropertyRequest {
            User::query()->whereKey($seeker->id)->lockForUpdate()->firstOrFail();

            $openCount = PropertyRequest::query()->where('seeker_user_id', $seeker->id)->open()->count();
            if ($openCount >= PropertyRequest::MAX_OPEN_PER_SEEKER) {
                throw PropertyRequestException::openRequestLimitReached();
            }

            $request = new PropertyRequest;
            $request->forceFill($criteria + [
                'reference' => $this->newReference($now),
                'seeker_user_id' => $seeker->id,
                'status' => PropertyRequest::STATUS_PENDING_REVIEW,
                'last_activity_at' => $now,
            ])->save();

            $this->timeline->record($request, 'request.submitted', PropertyRequestEvent::ACTOR_SEEKER, $seeker->id, [],
                null, PropertyRequest::STATUS_PENDING_REVIEW, true, $now);

            $this->analytics->record('request.submitted', 'request.submitted:'.$request->id, [
                'purpose_id' => $request->purpose_id,
                'property_type_id' => $request->property_type_id,
                'region_id' => $request->region_id,
                'budget_currency' => $request->budget_currency,
            ], $request->id, $now);

            return $request;
        });
    }

    /**
     * FR-REQ-03 AC-3 / UC-13: edit a request. Changing a basic criterion of an
     * accepted request returns it to review; the timeline keeps every step.
     *
     * @param  array<string, mixed>  $changes
     *
     * @throws PropertyRequestException
     */
    public function update(User $seeker, string $requestId, array $changes, ?CarbonImmutable $now = null): PropertyRequest
    {
        $now ??= CarbonImmutable::now();

        return DB::transaction(function () use ($seeker, $requestId, $changes, $now): PropertyRequest {
            $request = $this->lockOwned($seeker, $requestId);
            if (! $request->isOpen()) {
                throw PropertyRequestException::notEditable();
            }

            $changes = $this->normalize(array_intersect_key($changes, array_flip(self::CRITERIA_FIELDS)), $request);
            $changed = [];
            foreach ($changes as $field => $value) {
                if ($this->differs($field, $request->getAttribute($field), $value)) {
                    $changed[] = $field;
                }
            }
            if ($changed === []) {
                return $request;
            }

            $from = $request->status;
            $returnsToReview = $request->isAccepted() && array_intersect($changed, PropertyRequest::BASIC_FIELDS) !== [];

            $request->forceFill(array_intersect_key($changes, array_flip($changed)));
            if ($returnsToReview) {
                $request->status = PropertyRequest::STATUS_PENDING_REVIEW;
            }
            $request->recordActivity($now);
            $request->save();

            $event = $this->timeline->record($request, 'request.updated', PropertyRequestEvent::ACTOR_SEEKER, $seeker->id,
                ['fields' => $changed], null, null, true, $now);

            if ($returnsToReview) {
                $this->timeline->record($request, 'request.returned_to_review', PropertyRequestEvent::ACTOR_SYSTEM, null,
                    ['fields' => array_values(array_intersect($changed, PropertyRequest::BASIC_FIELDS))],
                    $from, PropertyRequest::STATUS_PENDING_REVIEW, true, $now);
                $this->matching->deactivateForRequest($request, 'criteria_changed', $now);
            } elseif ($request->isAccepted()) {
                $this->matching->refreshForRequest($request, $now);
            }

            $this->notifyAssignee($request, 'request.updated_by_seeker', 'request.updated:'.$event->id);

            return $request;
        });
    }

    /**
     * FR-REQ-03 AC-4: close with one of the three seeker reasons. Repeating the
     * close on an already closed request returns it unchanged.
     *
     * @throws PropertyRequestException
     */
    public function close(User $seeker, string $requestId, string $reason, ?string $note = null, ?CarbonImmutable $now = null): PropertyRequest
    {
        $now ??= CarbonImmutable::now();

        return DB::transaction(function () use ($seeker, $requestId, $reason, $note, $now): PropertyRequest {
            $request = $this->lockOwned($seeker, $requestId);
            if ($request->status === PropertyRequest::STATUS_CLOSED) {
                return $request;
            }
            if (! $request->isOpen()) {
                throw PropertyRequestException::invalidTransition();
            }

            $event = $this->closure->close($request, $reason, $note, PropertyRequest::CLOSED_BY_SEEKER,
                PropertyRequestEvent::ACTOR_SEEKER, $seeker->id, $now);
            $this->notifyAssignee($request, 'request.closed_by_seeker', 'request.closed:'.$event->id);

            return $request;
        });
    }

    /**
     * FR-REQ-06 AC-2 / UC-15: "yes" restarts the activity clock, "no" closes
     * the request as no longer searching.
     *
     * @throws PropertyRequestException
     */
    public function answerContinuation(User $seeker, string $requestId, bool $stillSearching, ?CarbonImmutable $now = null): PropertyRequest
    {
        $now ??= CarbonImmutable::now();

        return DB::transaction(function () use ($seeker, $requestId, $stillSearching, $now): PropertyRequest {
            $request = $this->lockOwned($seeker, $requestId);
            if (! $request->hasPendingContinuationQuestion()) {
                throw PropertyRequestException::noPendingContinuationQuestion();
            }

            if ($stillSearching) {
                $request->recordActivity($now);
                $request->save();
                $this->timeline->record($request, 'request.continuation_confirmed', PropertyRequestEvent::ACTOR_SEEKER, $seeker->id,
                    [], null, null, true, $now);

                return $request;
            }

            $event = $this->closure->close($request, PropertyRequest::CLOSURE_NO_LONGER_SEARCHING, null,
                PropertyRequest::CLOSED_BY_SEEKER, PropertyRequestEvent::ACTOR_SEEKER, $seeker->id, $now);
            $this->notifyAssignee($request, 'request.closed_by_seeker', 'request.closed:'.$event->id);

            return $request;
        });
    }

    /** The seeker's own request, or a 404 for anyone else's (no IDOR). */
    public function findOwned(User $seeker, string $requestId): PropertyRequest
    {
        return PropertyRequest::query()->where('seeker_user_id', $seeker->id)->whereKey($requestId)->firstOrFail();
    }

    private function lockOwned(User $seeker, string $requestId): PropertyRequest
    {
        return PropertyRequest::query()->where('seeker_user_id', $seeker->id)->whereKey($requestId)->lockForUpdate()->firstOrFail();
    }

    /**
     * Derive the region from a chosen neighborhood and drop a rent duration
     * once the effective purpose is no longer rent (FR-REQ-01 AC-2).
     *
     * @param  array<string, mixed>  $criteria
     * @return array<string, mixed>
     */
    private function normalize(array $criteria, ?PropertyRequest $current): array
    {
        $neighborhoodId = array_key_exists('neighborhood_id', $criteria) ? $criteria['neighborhood_id'] : $current?->neighborhood_id;
        if (is_string($neighborhoodId) && array_key_exists('neighborhood_id', $criteria)) {
            $regionId = Neighborhood::query()->whereKey($neighborhoodId)->value('region_id');
            if (is_string($regionId)) {
                $criteria['region_id'] = $regionId;
            }
        }

        $purposeId = $criteria['purpose_id'] ?? $current?->purpose_id;
        $purposeCode = is_string($purposeId) ? PropertyPurpose::query()->whereKey($purposeId)->value('code') : null;
        if ($purposeCode !== 'rent' && ($current?->rent_duration_months !== null || array_key_exists('rent_duration_months', $criteria))) {
            $criteria['rent_duration_months'] = null;
        }

        if ($current === null) {
            foreach (self::CRITERIA_FIELDS as $field) {
                $criteria[$field] ??= null;
            }
        }

        return $criteria;
    }

    private function differs(string $field, mixed $current, mixed $new): bool
    {
        if ($current === null || $new === null) {
            return $current !== $new;
        }
        if (in_array($field, ['budget_min', 'budget_max'], true)) {
            return bccomp((string) $current, (string) $new, 4) !== 0;
        }
        if (in_array($field, ['rooms', 'area_sqm', 'floor', 'rent_duration_months'], true)) {
            return (int) $current !== (int) $new;
        }

        return (string) $current !== (string) $new;
    }

    /** Human reference such as REQ-261205-7KQ2XM, unique by index and checked here. */
    private function newReference(CarbonImmutable $now): string
    {
        do {
            $suffix = '';
            for ($i = 0; $i < 6; $i++) {
                $suffix .= self::REFERENCE_ALPHABET[random_int(0, strlen(self::REFERENCE_ALPHABET) - 1)];
            }
            $reference = 'REQ-'.$now->format('ymd').'-'.$suffix;
        } while (PropertyRequest::query()->where('reference', $reference)->exists());

        return $reference;
    }

    private function notifyAssignee(PropertyRequest $request, string $type, string $dedupeKey): void
    {
        if ($request->assigned_staff_id === null) {
            return;
        }

        $this->notifications->toStaff($request->assigned_staff_id, $type, [
            'request_id' => $request->id,
            'reference' => $request->reference,
        ], $dedupeKey);
    }
}
