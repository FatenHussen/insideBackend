<?php

namespace Modules\Services\Application\Services;

use App\Shared\Contracts\AnalyticsRecorder;
use App\Shared\Contracts\AuditRecorder;
use App\Shared\Contracts\NotificationDispatcher;
use App\Shared\Http\ApiResponse;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Modules\Audit\Infrastructure\Persistence\Models\SensitiveAccessLog;
use Modules\Identity\Infrastructure\Persistence\Models\StaffUser;
use Modules\Identity\Infrastructure\Persistence\Models\User;
use Modules\Services\Domain\Exceptions\ServiceRequestException;
use Modules\Services\Domain\ServiceRequestStatus;
use Modules\Services\Infrastructure\Persistence\Models\ServiceRequest;
use Modules\Services\Infrastructure\Persistence\Models\ServiceRequestNote;
use Modules\Services\Infrastructure\Persistence\Models\ServiceRequestStatusChange;
use Modules\Services\Infrastructure\Persistence\Models\ServiceType;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Lifecycle of a value-added service request (FR-SRV-01/02, FR-ADM-08,
 * UC-16/44, BR-28).
 *
 * Every mutation locks the request row, so two concurrent status changes or
 * claims serialize and the loser sees the winner's state. Each status change
 * writes one history row, and that row's id is the deduplication key of the
 * requester notification (FR-NTF-04) and of the analytics event.
 */
final class ServiceRequestWorkflow
{
    private const REFERENCE_ALPHABET = '23456789ABCDEFGHJKLMNPQRSTUVWXYZ';

    private const REFERENCE_ATTEMPTS = 5;

    public function __construct(
        private ServiceRequestAccess $access,
        private AuditRecorder $audit,
        private NotificationDispatcher $notifications,
        private AnalyticsRecorder $analytics,
    ) {}

    /**
     * FR-SRV-01 AC-2: the request receives a human reference and status `new`.
     *
     * @param  array{service_type_id: string, listing_id?: string|null, region_id: string, note?: string|null, preferred_contact_time?: string|null}  $data
     */
    public function submit(User $customer, array $data): ServiceRequest
    {
        for ($attempt = 1; ; $attempt++) {
            try {
                return DB::transaction(fn (): ServiceRequest => $this->createRequest($customer, $data));
            } catch (UniqueConstraintViolationException $exception) {
                if ($attempt >= self::REFERENCE_ATTEMPTS) {
                    throw $exception;
                }
            }
        }
    }

    /** UC-16 A2: the requester may cancel before execution. */
    public function cancelByCustomer(User $customer, ServiceRequest $request, ?string $reason): ServiceRequest
    {
        return DB::transaction(function () use ($customer, $request, $reason): ServiceRequest {
            $locked = $this->lock($request);

            if ($locked->requester_user_id !== $customer->id) {
                throw new NotFoundHttpException;
            }

            if ($locked->status->isTerminal()) {
                throw ServiceRequestException::notCancellable();
            }

            $this->transition($locked, ServiceRequestStatus::Cancelled, ServiceRequest::ACTOR_CUSTOMER, $customer->id, $reason);

            if ($locked->assigned_staff_id !== null) {
                $this->notifications->toStaff($locked->assigned_staff_id, 'service_request.cancelled_by_customer', [
                    'service_request_id' => $locked->id, 'reference' => $locked->reference,
                ], 'service_request.cancelled_by_customer:'.$locked->id);
            }

            return $locked;
        });
    }

