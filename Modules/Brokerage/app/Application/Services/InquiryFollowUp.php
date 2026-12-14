<?php

namespace Modules\Brokerage\Application\Services;

use App\Shared\Contracts\AnalyticsRecorder;
use App\Shared\Contracts\AuditRecorder;
use App\Shared\Contracts\NotificationDispatcher;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Modules\Brokerage\Domain\Exceptions\InquiryException;
use Modules\Brokerage\Infrastructure\Persistence\Models\BrokerageCommission;
use Modules\Brokerage\Infrastructure\Persistence\Models\BrokerageDeal;
use Modules\Brokerage\Infrastructure\Persistence\Models\BrokerageInquiry;
use Modules\Brokerage\Infrastructure\Persistence\Models\BrokerageInquiryActivity;
use Modules\Identity\Infrastructure\Persistence\Models\StaffUser;

/**
 * UC-39 / FR-ADM-03 follow-up: assignment, stage changes, notes, the deal and
 * its commission.
 *
 * Stages move strictly forward one step (new → contacted → viewing →
 * negotiation → deal); `closed_without_deal` is reachable from any open stage
 * with a reason. Both terminal stages are final, and `deal` is reached only by
 * recording the deal itself. Every transition locks the inquiry row, so two
 * concurrent or retried requests cannot both apply.
 *
 * Commission is entered manually and collected offline (BR-05); this service
 * never derives an amount from a percentage. Corrections, partial collection
 * and reversals are deliberately absent until a policy exists.
 */
final class InquiryFollowUp
{
    public function __construct(
        private AuditRecorder $audit,
        private AnalyticsRecorder $analytics,
        private NotificationDispatcher $notifications,
    ) {}

    /**
     * Assign (or reassign) an open inquiry. Repeating the same assignment is a
     * no-op and does not notify the assignee twice.
     */
    public function assign(StaffUser $actor, BrokerageInquiry $inquiry, StaffUser $assignee, ?string $note = null, ?CarbonImmutable $now = null): BrokerageInquiry
    {
        $now ??= CarbonImmutable::now();
        if ($assignee->status !== 'active' || ! $assignee->can('inquiries.view')) {
            throw InquiryException::assigneeIneligible();
        }

        /** @var array{inquiry: BrokerageInquiry, activity: BrokerageInquiryActivity|null} $result */
        $result = DB::transaction(function () use ($actor, $inquiry, $assignee, $note, $now): array {
            $locked = $this->lock($inquiry);
            if ($locked->isTerminal()) {
                throw InquiryException::inquiryClosed();
            }
            if ($locked->assigned_staff_id === $assignee->id) {
                return ['inquiry' => $locked, 'activity' => null];
            }

            $previous = $locked->assigned_staff_id;
            $locked->forceFill(['assigned_staff_id' => $assignee->id, 'assigned_at' => $now])->save();
            $activity = BrokerageInquiryActivity::record($locked, BrokerageInquiryActivity::TYPE_ASSIGNED,
                BrokerageInquiryActivity::ACTOR_STAFF, $actor->id, ['assigned_staff_id' => $assignee->id, 'note' => $note], $now);
            $this->audit->record('inquiry.assigned', $actor, 'brokerage_inquiry', $locked->id, [],
                ['assigned_staff_id' => $previous], ['assigned_staff_id' => $assignee->id]);

            return ['inquiry' => $locked, 'activity' => $activity];
        });

        if ($result['activity'] instanceof BrokerageInquiryActivity) {
            $this->notifications->toStaff($assignee->id, 'inquiry.assigned', [
                'inquiry_id' => $result['inquiry']->id,
                'listing_reference' => $result['inquiry']->listing_reference,
            ], 'inquiry.assigned:'.$result['activity']->id);
        }

        return $result['inquiry'];
    }

    /**
     * Advance one stage, or close without a deal (reason required).
     */
    public function changeStage(StaffUser $actor, BrokerageInquiry $inquiry, string $targetStage, ?string $note = null, ?string $reason = null, ?CarbonImmutable $now = null): BrokerageInquiry
    {
        $now ??= CarbonImmutable::now();

        return DB::transaction(function () use ($actor, $inquiry, $targetStage, $note, $reason, $now): BrokerageInquiry {
            $locked = $this->lock($inquiry);
            if ($locked->isTerminal()) {
                throw InquiryException::inquiryClosed();
            }
            if ($targetStage === BrokerageInquiry::STAGE_DEAL) {
                throw InquiryException::dealStageRequiresDeal();
            }

            $closing = $targetStage === BrokerageInquiry::STAGE_CLOSED_WITHOUT_DEAL;
            if (! $closing && $locked->nextStage() !== $targetStage) {
                throw InquiryException::invalidStageTransition($locked->stage, $targetStage);
            }
            if ($closing && ($reason === null || trim($reason) === '')) {
                throw InquiryException::invalidStageTransition($locked->stage, $targetStage);
            }

            $from = $locked->stage;
            $locked->forceFill([
                'stage' => $targetStage,
                'stage_changed_at' => $now,
            ] + ($closing ? ['closed_at' => $now, 'close_reason' => $reason, 'open_key' => null] : []))->save();

            BrokerageInquiryActivity::record($locked, BrokerageInquiryActivity::TYPE_STAGE_CHANGED,
                BrokerageInquiryActivity::ACTOR_STAFF, $actor->id,
                ['from_stage' => $from, 'to_stage' => $targetStage, 'note' => $closing ? $reason : $note], $now);
            $this->audit->record('inquiry.stage_changed', $actor, 'brokerage_inquiry', $locked->id,
                $closing ? ['reason' => $reason] : [], ['stage' => $from], ['stage' => $targetStage]);

            return $locked;
        });
    }

