<?php

namespace Modules\Investments\Application\Services;

use App\Shared\Contracts\AuditRecorder;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Modules\Identity\Infrastructure\Persistence\Models\StaffUser;
use Modules\Investments\Domain\Exceptions\InvestmentException;
use Modules\Investments\Infrastructure\Persistence\Models\Project;
use Modules\Investments\Infrastructure\Persistence\Models\ProjectMedia;
use Modules\Investments\Infrastructure\Persistence\Models\ProjectPriceRange;
use Modules\Investments\Infrastructure\Persistence\Models\ProjectUnit;
use Modules\Investments\Infrastructure\Persistence\Models\ReviewTask;
use Throwable;

/**
 * FR-INV-02 / UC-31: a developer (or INSIDE) writes a project with its units,
 * images and plans; the system derives the price range per currency from the
 * units (AC-2) and a developer's project goes public only after review (AC-4).
 * INSIDE drafts are published directly by staff holding
 * investments.publish_inside (UC-33 a1), which is itself an audited action.
 */
final class ProjectPublishing
{
    public const MAX_MEDIA = 40;

    public const MAX_UNITS = 200;

    /** Draft fields a publisher may write. */
    private const CONTENT_FIELDS = [
        'name', 'description', 'region_id', 'neighborhood_id', 'address_line', 'current_status_note', 'construction_status',
        'completion_percentage', 'delivery_date', 'delivery_precision', 'payment_method',
    ];

    public function __construct(
        private AuditRecorder $audit,
        private InvestmentMediaStore $media,
        private InvestmentDisclaimer $disclaimer,
        private InvestmentReviewQueue $reviews,
        private InvestmentReviewOutcomes $outcomes,
    ) {}

    /**
     * @param  array<string, mixed>  $data  Validated content, optionally with `units`.
     */
    public function createDraft(array $data, string $publisherType, ?string $organizationId, Authenticatable $actor): Project
    {
        return DB::transaction(function () use ($data, $publisherType, $organizationId, $actor): Project {
            $project = new Project;
            $project->forceFill($this->content($data) + Project::nextReference() + [
                'publisher_type' => $publisherType,
                'developer_organization_id' => $organizationId,
                'created_by_user_id' => $actor instanceof StaffUser ? null : $actor->getAuthIdentifier(),
                'created_by_staff_id' => $actor instanceof StaffUser ? $actor->id : null,
                'status' => Project::STATUS_DRAFT,
            ])->save();
            if (array_key_exists('units', $data)) {
                $this->replaceUnits($project, $data['units']);
            }
            $this->audit->record('investment.project_draft_created', $actor, 'investment_project', $project->id, ['publisher_type' => $publisherType]);

            return $project;
        });
    }

    /** @param array<string, mixed> $data */
    public function updateDraft(Project $project, array $data, Authenticatable $actor): Project
    {
        return DB::transaction(function () use ($project, $data, $actor): Project {
            $locked = $this->lockEditable($project);
            $content = $this->content($data);
            if (isset($content['region_id']) && $content['region_id'] !== $locked->region_id && ! array_key_exists('neighborhood_id', $content)) {
                $content['neighborhood_id'] = null;
            }
            $locked->forceFill($content)->save();
            if (array_key_exists('units', $data)) {
                $this->replaceUnits($locked, $data['units']);
            }
            $this->audit->record('investment.project_draft_updated', $actor, 'investment_project', $locked->id, ['fields' => array_keys($data)]);

            return $locked;
        });
    }

    /**
     * Unit availability (available / reserved / sold) is operational data, not
     * reviewed content: the publisher keeps it current at any stage, including
     * after publication, without sending the project back to review.
     */
    public function setUnitAvailability(Project $project, string $unitId, string $availability, Authenticatable $actor): ProjectUnit
    {
        return DB::transaction(function () use ($project, $unitId, $availability, $actor): ProjectUnit {
            $unit = ProjectUnit::query()->where('project_id', $project->id)->lockForUpdate()->find($unitId)
                ?? throw InvestmentException::unitNotFound();
            $previous = $unit->availability;
            if ($previous !== $availability) {
                $unit->forceFill(['availability' => $availability])->save();
                $this->audit->record('investment.project_unit_availability_changed', $actor, 'investment_project', $project->id, [
                    'unit_id' => $unit->id, 'from' => $previous, 'to' => $availability,
                ]);
            }

            return $unit;
        });
    }