    /**
     * UC-44 step 2: a support member takes an unassigned request. Losing a
     * race for a request that was in the caller's pool reads as a conflict,
     * not as a missing record.
     */
    public function claim(StaffUser $staff, ServiceRequest $request): ServiceRequest
    {
        return DB::transaction(function () use ($staff, $request): ServiceRequest {
            $locked = $this->lock($request);

            if (! $this->access->canViewAll($staff) && ! $staff->can('service_requests.view')) {
                throw new NotFoundHttpException;
            }

            if ($locked->status->isTerminal()) {
                throw ServiceRequestException::closed();
            }

            if ($locked->assigned_staff_id === $staff->id) {
                return $locked;
            }

            if ($locked->assigned_staff_id !== null) {
                throw ServiceRequestException::alreadyAssigned();
            }

            $locked->forceFill(['assigned_staff_id' => $staff->id, 'assigned_at' => now()])->save();
            $this->audit->record('service_request.claimed', $staff, 'service_request', $locked->id, [], ['assigned_staff_id' => null], ['assigned_staff_id' => $staff->id]);

            return $locked;
        });
    }

    /** FR-ADM-08 AC-1: assign or reassign to a staff member who works the queue. */
    public function assign(StaffUser $actor, ServiceRequest $request, StaffUser $assignee): ServiceRequest
    {
        if (! $this->access->canBeAssigned($assignee)) {
            throw ServiceRequestException::invalidAssignee();
        }

        return DB::transaction(function () use ($actor, $request, $assignee): ServiceRequest {
            $locked = $this->lock($request);

            if ($locked->status->isTerminal()) {
                throw ServiceRequestException::closed();
            }

            if ($locked->assigned_staff_id === $assignee->id) {
                return $locked;
            }

            $previous = $locked->assigned_staff_id;
            $assignedAt = CarbonImmutable::now();
            $locked->forceFill(['assigned_staff_id' => $assignee->id, 'assigned_at' => $assignedAt])->save();
            $this->audit->record('service_request.assigned', $actor, 'service_request', $locked->id, [], ['assigned_staff_id' => $previous], ['assigned_staff_id' => $assignee->id]);

            if ($assignee->id !== $actor->id) {
                $this->notifications->toStaff($assignee->id, 'service_request.assigned', [
                    'service_request_id' => $locked->id, 'reference' => $locked->reference,
                ], 'service_request.assigned:'.$locked->id.':'.$assignee->id.':'.$assignedAt->format('Uu'));
            }

            return $locked;
        });
    }

    /**
     * UC-44 step 4 and A1: the assignee moves the request forward or cancels
     * it with a reason. Scheduling records the agreed appointment.
     */
    public function changeStatus(StaffUser $staff, ServiceRequest $request, ServiceRequestStatus $target, ?string $note, ?CarbonImmutable $scheduledAt = null): ServiceRequest
    {
        if ($target === ServiceRequestStatus::Scheduled && $scheduledAt === null) {
            throw ServiceRequestException::scheduleRequired();
        }

        return DB::transaction(function () use ($staff, $request, $target, $note, $scheduledAt): ServiceRequest {
            $locked = $this->lock($request);
            $this->ensureCanAct($staff, $locked);
            $from = $locked->status;
            $change = $this->transition($locked, $target, ServiceRequest::ACTOR_STAFF, $staff->id, $note, $scheduledAt);
            $this->audit->record('service_request.status_changed', $staff, 'service_request', $locked->id,
                ['history_id' => $change->id], ['status' => $from->value], ['status' => $target->value]);

            return $locked;
        });
    }

