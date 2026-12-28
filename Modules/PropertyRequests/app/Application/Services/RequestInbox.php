<?php

namespace Modules\PropertyRequests\Application\Services;

use App\Shared\Contracts\AnalyticsRecorder;
use App\Shared\Contracts\AuditRecorder;
use App\Shared\Contracts\NotificationDispatcher;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Modules\Identity\Application\Services\CustomerAdministration;
use Modules\Identity\Infrastructure\Persistence\Models\StaffUser;
use Modules\Identity\Infrastructure\Persistence\Models\User;
use Modules\PropertyRequests\Domain\Exceptions\PropertyRequestException;
use Modules\PropertyRequests\Infrastructure\Persistence\Models\PropertyRequest;
use Modules\PropertyRequests\Infrastructure\Persistence\Models\PropertyRequestEvent;

/**
 * FR-ADM-02 / UC-37 / UC-38 staff actions on the requests inbox.
 *
 * The caller passes a request already resolved through
 * {@see StaffRequestScope}; each action then locks that row, re-checks its
 * status and rejects an invalid transition with a 409 business error.
 */
final class RequestInbox
{
    public function __construct(
        private RequestTimeline $timeline,
        private RequestMatching $matching,
        private RequestClosure $closure,
        private NotificationDispatcher $notifications,
        private AnalyticsRecorder $analytics,
        private AuditRecorder $audit,
        private CustomerAdministration $customers,
        private RequestSummary $summary,
    ) {}

    /**
     * Pending review → searching. The first acceptance is the BR-38 "genuine
     * request" fact and starts first-offer latency; it is recorded once per
     * request even if an edit later sends it back to review.
     *
     * @throws PropertyRequestException
     */
    public function accept(StaffUser $staff, PropertyRequest $request, ?CarbonImmutable $now = null, bool $claimIfUnassigned = false): PropertyRequest
    {
        $now ??= CarbonImmutable::now();

        return DB::transaction(function () use ($staff, $request, $now, $claimIfUnassigned): PropertyRequest {
            $locked = $this->lock($request);
            if ($locked->status !== PropertyRequest::STATUS_PENDING_REVIEW) {
                throw PropertyRequestException::invalidTransition();
            }

            $locked->forceFill([
                'status' => PropertyRequest::STATUS_SEARCHING,
                'accepted_at' => $locked->accepted_at ?? $now,
                'accepted_by' => $locked->accepted_by ?? $staff->id,
            ]);
            $claimed = $claimIfUnassigned && $locked->assigned_staff_id === null;
            if ($claimed) {
                $locked->forceFill(['assigned_staff_id' => $staff->id, 'assigned_at' => $now]);
            }
            $locked->recordActivity($now);
            $locked->save();

            if ($claimed) {
                $this->timeline->record($locked, 'request.assigned', PropertyRequestEvent::ACTOR_STAFF, $staff->id,
                    ['assignee_id' => $staff->id, 'previous_assignee_id' => null, 'claimed_on_accept' => true], null, null, false, $now);
            }

            $event = $this->timeline->record($locked, 'request.accepted', PropertyRequestEvent::ACTOR_STAFF, $staff->id, [],
                PropertyRequest::STATUS_PENDING_REVIEW, PropertyRequest::STATUS_SEARCHING, true, $now);

            $this->matching->refreshForRequest($locked, $now);

            $this->analytics->record('request.accepted', 'request.accepted:'.$locked->id, [
                'purpose_id' => $locked->purpose_id,
                'property_type_id' => $locked->property_type_id,
                'region_id' => $locked->region_id,
                'budget_currency' => $locked->budget_currency,
                'accepted_by' => $staff->id,
            ], $locked->id, $now);

            $this->notifications->toCustomer($locked->seeker_user_id, 'request.accepted', $this->requestData($locked), 'request.accepted:'.$event->id);
            $this->audit->record('property_request.accepted', $staff, 'property_request', $locked->id,
                [], ['status' => PropertyRequest::STATUS_PENDING_REVIEW], ['status' => PropertyRequest::STATUS_SEARCHING]);

            return $locked;
        });
    }