    public function addMedia(Project $project, string $kind, UploadedFile $file, Authenticatable $actor): ProjectMedia
    {
        $stored = $this->media->store($file, 'investments/projects/'.$project->id);

        try {
            return DB::transaction(function () use ($project, $kind, $stored, $actor): ProjectMedia {
                $locked = $this->lockEditable($project);
                $count = ProjectMedia::query()->where('project_id', $locked->id)->whereNull('progress_update_id')->count();
                if ($count >= self::MAX_MEDIA) {
                    throw InvestmentException::mediaLimitReached(self::MAX_MEDIA);
                }
                $media = new ProjectMedia;
                $media->forceFill($stored + ['project_id' => $locked->id, 'kind' => $kind, 'display_order' => $count + 1])->save();
                $this->audit->record('investment.project_media_added', $actor, 'investment_project', $locked->id, ['media_id' => $media->id, 'kind' => $kind]);

                return $media;
            });
        } catch (Throwable $exception) {
            $this->media->delete($stored['disk'], $stored['path']);
            throw $exception;
        }
    }

    public function removeMedia(Project $project, string $mediaId, Authenticatable $actor): void
    {
        $removed = DB::transaction(function () use ($project, $mediaId, $actor): ProjectMedia {
            $locked = $this->lockEditable($project);
            $media = ProjectMedia::query()->where('project_id', $locked->id)->whereNull('progress_update_id')->whereKey($mediaId)->firstOrFail();
            $media->delete();
            $this->audit->record('investment.project_media_removed', $actor, 'investment_project', $locked->id, ['media_id' => $media->id, 'kind' => $media->kind]);

            return $media;
        });

        $this->media->delete($removed->disk, $removed->path);
    }

    /** UC-31 steps 6-7: submit for review with the disclaimer in force. */
    public function submit(Project $project, Authenticatable $actor): Project
    {
        $this->disclaimer->requireCurrent();

        return DB::transaction(function () use ($project, $actor): Project {
            $locked = $this->lockEditable($project);
            $this->assertComplete($locked);
            $now = CarbonImmutable::now();
            $previous = $locked->status;
            $locked->forceFill([
                'status' => Project::STATUS_PENDING_REVIEW,
                'submission_version' => $locked->submission_version + 1,
                'submitted_at' => $now,
            ])->save();
            $this->reviews->open(ReviewTask::SUBJECT_PROJECT, $locked->id, $locked->submission_version, $locked->id, null, $now);
            $this->audit->record('investment.project_submitted', $actor, 'investment_project', $locked->id,
                ['submission_version' => $locked->submission_version], ['status' => $previous], ['status' => Project::STATUS_PENDING_REVIEW]);

            return $locked;
        });
    }

    /** UC-33 a1 applied to projects: an authorized INSIDE publication. */
    public function publishAsInside(Project $project, StaffUser $staff): Project
    {
        $this->disclaimer->requireCurrent();

        $published = DB::transaction(function () use ($project, $staff): Project {
            $locked = $this->lockEditable($project);
            if ($locked->publisher_type !== Project::PUBLISHER_INSIDE) {
                throw InvestmentException::notPublishableAsInside();
            }
            $this->assertComplete($locked);
            $previous = $locked->status;
            $locked->forceFill(['status' => Project::STATUS_PUBLISHED, 'published_at' => CarbonImmutable::now(), 'last_decision_reason' => null])->save();
            $this->audit->record('investment.project_published_as_inside', $staff, 'investment_project', $locked->id,
                [], ['status' => $previous], ['status' => Project::STATUS_PUBLISHED]);

            return $locked;
        });
        $this->outcomes->recordProjectPublished($published);

        return $published;
    }