    /**
     * Moves the appointment of a scheduled request. The change is kept in the
     * status history (scheduled → scheduled, with the reason), audited, and the
     * requester is notified once per change. Repeating the same appointment
     * changes nothing and notifies nobody.
     */
    public function reschedule(StaffUser $staff, ServiceRequest $request, CarbonImmutable $scheduledAt, string $reason): ServiceRequest
    {
        return DB::transaction(function () use ($staff, $request, $scheduledAt, $reason): ServiceRequest {
            $locked = $this->lock($request);
            $this->ensureCanAct($staff, $locked);
            if ($locked->status !== ServiceRequestStatus::Scheduled) {
                throw ServiceRequestException::notScheduled();
            }
            $previous = $locked->scheduled_at;
            if ($previous !== null && $previous->equalTo($scheduledAt)) {
                return $locked;
            }

            $now = CarbonImmutable::now();
            $locked->scheduled_at = $scheduledAt;
            $locked->save();

            $change = new ServiceRequestStatusChange;
            $change->forceFill([
                'service_request_id' => $locked->id,
                'from_status' => ServiceRequestStatus::Scheduled->value,
                'to_status' => ServiceRequestStatus::Scheduled->value,
                'actor_type' => ServiceRequest::ACTOR_STAFF,
                'actor_id' => $staff->id,
                'note' => $reason,
                'occurred_at' => $now,
            ])->save();

            $this->notifications->toCustomer($locked->requester_user_id, 'service_request.rescheduled', [
                'service_request_id' => $locked->id,
                'reference' => $locked->reference,
                'service_code' => $locked->serviceType->code,
                'scheduled_at' => $scheduledAt->toISOString(),
            ], 'service_request.rescheduled:'.$change->id);
            $this->audit->record('service_request.rescheduled', $staff, 'service_request', $locked->id,
                ['history_id' => $change->id, 'reason' => $reason],
                ['scheduled_at' => $previous?->toISOString()], ['scheduled_at' => $scheduledAt->toISOString()]);

            return $locked;
        });
    }

    public function addNote(StaffUser $staff, ServiceRequest $request, string $body): ServiceRequestNote
    {
        return DB::transaction(function () use ($staff, $request, $body): ServiceRequestNote {
            $locked = $this->lock($request);
            $this->ensureCanAct($staff, $locked);

            $note = new ServiceRequestNote;
            $note->forceFill(['service_request_id' => $locked->id, 'staff_id' => $staff->id, 'body' => $body])->save();
            $this->audit->record('service_request.note_added', $staff, 'service_request', $locked->id, ['note_id' => $note->id]);

            return $note;
        });
    }

    /**
     * UC-44 step 2: the assigned support member reveals the requester's number.
     * The access record is written in the same transaction as the release, so
     * no number is returned without its log (FR-ADM-12 AC-2, BR-34).
     */
    public function revealRequesterPhone(StaffUser $staff, ServiceRequest $request, string $purpose): string
    {
        return DB::transaction(function () use ($staff, $request, $purpose): string {
            $locked = $this->lock($request);
            $this->ensureCanAct($staff, $locked);
            $requester = User::query()->findOrFail($locked->requester_user_id);

            $record = new SensitiveAccessLog;
            $record->forceFill([
                'actor_type' => $staff->getMorphClass(),
                'actor_id' => $staff->id,
                'target_type' => 'customer',
                'target_id' => $requester->id,
                'field' => 'phone',
                'purpose' => $purpose,
                'request_id' => ApiResponse::requestId(request()),
                'metadata' => ['service_request_id' => $locked->id],
                'occurred_at' => now(),
            ])->save();
            $this->audit->record('service_request.requester_phone_revealed', $staff, 'service_request', $locked->id,
                ['purpose' => $purpose, 'customer_id' => $requester->id]);

            return $requester->phone;
        });
    }

    /** @param array{service_type_id: string, listing_id?: string|null, region_id: string, note?: string|null, preferred_contact_time?: string|null} $data */
    private function createRequest(User $customer, array $data): ServiceRequest
    {
        $request = new ServiceRequest;
        $request->forceFill([
            'reference' => $this->newReference(),
            'requester_user_id' => $customer->id,
            'service_type_id' => $data['service_type_id'],
            'listing_id' => $data['listing_id'] ?? null,
            'region_id' => $data['region_id'],
            'note' => $data['note'] ?? null,
            'preferred_contact_time' => $data['preferred_contact_time'] ?? null,
            'status' => ServiceRequestStatus::New,
        ])->save();

        $created = new ServiceRequestStatusChange;
        $created->forceFill([
            'service_request_id' => $request->id,
            'from_status' => null,
            'to_status' => ServiceRequestStatus::New->value,
            'actor_type' => ServiceRequest::ACTOR_CUSTOMER,
            'actor_id' => $customer->id,
            'occurred_at' => now(),
        ])->save();

        $serviceType = ServiceType::query()->findOrFail($data['service_type_id']);
        $this->analytics->record('service_request.created', 'service_request.created:'.$request->id, [
            'service_type' => $serviceType->code,
            'region_id' => $request->region_id,
            'has_listing' => $request->listing_id !== null,
        ], $request->id);

        return $request;
    }

