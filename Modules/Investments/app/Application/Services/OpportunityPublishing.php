<?php

namespace Modules\Investments\Application\Services;

use App\Shared\Contracts\AuditRecorder;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Modules\Identity\Infrastructure\Persistence\Models\StaffUser;
use Modules\Investments\Domain\Exceptions\InvestmentException;
use Modules\Investments\Infrastructure\Persistence\Models\Opportunity;
use Modules\Investments\Infrastructure\Persistence\Models\OpportunityFile;
use Modules\Investments\Infrastructure\Persistence\Models\ReviewTask;
use Throwable;

/**
 * FR-INV-04 / UC-33: an investment company (or INSIDE) writes a deal or
 * collective fund with its figures, dates and documents. A company's
 * opportunity is published only after review (AC-1) and always carries the
 * disclaimer in force (AC-2). It is for registering interest only: there is
 * no payment, wallet or collection path (BR-26).
 */
final class OpportunityPublishing
{
    public const MAX_FILES = 30;

    private const CONTENT_FIELDS = [
        'kind', 'sector', 'title', 'underlying_description', 'region_id', 'currency', 'total_cost_amount',
        'minimum_participation_amount', 'collection_closes_on', 'investment_starts_on', 'investment_starts_precision',
        'expected_return_percentage', 'expected_return_max_percentage', 'expected_return_note', 'return_period',
        'return_is_estimated', 'funds_return_on', 'completion_percentage',
    ];

    public function __construct(
        private AuditRecorder $audit,
        private InvestmentMediaStore $media,
        private InvestmentDisclaimer $disclaimer,
        private InvestmentReviewQueue $reviews,
        private InvestmentReviewOutcomes $outcomes,
    ) {}

    /** @param array<string, mixed> $data */
    public function createDraft(array $data, string $publisherType, ?string $organizationId, Authenticatable $actor): Opportunity
    {
        return DB::transaction(function () use ($data, $publisherType, $organizationId, $actor): Opportunity {
            $opportunity = new Opportunity;
            $opportunity->forceFill($this->content($data) + Opportunity::nextReference() + [
                'publisher_type' => $publisherType,
                'company_organization_id' => $organizationId,
                'created_by_user_id' => $actor instanceof StaffUser ? null : $actor->getAuthIdentifier(),
                'created_by_staff_id' => $actor instanceof StaffUser ? $actor->id : null,
                'status' => Opportunity::STATUS_DRAFT,
            ]);
            $this->assertConsistent($opportunity);
            $opportunity->save();
            $this->audit->record('investment.opportunity_draft_created', $actor, 'investment_opportunity', $opportunity->id, ['publisher_type' => $publisherType, 'kind' => $opportunity->kind]);

            return $opportunity;
        });
    }

    /** @param array<string, mixed> $data */
    public function updateDraft(Opportunity $opportunity, array $data, Authenticatable $actor): Opportunity
    {
        return DB::transaction(function () use ($opportunity, $data, $actor): Opportunity {
            $locked = $this->lockEditable($opportunity);
            $locked->forceFill($this->content($data));
            $this->assertConsistent($locked);
            $locked->save();
            $this->audit->record('investment.opportunity_draft_updated', $actor, 'investment_opportunity', $locked->id, ['fields' => array_keys($data)]);

            return $locked;
        });
    }

    public function addFile(Opportunity $opportunity, string $kind, bool $isPublic, UploadedFile $file, Authenticatable $actor): OpportunityFile
    {
        $stored = $this->media->store($file, 'investments/opportunities/'.$opportunity->id);

        try {
            return DB::transaction(function () use ($opportunity, $kind, $isPublic, $stored, $actor): OpportunityFile {
                $locked = $this->lockEditable($opportunity);
                $count = OpportunityFile::query()->where('opportunity_id', $locked->id)->count();
                if ($count >= self::MAX_FILES) {
                    throw InvestmentException::mediaLimitReached(self::MAX_FILES);
                }
                $record = new OpportunityFile;
                $record->forceFill($stored + ['opportunity_id' => $locked->id, 'kind' => $kind, 'is_public' => $isPublic, 'display_order' => $count + 1])->save();
                $this->audit->record('investment.opportunity_file_added', $actor, 'investment_opportunity', $locked->id, ['file_id' => $record->id, 'kind' => $kind, 'is_public' => $isPublic]);

                return $record;
            });
        } catch (Throwable $exception) {
            $this->media->delete($stored['disk'], $stored['path']);
            throw $exception;
        }
    }

    public function removeFile(Opportunity $opportunity, string $fileId, Authenticatable $actor): void
    {
        $removed = DB::transaction(function () use ($opportunity, $fileId, $actor): OpportunityFile {
            $locked = $this->lockEditable($opportunity);
            $file = OpportunityFile::query()->where('opportunity_id', $locked->id)->whereKey($fileId)->firstOrFail();
            $file->delete();
            $this->audit->record('investment.opportunity_file_removed', $actor, 'investment_opportunity', $locked->id, ['file_id' => $file->id]);

            return $file;
        });

        $this->media->delete($removed->disk, $removed->path);
    }