    /**
     * Screen «مشروع مرفوض»: the developer deletes a project that is not
     * public (draft, rejected or changes requested). The row is soft-deleted,
     * so its reference and review history stay; it leaves every list.
     */
    public function delete(Project $project, Authenticatable $actor): void
    {
        DB::transaction(function () use ($project, $actor): void {
            $locked = $this->lockEditable($project);
            $locked->delete();
            $this->audit->record('investment.project_deleted', $actor, 'investment_project', $locked->id,
                ['reference' => $locked->reference], ['status' => $locked->status], ['deleted' => true]);
        });
    }

    /**
     * Re-derives min and max unit price per currency (FR-INV-02 AC-2). Prices
     * are compared as exact decimals, never as floats.
     */
    public function recomputePriceRanges(Project $project): void
    {
        ProjectPriceRange::query()->where('project_id', $project->id)->delete();

        /** @var array<string, array{min: string, max: string, count: int}> $ranges */
        $ranges = [];
        foreach (ProjectUnit::query()->where('project_id', $project->id)->get() as $unit) {
            $currency = $unit->price_currency;
            $price = (string) $unit->price_amount;
            if (! isset($ranges[$currency])) {
                $ranges[$currency] = ['min' => $price, 'max' => $price, 'count' => 0];
            }
            if (bccomp($price, $ranges[$currency]['min'], 4) < 0) {
                $ranges[$currency]['min'] = $price;
            }
            if (bccomp($price, $ranges[$currency]['max'], 4) > 0) {
                $ranges[$currency]['max'] = $price;
            }
            $ranges[$currency]['count']++;
        }

        foreach ($ranges as $currency => $range) {
            ProjectPriceRange::query()->create([
                'project_id' => $project->id,
                'currency' => $currency,
                'min_price' => $range['min'],
                'max_price' => $range['max'],
                'unit_count' => $range['count'],
            ]);
        }
    }

    /**
     * A unit sent without an availability keeps the one its unit code had
     * before the edit, so re-saving a draft never turns a sold unit back into
     * an available one; a new unit is available.
     *
     * @param  list<array{unit_code?: string|null, property_type_id?: string|null, details: string, rooms?: int|string|null, area_sqm: string|int|float, price_amount: string|int|float, price_currency: string, availability?: string}>  $units
     */
    private function replaceUnits(Project $project, array $units): void
    {
        /** @var array<string, string> $previous */
        $previous = ProjectUnit::query()->where('project_id', $project->id)->whereNotNull('unit_code')
            ->pluck('availability', 'unit_code')->filter()->all();
        ProjectUnit::query()->where('project_id', $project->id)->delete();
        foreach ($units as $index => $unit) {
            $code = isset($unit['unit_code']) ? (string) $unit['unit_code'] : null;
            ProjectUnit::query()->create([
                'project_id' => $project->id,
                'unit_code' => $code,
                'property_type_id' => isset($unit['property_type_id']) ? (string) $unit['property_type_id'] : null,
                'details' => $unit['details'],
                'rooms' => isset($unit['rooms']) ? (int) $unit['rooms'] : null,
                'area_sqm' => (string) $unit['area_sqm'],
                'price_amount' => (string) $unit['price_amount'],
                'price_currency' => strtoupper($unit['price_currency']),
                'availability' => $unit['availability'] ?? ($code !== null ? ($previous[$code] ?? null) : null) ?? ProjectUnit::AVAILABILITY_AVAILABLE,
                'display_order' => $index + 1,
            ]);
        }
        $this->recomputePriceRanges($project);
    }

    private function assertComplete(Project $project): void
    {
        if (! ProjectUnit::query()->where('project_id', $project->id)->exists()) {
            throw InvestmentException::unitsRequired();
        }
        $hasCurrentState = ProjectMedia::query()->where('project_id', $project->id)->whereNull('progress_update_id')
            ->where('kind', ProjectMedia::KIND_CURRENT_STATE)->exists();
        if (! $hasCurrentState) {
            throw InvestmentException::projectIncomplete(['current_state_images']);
        }
    }

    private function lockEditable(Project $project): Project
    {
        $locked = Project::query()->whereKey($project->id)->lockForUpdate()->firstOrFail();
        if (! $locked->isEditable()) {
            throw InvestmentException::projectNotEditable();
        }

        return $locked;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function content(array $data): array
    {
        return array_intersect_key($data, array_flip(self::CONTENT_FIELDS));
    }
}