    /**
     * Pending review → rejected with a recorded reason the seeker can see
     * (UC-37 A1, FR-REQ-03 AC-2).
     *
     * @throws PropertyRequestException
     */
    public function reject(StaffUser $staff, PropertyRequest $request, string $reasonCode, ?string $note, ?CarbonImmutable $now = null): PropertyRequest
    {
        $now ??= CarbonImmutable::now();

        return DB::transaction(function () use ($staff, $request, $reasonCode, $note, $now): PropertyRequest {
            $locked = $this->lock($request);
            if ($locked->status !== PropertyRequest::STATUS_PENDING_REVIEW) {
                throw PropertyRequestException::invalidTransition();
            }

            $locked->forceFill([
                'status' => PropertyRequest::STATUS_REJECTED,
                'rejection_reason_code' => $reasonCode,
                'rejection_note' => $note,
                'rejected_at' => $now,
                'rejected_by' => $staff->id,
                'continuation_asked_at' => null,
            ])->save();

            $event = $this->timeline->record($locked, 'request.rejected', PropertyRequestEvent::ACTOR_STAFF, $staff->id,
                ['reason_code' => $reasonCode, 'note' => $note], PropertyRequest::STATUS_PENDING_REVIEW, PropertyRequest::STATUS_REJECTED, true, $now);

            /** The card reads «انرفض طلبك «شقة للإيجار في المالكي»» (screen 1:10441); the reason stays in data. */
            $label = PropertyRequest::rejectionLabel($reasonCode);
            $this->notifications->toCustomer($locked->seeker_user_id, 'request.rejected', $this->requestData($locked) + [
                'reason_code' => $reasonCode,
                'reason_ar' => $note !== null && $note !== '' ? $label['ar'].' — '.$note : $label['ar'],
                'reason_en' => $note !== null && $note !== '' ? $label['en'].' — '.$note : $label['en'],
                ...$this->summary->notificationData($locked),
            ], 'request.rejected:'.$event->id);
            $this->audit->record('property_request.rejected', $staff, 'property_request', $locked->id,
                ['reason_code' => $reasonCode], ['status' => PropertyRequest::STATUS_PENDING_REVIEW], ['status' => PropertyRequest::STATUS_REJECTED]);

            return $locked;
        });
    }

    /**
     * UC-37 A2 / FR-ADM-02 AC-1, GAP-003 decision: a duplicate still pending
     * review is merged into another open request of the same seeker. The
     * source becomes `closed` with reason `merged` and a link to the target,
     * so it leaves the open count and, never having been accepted, can never
     * be counted as a separate genuine request. Both timelines are kept.
     *
     * @throws PropertyRequestException
     */
    public function merge(StaffUser $staff, PropertyRequest $source, PropertyRequest $target, ?CarbonImmutable $now = null): PropertyRequest
    {
        $now ??= CarbonImmutable::now();
        if ($source->id === $target->id) {
            throw PropertyRequestException::mergeSameRequest();
        }

        return DB::transaction(function () use ($staff, $source, $target, $now): PropertyRequest {
            // Lock in a stable order so two opposite merges cannot deadlock.
            $ids = [$source->id, $target->id];
            sort($ids);
            $locked = PropertyRequest::query()->whereKey($ids)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $lockedSource = $locked->get($source->id);
            $lockedTarget = $locked->get($target->id);
            if (! $lockedSource instanceof PropertyRequest || ! $lockedTarget instanceof PropertyRequest) {
                throw PropertyRequestException::invalidTransition();
            }

            if ($lockedSource->seeker_user_id !== $lockedTarget->seeker_user_id) {
                throw PropertyRequestException::mergeDifferentSeeker();
            }
            if ($lockedSource->status !== PropertyRequest::STATUS_PENDING_REVIEW) {
                throw PropertyRequestException::mergeSourceNotPending();
            }
            if (! $lockedTarget->isOpen()) {
                throw PropertyRequestException::mergeTargetNotOpen();
            }

            $lockedSource->forceFill([
                'status' => PropertyRequest::STATUS_CLOSED,
                'closure_reason' => PropertyRequest::CLOSURE_MERGED,
                'closed_by_type' => PropertyRequest::CLOSED_BY_STAFF,
                'closed_at' => $now,
                'merged_into_id' => $lockedTarget->id,
                'continuation_asked_at' => null,
            ])->save();

            $this->timeline->record($lockedSource, 'request.merged_into', PropertyRequestEvent::ACTOR_STAFF, $staff->id,
                ['target_request_id' => $lockedTarget->id, 'target_reference' => $lockedTarget->reference],
                PropertyRequest::STATUS_PENDING_REVIEW, PropertyRequest::STATUS_CLOSED, true, $now);
            $this->timeline->record($lockedTarget, 'request.merged_from', PropertyRequestEvent::ACTOR_STAFF, $staff->id,
                ['source_request_id' => $lockedSource->id, 'source_reference' => $lockedSource->reference], null, null, true, $now);

            $this->audit->record('property_request.merged', $staff, 'property_request', $lockedSource->id,
                ['target_request_id' => $lockedTarget->id], ['status' => PropertyRequest::STATUS_PENDING_REVIEW],
                ['status' => PropertyRequest::STATUS_CLOSED, 'closure_reason' => PropertyRequest::CLOSURE_MERGED]);

            return $lockedTarget;
        });
    }