    /** An internal note on the timeline; never shown to the seeker. */
    public function addNote(StaffUser $actor, BrokerageInquiry $inquiry, string $note, ?CarbonImmutable $now = null): BrokerageInquiryActivity
    {
        return BrokerageInquiryActivity::record($inquiry, BrokerageInquiryActivity::TYPE_NOTE,
            BrokerageInquiryActivity::ACTOR_STAFF, $actor->id, ['note' => $note], $now);
    }

    /**
     * UC-39 step 4: record the deal from the negotiation stage, which also
     * moves the inquiry to its terminal `deal` stage. The terms version the
     * owner accepted for the listing is captured when known.
     *
     * @param  array{deal_value: string, currency: string, deal_date: string, note?: string|null}  $attributes
     */
    public function recordDeal(StaffUser $actor, BrokerageInquiry $inquiry, array $attributes, ?CarbonImmutable $now = null): BrokerageDeal
    {
        $now ??= CarbonImmutable::now();

        try {
            $deal = DB::transaction(function () use ($actor, $inquiry, $attributes, $now): BrokerageDeal {
                $locked = $this->lock($inquiry);
                if (BrokerageDeal::query()->where('inquiry_id', $locked->id)->exists()) {
                    throw InquiryException::dealAlreadyRecorded();
                }
                if ($locked->stage !== BrokerageInquiry::STAGE_NEGOTIATION) {
                    throw InquiryException::dealNotAllowedAtStage($locked->stage);
                }

                $terms = $this->acceptedTermsFor($locked->listing_id);
                $deal = new BrokerageDeal;
                $deal->forceFill([
                    'inquiry_id' => $locked->id,
                    'listing_id' => $locked->listing_id,
                    'responsible_staff_id' => $locked->assigned_staff_id ?? $actor->id,
                    'recorded_by' => $actor->id,
                    'deal_value' => $attributes['deal_value'],
                    'currency' => $attributes['currency'],
                    'deal_date' => $attributes['deal_date'],
                    'terms_version_id' => $terms['terms_version_id'],
                    'terms_version_number' => $terms['terms_version_number'],
                    'note' => $attributes['note'] ?? null,
                ]);
                $deal->save();

                $from = $locked->stage;
                $locked->forceFill([
                    'stage' => BrokerageInquiry::STAGE_DEAL,
                    'stage_changed_at' => $now,
                    'closed_at' => $now,
                    'open_key' => null,
                ])->save();
                BrokerageInquiryActivity::record($locked, BrokerageInquiryActivity::TYPE_DEAL_RECORDED,
                    BrokerageInquiryActivity::ACTOR_STAFF, $actor->id,
                    ['from_stage' => $from, 'to_stage' => BrokerageInquiry::STAGE_DEAL, 'note' => $attributes['note'] ?? null], $now);
                $this->audit->record('deal.recorded', $actor, 'brokerage_deal', $deal->id, [
                    'inquiry_id' => $locked->id,
                    'currency' => $deal->currency,
                    'terms_version_number' => $deal->terms_version_number,
                ], ['stage' => $from], ['stage' => BrokerageInquiry::STAGE_DEAL, 'deal_value' => $attributes['deal_value']]);

                return $deal;
            });
        } catch (UniqueConstraintViolationException) {
            throw InquiryException::dealAlreadyRecorded();
        }

        $this->analytics->record('deal.recorded', 'deal:'.$deal->id, ['currency' => $deal->currency], $deal->id, $now);

        return $deal->refresh();
    }