    /**
     * Applies one transition, writes its history row and notifies the
     * requester exactly once for it (FR-SRV-02, FR-NTF-04, FR-ADM-08 AC-2).
     * Contacted stamps when support reached the requester; scheduled stores
     * the appointment.
     */
    private function transition(
        ServiceRequest $locked,
        ServiceRequestStatus $target,
        string $actorType,
        string $actorId,
        ?string $note,
        ?CarbonImmutable $scheduledAt = null,
    ): ServiceRequestStatusChange {
        $from = $locked->status;

        if (! $from->canTransitionTo($target)) {
            throw ServiceRequestException::invalidTransition($from->value, $target->value);
        }

        $now = CarbonImmutable::now();
        $locked->status = $target;

        if ($target === ServiceRequestStatus::Contacted) {
            $locked->contacted_at = $now;
        }

        if ($target === ServiceRequestStatus::Scheduled) {
            $locked->scheduled_at = $scheduledAt;
        }

        if ($target === ServiceRequestStatus::Executed) {
            $locked->executed_at = $now;
        }

        if ($target === ServiceRequestStatus::Cancelled) {
            $locked->forceFill(['cancelled_at' => $now, 'cancelled_by_type' => $actorType, 'cancellation_reason' => $note]);
        }

        $locked->save();

        $change = new ServiceRequestStatusChange;
        $change->forceFill([
            'service_request_id' => $locked->id,
            'from_status' => $from->value,
            'to_status' => $target->value,
            'actor_type' => $actorType,
            'actor_id' => $actorId,
            'note' => $note,
            'occurred_at' => $now,
        ])->save();

        $this->notifications->toCustomer($locked->requester_user_id, 'service_request.status_changed', [
            'service_request_id' => $locked->id,
            'reference' => $locked->reference,
            'service_code' => $locked->serviceType->code,
            'service_ar' => $locked->serviceType->name_ar,
            'service_en' => $locked->serviceType->name_en,
            'status' => $target->value,
            'status_ar' => $target->labelAr(),
            'status_en' => $target->labelEn(),
            'status_phrase_ar' => $target->noticeAr(),
            'status_phrase_en' => $target->noticeEn(),
            'scheduled_at' => $locked->scheduled_at?->toISOString(),
        ], 'service_request.status_changed:'.$change->id);

        $this->analytics->record('service_request.status_changed', 'service_request.status_changed:'.$change->id, [
            'from_status' => $from->value,
            'to_status' => $target->value,
            'actor_type' => $actorType,
        ], $locked->id, $now);

        return $change;
    }

    /**
     * Out-of-scope requests read as not found; an unassigned request in the
     * caller's pool must be claimed before it can be worked.
     */
    private function ensureCanAct(StaffUser $staff, ServiceRequest $locked): void
    {
        if (! $this->access->canView($staff, $locked)) {
            throw new NotFoundHttpException;
        }

        if (! $this->access->canAct($staff, $locked)) {
            throw ServiceRequestException::claimRequired();
        }
    }

    private function lock(ServiceRequest $request): ServiceRequest
    {
        return ServiceRequest::query()->whereKey($request->id)->lockForUpdate()->firstOrFail();
    }

    /** A short reference such as SRV-261205-7KQ2MX, readable over the phone (UC-44 step 3). */
    private function newReference(): string
    {
        $suffix = '';
        $alphabetLength = strlen(self::REFERENCE_ALPHABET);

        for ($index = 0; $index < 6; $index++) {
            $suffix .= self::REFERENCE_ALPHABET[random_int(0, $alphabetLength - 1)];
        }

        return 'SRV-'.now()->format('ymd').'-'.$suffix;
    }
}
