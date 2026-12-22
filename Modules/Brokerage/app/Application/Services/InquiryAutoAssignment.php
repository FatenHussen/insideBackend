<?php

namespace Modules\Brokerage\Application\Services;

use App\Shared\Contracts\AuditRecorder;
use App\Shared\Contracts\NotificationDispatcher;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Brokerage\Infrastructure\Persistence\Models\BrokerageInquiry;
use Modules\Brokerage\Infrastructure\Persistence\Models\BrokerageInquiryActivity;
use Modules\Identity\Infrastructure\Persistence\Models\StaffUser;

/**
 * FR-ADM-03 optional automatic distribution of new inquiries, switched by
 * `brokerage.auto_assign_inquiries` (off by default).
 *
 * The pool is every active staff member who follows inquiries up (holds
 * `inquiries.view` and `inquiries.update`) without distributing them (does
 * not hold `inquiries.assign`), so supervisors keep the manual queue. The
 * inquiry goes to the member with the fewest open assigned inquiries; a tie
 * goes to whoever received an inquiry least recently. With nobody in the
 * pool the inquiry stays unassigned for manual assignment.
 */
final class InquiryAutoAssignment
{
    public function __construct(
        private AuditRecorder $audit,
        private NotificationDispatcher $notifications,
    ) {}

    public function enabled(): bool
    {
        return (bool) config('brokerage.auto_assign_inquiries', false);
    }

    /**
     * Assign a new, still unassigned inquiry. Returns the assignee, or null
     * when the switch is off, the pool is empty, or the inquiry was already
     * assigned or closed in the meantime.
     */
    public function assignNew(BrokerageInquiry $inquiry, ?CarbonImmutable $now = null): ?StaffUser
    {
        if (! $this->enabled()) {
            return null;
        }

        $now ??= CarbonImmutable::now();
        $assignee = $this->leastLoaded();
        if (! $assignee instanceof StaffUser) {
            return null;
        }

        /** @var array{inquiry: BrokerageInquiry, activity: BrokerageInquiryActivity}|null $result */
        $result = DB::transaction(function () use ($inquiry, $assignee, $now): ?array {
            /** @var BrokerageInquiry $locked */
            $locked = BrokerageInquiry::query()->whereKey($inquiry->id)->lockForUpdate()->firstOrFail();
            if ($locked->assigned_staff_id !== null || $locked->isTerminal()) {
                return null;
            }

            $locked->forceFill(['assigned_staff_id' => $assignee->id, 'assigned_at' => $now])->save();
            $activity = BrokerageInquiryActivity::record($locked, BrokerageInquiryActivity::TYPE_ASSIGNED,
                BrokerageInquiryActivity::ACTOR_SYSTEM, null, ['assigned_staff_id' => $assignee->id], $now);
            $this->audit->record('inquiry.auto_assigned', null, 'brokerage_inquiry', $locked->id,
                ['strategy' => 'fewest_open_inquiries'], ['assigned_staff_id' => null], ['assigned_staff_id' => $assignee->id]);

            return ['inquiry' => $locked, 'activity' => $activity];
        });

        if ($result === null) {
            return null;
        }

        $inquiry->setRawAttributes($result['inquiry']->getAttributes(), true);
        $this->notifications->toStaff($assignee->id, 'inquiry.assigned', [
            'inquiry_id' => $result['inquiry']->id,
            'listing_reference' => $result['inquiry']->listing_reference,
        ], 'inquiry.assigned:'.$result['activity']->id);

        return $assignee;
    }

    private function leastLoaded(): ?StaffUser
    {
        /** @var Collection<int, StaffUser> $pool */
        $pool = StaffUser::query()
            ->where('status', 'active')
            ->orderBy('id')
            ->get()
            ->filter(fn (StaffUser $staff): bool => $staff->can('inquiries.view')
                && $staff->can('inquiries.update')
                && ! $staff->can('inquiries.assign'))
            ->values();
        if ($pool->isEmpty()) {
            return null;
        }

        $ids = $pool->pluck('id')->all();
        /** @var array<string, int> $open */
        $open = BrokerageInquiry::query()
            ->whereIn('assigned_staff_id', $ids)
            ->whereNotIn('stage', BrokerageInquiry::TERMINAL_STAGES)
            ->groupBy('assigned_staff_id')
            ->selectRaw('assigned_staff_id, count(*) as open_count')
            ->pluck('open_count', 'assigned_staff_id')
            ->map(fn (mixed $count): int => (int) $count)
            ->all();
        /** @var array<string, string> $lastAssigned */
        $lastAssigned = BrokerageInquiry::query()
            ->whereIn('assigned_staff_id', $ids)
            ->groupBy('assigned_staff_id')
            ->selectRaw('assigned_staff_id, max(assigned_at) as last_assigned_at')
            ->pluck('last_assigned_at', 'assigned_staff_id')
            ->map(fn (mixed $at): string => (string) $at)
            ->all();

        return $pool
            ->sortBy([
                fn (StaffUser $a, StaffUser $b): int => ($open[$a->id] ?? 0) <=> ($open[$b->id] ?? 0),
                fn (StaffUser $a, StaffUser $b): int => ($lastAssigned[$a->id] ?? '') <=> ($lastAssigned[$b->id] ?? ''),
                fn (StaffUser $a, StaffUser $b): int => $a->id <=> $b->id,
            ])
            ->first();
    }
}