    /**
     * UC-39 step 5: the commission amount is entered manually and starts due.
     */
    public function recordCommission(StaffUser $actor, BrokerageInquiry $inquiry, string $amount, string $currency, ?CarbonImmutable $now = null): BrokerageCommission
    {
        $now ??= CarbonImmutable::now();

        try {
            $commission = DB::transaction(function () use ($actor, $inquiry, $amount, $currency, $now): BrokerageCommission {
                $locked = $this->lock($inquiry);
                $deal = BrokerageDeal::query()->where('inquiry_id', $locked->id)->lockForUpdate()->first();
                if (! $deal instanceof BrokerageDeal) {
                    throw InquiryException::commissionRequiresDeal();
                }
                if (BrokerageCommission::query()->where('deal_id', $deal->id)->exists()) {
                    throw InquiryException::commissionAlreadyRecorded();
                }

                $commission = new BrokerageCommission;
                $commission->forceFill([
                    'deal_id' => $deal->id,
                    'inquiry_id' => $locked->id,
                    'responsible_staff_id' => $deal->responsible_staff_id,
                    'amount' => $amount,
                    'currency' => $currency,
                    'status' => BrokerageCommission::STATUS_DUE,
                    'recorded_by' => $actor->id,
                    'recorded_at' => $now,
                ]);
                $commission->save();

                BrokerageInquiryActivity::record($locked, BrokerageInquiryActivity::TYPE_COMMISSION_RECORDED,
                    BrokerageInquiryActivity::ACTOR_STAFF, $actor->id, [], $now);
                $this->audit->record('commission.recorded', $actor, 'brokerage_commission', $commission->id,
                    ['deal_id' => $deal->id, 'inquiry_id' => $locked->id], [],
                    ['status' => BrokerageCommission::STATUS_DUE, 'amount' => $amount, 'currency' => $currency]);

                return $commission;
            });
        } catch (UniqueConstraintViolationException) {
            throw InquiryException::commissionAlreadyRecorded();
        }

        return $commission->refresh();
    }

    /**
     * UC-39 step 6: mark the commission collected offline. A repeated call is
     * rejected and leaves the first collection untouched.
     */
    public function collectCommission(StaffUser $actor, BrokerageInquiry $inquiry, string $collectedOn, string $methodNote, ?CarbonImmutable $now = null): BrokerageCommission
    {
        $now ??= CarbonImmutable::now();

        $commission = DB::transaction(function () use ($actor, $inquiry, $collectedOn, $methodNote, $now): BrokerageCommission {
            $locked = $this->lock($inquiry);
            $commission = BrokerageCommission::query()->where('inquiry_id', $locked->id)->lockForUpdate()->first();
            if (! $commission instanceof BrokerageCommission) {
                throw InquiryException::commissionNotRecorded();
            }
            if ($commission->isCollected()) {
                throw InquiryException::commissionAlreadyCollected();
            }

            $commission->forceFill([
                'status' => BrokerageCommission::STATUS_COLLECTED,
                'collected_at' => $collectedOn,
                'collected_by' => $actor->id,
                'collection_method_note' => $methodNote,
                'collection_recorded_at' => $now,
            ])->save();

            BrokerageInquiryActivity::record($locked, BrokerageInquiryActivity::TYPE_COMMISSION_COLLECTED,
                BrokerageInquiryActivity::ACTOR_STAFF, $actor->id, ['note' => $methodNote], $now);
            $this->audit->record('commission.collected', $actor, 'brokerage_commission', $commission->id,
                ['inquiry_id' => $locked->id, 'collected_at' => $collectedOn],
                ['status' => BrokerageCommission::STATUS_DUE], ['status' => BrokerageCommission::STATUS_COLLECTED]);

            return $commission;
        });

        $this->analytics->record('commission.collected', 'commission:'.$commission->id, ['currency' => $commission->currency], $commission->id, $now);

        return $commission->refresh();
    }

    private function lock(BrokerageInquiry $inquiry): BrokerageInquiry
    {
        return BrokerageInquiry::query()->whereKey($inquiry->getKey())->lockForUpdate()->firstOrFail();
    }

    /**
     * The terms version the owner accepted for the listing: the consent on the
     * approved revision, otherwise on the latest revision carrying one. Null
     * when no consent was captured (for example, a listing that predates it).
     *
     * @return array{terms_version_id: string|null, terms_version_number: int|null}
     */
    private function acceptedTermsFor(string $listingId): array
    {
        $approvedRevisionId = DB::table('listings')->where('id', $listingId)->value('approved_revision_id');

        $consents = DB::table('listing_revisions')
            ->join('brokerage_consents', 'brokerage_consents.id', '=', 'listing_revisions.brokerage_consent_id')
            ->where('listing_revisions.listing_id', $listingId)
            ->select(['brokerage_consents.terms_version_id', 'brokerage_consents.version_number']);

        $row = null;
        if (is_string($approvedRevisionId)) {
            $row = (clone $consents)->where('listing_revisions.id', $approvedRevisionId)->first();
        }
        $row ??= $consents->orderByDesc('listing_revisions.revision_number')->first();

        if ($row === null) {
            return ['terms_version_id' => null, 'terms_version_number' => null];
        }

        return [
            'terms_version_id' => (string) $row->terms_version_id,
            'terms_version_number' => (int) $row->version_number,
        ];
    }
}