    /**
     * UC-37 step 5: assign (or reassign) an open request to a staff member who
     * can work requests, and notify them (FR-NTF-05).
     *
     * @throws PropertyRequestException
     */
    public function assign(StaffUser $staff, PropertyRequest $request, StaffUser $assignee, ?CarbonImmutable $now = null): PropertyRequest
    {
        $now ??= CarbonImmutable::now();

        if ($assignee->status !== 'active'
            || ! ($assignee->checkPermissionTo('requests.view', 'staff') || $assignee->checkPermissionTo('requests.view_all', 'staff'))) {
            throw PropertyRequestException::assigneeNotEligible();
        }

        return DB::transaction(function () use ($staff, $request, $assignee, $now): PropertyRequest {
            $locked = $this->lock($request);
            if (! $locked->isOpen()) {
                throw PropertyRequestException::invalidTransition();
            }
            if ($locked->assigned_staff_id === $assignee->id) {
                return $locked;
            }

            $previous = $locked->assigned_staff_id;
            $locked->forceFill(['assigned_staff_id' => $assignee->id, 'assigned_at' => $now])->save();

            $event = $this->timeline->record($locked, 'request.assigned', PropertyRequestEvent::ACTOR_STAFF, $staff->id,
                ['assignee_id' => $assignee->id, 'previous_assignee_id' => $previous], null, null, false, $now);

            $this->notifications->toStaff($assignee->id, 'request.assigned', $this->requestData($locked), 'request.assigned:'.$event->id);
            $this->audit->record('property_request.assigned', $staff, 'property_request', $locked->id,
                [], ['assigned_staff_id' => $previous], ['assigned_staff_id' => $assignee->id]);

            return $locked;
        });
    }

    /** FR-ADM-02 AC-4: an internal note, never visible to the seeker. */
    public function addNote(StaffUser $staff, PropertyRequest $request, string $body, ?CarbonImmutable $now = null): PropertyRequestEvent
    {
        $event = $this->timeline->record($request, 'note.added', PropertyRequestEvent::ACTOR_STAFF, $staff->id,
            ['body' => $body], null, null, false, $now);
        $this->audit->record('property_request.note_added', $staff, 'property_request', $request->id);

        return $event;
    }

    /**
     * UC-38 step 7: the follow-up employee closes the request with a reason.
     *
     * @throws PropertyRequestException
     */
    public function close(StaffUser $staff, PropertyRequest $request, string $reason, ?string $note, ?CarbonImmutable $now = null): PropertyRequest
    {
        $now ??= CarbonImmutable::now();

        return DB::transaction(function () use ($staff, $request, $reason, $note, $now): PropertyRequest {
            $locked = $this->lock($request);
            if ($locked->status === PropertyRequest::STATUS_CLOSED) {
                return $locked;
            }
            if (! $locked->isOpen()) {
                throw PropertyRequestException::invalidTransition();
            }

            $from = $locked->status;
            $event = $this->closure->close($locked, $reason, $note, PropertyRequest::CLOSED_BY_STAFF,
                PropertyRequestEvent::ACTOR_STAFF, $staff->id, $now);
            $this->notifications->toCustomer($locked->seeker_user_id, 'request.closed', $this->requestData($locked), 'request.closed:'.$event->id);
            $this->audit->record('property_request.closed', $staff, 'property_request', $locked->id,
                ['reason' => $reason], ['status' => $from], ['status' => PropertyRequest::STATUS_CLOSED]);

            return $locked;
        });
    }

    /**
     * UC-38 A1 / BR-34: reveal the seeker's number for an in-scope request.
     * The Identity service writes the sensitive-access record before the
     * number is released.
     */
    public function revealSeekerPhone(StaffUser $staff, PropertyRequest $request, string $purpose): string
    {
        $seeker = User::query()->findOrFail($request->seeker_user_id);
        $phone = $this->customers->revealPhone($staff, $seeker, mb_substr('Property request '.$request->reference.': '.$purpose, 0, 500));
        $this->timeline->record($request, 'seeker_phone.revealed', PropertyRequestEvent::ACTOR_STAFF, $staff->id, [], null, null, false);

        return $phone;
    }

    /** The assigned employee has opened the request: their response counter resets. */
    public function acknowledgeResponses(StaffUser $staff, PropertyRequest $request, ?CarbonImmutable $now = null): void
    {
        if ($request->assigned_staff_id !== $staff->id) {
            return;
        }

        PropertyRequest::query()->whereKey($request->id)->update(['responses_acknowledged_at' => $now ?? CarbonImmutable::now()]);
    }

    private function lock(PropertyRequest $request): PropertyRequest
    {
        return PropertyRequest::query()->whereKey($request->id)->lockForUpdate()->firstOrFail();
    }

    /** @return array<string, string> */
    private function requestData(PropertyRequest $request): array
    {
        return ['request_id' => $request->id, 'reference' => $request->reference];
    }
}