    /** UC-33 step 5: saved "pending review" together with the disclaimer. */
    public function submit(Opportunity $opportunity, Authenticatable $actor): Opportunity
    {
        $this->disclaimer->requireCurrent();

        return DB::transaction(function () use ($opportunity, $actor): Opportunity {
            $locked = $this->lockEditable($opportunity);
            $this->assertConsistent($locked);
            $now = CarbonImmutable::now();
            $previous = $locked->status;
            $locked->forceFill([
                'status' => Opportunity::STATUS_PENDING_REVIEW,
                'submission_version' => $locked->submission_version + 1,
                'submitted_at' => $now,
            ])->save();
            $this->reviews->open(ReviewTask::SUBJECT_OPPORTUNITY, $locked->id, $locked->submission_version, null, $locked->id, $now);
            $this->audit->record('investment.opportunity_submitted', $actor, 'investment_opportunity', $locked->id,
                ['submission_version' => $locked->submission_version], ['status' => $previous], ['status' => Opportunity::STATUS_PENDING_REVIEW]);

            return $locked;
        });
    }

    /** UC-33 a1: the administrator publishes as INSIDE; recorded as an authorized staff action. */
    public function publishAsInside(Opportunity $opportunity, StaffUser $staff): Opportunity
    {
        $this->disclaimer->requireCurrent();

        $published = DB::transaction(function () use ($opportunity, $staff): Opportunity {
            $locked = $this->lockEditable($opportunity);
            if ($locked->publisher_type !== Opportunity::PUBLISHER_INSIDE) {
                throw InvestmentException::notPublishableAsInside();
            }
            $this->assertConsistent($locked);
            $previous = $locked->status;
            $locked->forceFill(['status' => Opportunity::STATUS_PUBLISHED, 'published_at' => CarbonImmutable::now(), 'last_decision_reason' => null])->save();
            $this->audit->record('investment.opportunity_published_as_inside', $staff, 'investment_opportunity', $locked->id,
                [], ['status' => $previous], ['status' => Opportunity::STATUS_PUBLISHED]);

            return $locked;
        });
        $this->outcomes->recordOpportunityPublished($published);

        return $published;
    }

    /**
     * Screen «إغلاق الفرصة»: the company stops new registrations of a
     * published, still open opportunity before its closing date. It stays
     * public and reads as closed; existing registrations stay with INSIDE.
     */
    public function close(Opportunity $opportunity, ?string $reason, Authenticatable $actor): Opportunity
    {
        return DB::transaction(function () use ($opportunity, $reason, $actor): Opportunity {
            $locked = Opportunity::query()->whereKey($opportunity->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== Opportunity::STATUS_PUBLISHED) {
                throw InvestmentException::opportunityNotPublished();
            }
            if (! $locked->isOpen()) {
                throw InvestmentException::opportunityClosed();
            }
            $locked->forceFill(['closed_at' => CarbonImmutable::now(), 'close_reason' => $reason])->save();
            $this->audit->record('investment.opportunity_closed', $actor, 'investment_opportunity', $locked->id,
                ['reason' => $reason], ['closed_at' => null], ['closed_at' => $locked->closed_at?->toISOString()]);

            return $locked;
        });
    }

    /**
     * Screen «فرصة مرفوضة»: the company deletes an opportunity that is not
     * public (draft, rejected or changes requested). The row is soft-deleted,
     * so its reference and review history stay; it leaves every list.
     */
    public function delete(Opportunity $opportunity, Authenticatable $actor): void
    {
        DB::transaction(function () use ($opportunity, $actor): void {
            $locked = $this->lockEditable($opportunity);
            $locked->delete();
            $this->audit->record('investment.opportunity_deleted', $actor, 'investment_opportunity', $locked->id,
                ['reference' => $locked->reference], ['status' => $locked->status], ['deleted' => true]);
        });
    }

    /** UC-33 ر1, the ordering of the money figures and of the return range. */
    private function assertConsistent(Opportunity $opportunity): void
    {
        $maximum = $opportunity->expected_return_max_percentage;
        if ($maximum !== null && bccomp((string) $maximum, (string) $opportunity->expected_return_percentage, 2) < 0) {
            throw InvestmentException::expectedReturnRangeInvalid();
        }
        if (! $opportunity->funds_return_on->greaterThan($opportunity->investment_starts_on)) {
            throw InvestmentException::fundsReturnBeforeStart();
        }
        if ($opportunity->collection_closes_on->greaterThan($opportunity->investment_starts_on)) {
            throw InvestmentException::collectionClosesAfterStart();
        }
        if (bccomp((string) $opportunity->minimum_participation_amount, (string) $opportunity->total_cost_amount, 4) > 0) {
            throw InvestmentException::minimumExceedsCost();
        }
    }

    private function lockEditable(Opportunity $opportunity): Opportunity
    {
        $locked = Opportunity::query()->whereKey($opportunity->id)->lockForUpdate()->firstOrFail();
        if (! $locked->isEditable()) {
            throw InvestmentException::opportunityNotEditable();
        }

        return $locked;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function content(array $data): array
    {
        $content = array_intersect_key($data, array_flip(self::CONTENT_FIELDS));
        if (isset($content['currency']) && is_string($content['currency'])) {
            $content['currency'] = strtoupper($content['currency']);
        }
        if (array_key_exists('return_is_estimated', $content)) {
            $content['return_is_estimated'] = (bool) $content['return_is_estimated'];
        }

        return $content;
    }
}
