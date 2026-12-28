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
use Modules\Brokerage\Infrastructure\Persistence\Models\BrokerageCommissionAdjustment;
use Modules\Brokerage\Infrastructure\Persistence\Models\BrokerageCommissionCollection;
use Modules\Brokerage\Infrastructure\Persistence\Models\BrokerageDeal;
use Modules\Brokerage\Infrastructure\Persistence\Models\BrokerageInquiry;
use Modules\Brokerage\Infrastructure\Persistence\Models\BrokerageInquiryActivity;
use Modules\Identity\Infrastructure\Persistence\Models\StaffUser;
use Modules\Listings\Application\Services\ListingPublishing;
use Modules\Listings\Domain\Exceptions\ListingException;
use Modules\Listings\Infrastructure\Persistence\Models\Listing;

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
 * never derives an amount from a percentage. Collections form a ledger of
 * instalments that can be reversed, and the amount can be corrected, each with
 * a reason (business decision 2026-12-22).
 */
final class InquiryFollowUp
{
    public function __construct(
        private AuditRecorder $audit,
        private AnalyticsRecorder $analytics,
        private NotificationDispatcher $notifications,
        private ListingPublishing $listings,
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
        $this->archiveDealtListing($actor, $deal);

        return $deal->refresh();
    }

    /**
     * UC-39 step 7: the listing of a recorded deal leaves the market, archived
     * as rented when it was offered for rent and as sold otherwise. A listing
     * its owner already archived, or one no longer published, stays as it is.
     */
    private function archiveDealtListing(StaffUser $actor, BrokerageDeal $deal): void
    {
        $listing = Listing::query()->with('purpose')->find($deal->listing_id);
        if ($listing === null || $listing->archived_at !== null || $listing->status !== Listing::STATUS_PUBLISHED) {
            return;
        }

        try {
            $this->listings->archive($listing, $actor, $listing->purpose?->code === 'rent' ? Listing::ARCHIVE_RENTED : Listing::ARCHIVE_SOLD);
        } catch (ListingException) {
            // The owner archived it in the same moment; the deal stands either way.
        }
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
     * UC-39 step 6: record an offline collection against the commission.
     *
     * Without an amount the whole remaining balance is collected, which keeps
     * the original one-step behaviour. With an amount it is one instalment
     * (business decision 2026-12-22). A fully collected commission refuses
     * further collections, and an identical instalment repeated by the same
     * employee within a minute is treated as a retry, not a second payment.
     */
    public function collectCommission(StaffUser $actor, BrokerageInquiry $inquiry, string $collectedOn, string $methodNote, ?CarbonImmutable $now = null, ?string $amount = null): BrokerageCommission
    {
        $now ??= CarbonImmutable::now();

        $commission = DB::transaction(function () use ($actor, $inquiry, $collectedOn, $methodNote, $now, $amount): BrokerageCommission {
            $locked = $this->lock($inquiry);
            $commission = $this->lockCommission($locked);
            if ($commission->isCollected()) {
                throw InquiryException::commissionAlreadyCollected();
            }

            $remaining = $commission->remainingAmount();
            $instalment = $amount === null ? $remaining : bcadd($amount, '0', 4);
            if (bccomp($instalment, '0', 4) <= 0 || bccomp($instalment, $remaining, 4) > 0) {
                throw InquiryException::collectionExceedsBalance($remaining);
            }

            $retry = BrokerageCommissionCollection::query()->where('commission_id', $commission->id)
                ->whereNull('reversed_at')->where('recorded_by', $actor->id)->where('method_note', $methodNote)
                ->where('recorded_at', '>=', $now->subMinute())->get()
                ->contains(fn (BrokerageCommissionCollection $previous): bool => bccomp((string) $previous->amount, $instalment, 4) === 0
                    && $previous->collected_on->toDateString() === $collectedOn);
            if ($retry) {
                return $commission;
            }

            $collection = BrokerageCommissionCollection::query()->create([
                'commission_id' => $commission->id,
                'amount' => $instalment,
                'collected_on' => $collectedOn,
                'method_note' => $methodNote,
                'recorded_by' => $actor->id,
                'recorded_at' => $now,
            ]);

            $before = $commission->status;
            $this->applyCollected($commission, bcadd((string) $commission->collected_amount, $instalment, 4), $actor, $collectedOn, $methodNote, $now);

            BrokerageInquiryActivity::record($locked, BrokerageInquiryActivity::TYPE_COMMISSION_COLLECTED,
                BrokerageInquiryActivity::ACTOR_STAFF, $actor->id,
                ['note' => $instalment.' '.$commission->currency.' — '.$methodNote], $now);
            $this->audit->record('commission.collected', $actor, 'brokerage_commission', $commission->id,
                ['inquiry_id' => $locked->id, 'collected_at' => $collectedOn, 'amount' => $instalment, 'collection_id' => $collection->id],
                ['status' => $before], ['status' => $commission->status, 'collected_amount' => $commission->collected_amount]);

            return $commission;
        });

        if ($commission->isCollected()) {
            $this->analytics->record('commission.collected', 'commission:'.$commission->id, ['currency' => $commission->currency], $commission->id, $now);
        }

        return $commission->refresh();
    }

    /**
     * Correct the commission amount with a reason. The new amount cannot fall
     * below what has already been collected; the status follows the new
     * balance, and the previous amount is kept in the adjustment history.
     */
    public function adjustCommission(StaffUser $actor, BrokerageInquiry $inquiry, string $newAmount, string $reason, ?CarbonImmutable $now = null): BrokerageCommission
    {
        $now ??= CarbonImmutable::now();

        $commission = DB::transaction(function () use ($actor, $inquiry, $newAmount, $reason, $now): BrokerageCommission {
            $locked = $this->lock($inquiry);
            $commission = $this->lockCommission($locked);
            $newAmount = bcadd($newAmount, '0', 4);
            $oldAmount = (string) $commission->amount;
            if (bccomp($newAmount, '0', 4) <= 0 || bccomp($newAmount, (string) $commission->collected_amount, 4) < 0) {
                throw InquiryException::adjustmentBelowCollected((string) $commission->collected_amount);
            }
            if (bccomp($newAmount, $oldAmount, 4) === 0) {
                return $commission;
            }

            BrokerageCommissionAdjustment::query()->create([
                'commission_id' => $commission->id,
                'old_amount' => $oldAmount,
                'new_amount' => $newAmount,
                'reason' => $reason,
                'adjusted_by' => $actor->id,
                'adjusted_at' => $now,
            ]);
            $before = $commission->status;
            $commission->forceFill(['amount' => $newAmount])->save();
            $this->applyCollected($commission, (string) $commission->collected_amount, $actor, null, null, $now);

            BrokerageInquiryActivity::record($locked, BrokerageInquiryActivity::TYPE_COMMISSION_ADJUSTED,
                BrokerageInquiryActivity::ACTOR_STAFF, $actor->id,
                ['note' => $oldAmount.' → '.$newAmount.' '.$commission->currency.' — '.$reason], $now);
            $this->audit->record('commission.adjusted', $actor, 'brokerage_commission', $commission->id,
                ['inquiry_id' => $locked->id, 'reason' => $reason],
                ['amount' => $oldAmount, 'status' => $before], ['amount' => $newAmount, 'status' => $commission->status]);

            return $commission;
        });

        return $commission->refresh();
    }

    /**
     * Reverse one collection with a reason, for example a payment recorded in
     * error. The row stays in the ledger marked reversed; reversing it twice is
     * refused.
     */
    public function reverseCollection(StaffUser $actor, BrokerageInquiry $inquiry, string $collectionId, string $reason, ?CarbonImmutable $now = null): BrokerageCommission
    {
        $now ??= CarbonImmutable::now();

        $commission = DB::transaction(function () use ($actor, $inquiry, $collectionId, $reason, $now): BrokerageCommission {
            $locked = $this->lock($inquiry);
            $commission = $this->lockCommission($locked);
            $collection = BrokerageCommissionCollection::query()->where('commission_id', $commission->id)
                ->whereKey($collectionId)->lockForUpdate()->firstOrFail();
            if ($collection->isReversed()) {
                throw InquiryException::collectionAlreadyReversed();
            }

            $collection->forceFill(['reversed_at' => $now, 'reversed_by' => $actor->id, 'reversal_reason' => $reason])->save();
            $before = $commission->status;
            $this->applyCollected($commission, bcsub((string) $commission->collected_amount, (string) $collection->amount, 4), $actor, null, null, $now);

            BrokerageInquiryActivity::record($locked, BrokerageInquiryActivity::TYPE_COLLECTION_REVERSED,
                BrokerageInquiryActivity::ACTOR_STAFF, $actor->id,
                ['note' => $collection->amount.' '.$commission->currency.' — '.$reason], $now);
            $this->audit->record('commission.collection_reversed', $actor, 'brokerage_commission', $commission->id,
                ['inquiry_id' => $locked->id, 'collection_id' => $collection->id, 'reason' => $reason],
                ['status' => $before], ['status' => $commission->status, 'collected_amount' => $commission->collected_amount]);

            return $commission;
        });

        return $commission->refresh();
    }

    private function lockCommission(BrokerageInquiry $locked): BrokerageCommission
    {
        $commission = BrokerageCommission::query()->where('inquiry_id', $locked->id)->lockForUpdate()->first();
        if (! $commission instanceof BrokerageCommission) {
            throw InquiryException::commissionNotRecorded();
        }

        return $commission;
    }

    /**
     * Store the collected total and the status it implies. The legacy
     * `collected_*` fields describe the moment the commission became fully
     * collected and are cleared when it no longer is.
     */
    private function applyCollected(BrokerageCommission $commission, string $collected, StaffUser $actor, ?string $collectedOn, ?string $methodNote, CarbonImmutable $now): void
    {
        $status = BrokerageCommission::statusFor((string) $commission->amount, $collected);
        $fields = ['collected_amount' => $collected, 'status' => $status];

        if ($status === BrokerageCommission::STATUS_COLLECTED && ! $commission->isCollected()) {
            $last = BrokerageCommissionCollection::query()->where('commission_id', $commission->id)->whereNull('reversed_at')
                ->orderByDesc('collected_on')->orderByDesc('recorded_at')->first();
            $fields += [
                'collected_at' => $collectedOn ?? $last?->collected_on->toDateString(),
                'collected_by' => $actor->id,
                'collection_method_note' => $methodNote ?? $last?->method_note,
                'collection_recorded_at' => $now,
            ];
        } elseif ($status !== BrokerageCommission::STATUS_COLLECTED) {
            $fields += ['collected_at' => null, 'collected_by' => null, 'collection_method_note' => null, 'collection_recorded_at' => null];
        }

        $commission->forceFill($fields)->save();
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
