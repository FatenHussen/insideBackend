<?php

namespace Modules\Investments\Application\Services;

use App\Shared\Contracts\AnalyticsRecorder;
use App\Shared\Contracts\AuditRecorder;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Modules\Identity\Infrastructure\Persistence\Models\StaffUser;
use Modules\Identity\Infrastructure\Persistence\Models\User;
use Modules\Investments\Domain\Exceptions\InvestmentException;
use Modules\Investments\Infrastructure\Persistence\Models\ProgressUpdate;
use Modules\Investments\Infrastructure\Persistence\Models\Project;
use Modules\Investments\Infrastructure\Persistence\Models\ProjectMedia;
use Modules\Investments\Infrastructure\Persistence\Models\ReviewTask;
use Throwable;

/**
 * FR-INV-03 / UC-32: the developer submits a new completion percentage with
 * images and a note. The update waits for review while the previously
 * approved percentage stays public (AC-2); a decrease needs an explicit
 * confirmation and a reason (UC-32 ر1). One update may be pending at a time.
 * INSIDE's own projects skip the review: the team publishes their progress.
 */
final class ProgressUpdates
{
    public const MAX_IMAGES = 10;

    public function __construct(
        private AuditRecorder $audit,
        private InvestmentMediaStore $media,
        private InvestmentReviewQueue $reviews,
        private AnalyticsRecorder $analytics,
    ) {}

    /** @param list<UploadedFile> $images */
    public function submit(Project $project, User $developer, int $percentage, string $note, bool $confirmDecrease, ?string $decreaseReason, array $images): ProgressUpdate
    {
        $current = $project->completion_percentage;
        $isDecrease = $percentage < $current;
        if ($isDecrease && (! $confirmDecrease || $decreaseReason === null || trim($decreaseReason) === '')) {
            throw InvestmentException::decreaseNotConfirmed($current);
        }

        $stored = [];
        foreach ($images as $image) {
            $stored[] = $this->media->store($image, 'investments/projects/'.$project->id.'/progress');
        }

        try {
            return DB::transaction(function () use ($project, $developer, $percentage, $note, $isDecrease, $decreaseReason, $stored): ProgressUpdate {
                $locked = Project::query()->whereKey($project->id)->lockForUpdate()->firstOrFail();
                if ($locked->status !== Project::STATUS_PUBLISHED) {
                    throw InvestmentException::projectNotPublished();
                }
                if (ProgressUpdate::query()->where('pending_project_id', $locked->id)->exists()) {
                    throw InvestmentException::progressUpdatePending();
                }
                if ($percentage < $locked->completion_percentage && ! $isDecrease) {
                    throw InvestmentException::decreaseNotConfirmed($locked->completion_percentage);
                }

                $now = CarbonImmutable::now();
                try {
                    $update = ProgressUpdate::query()->create([
                        'project_id' => $locked->id,
                        'percentage' => $percentage,
                        'previous_percentage' => $locked->completion_percentage,
                        'note' => $note,
                        'is_decrease' => $percentage < $locked->completion_percentage,
                        'decrease_reason' => $percentage < $locked->completion_percentage ? $decreaseReason : null,
                        'status' => ProgressUpdate::STATUS_PENDING_REVIEW,
                        'pending_project_id' => $locked->id,
                        'submitted_by_user_id' => $developer->id,
                        'submitted_at' => $now,
                    ]);
                } catch (UniqueConstraintViolationException) {
                    throw InvestmentException::progressUpdatePending();
                }

                $this->attachImages($locked, $update, $stored);

                $this->reviews->open(ReviewTask::SUBJECT_PROGRESS_UPDATE, $update->id, 1, $locked->id, null, $now);
                $this->audit->record('investment.progress_update_submitted', $developer, 'investment_progress_update', $update->id, [
                    'project_id' => $locked->id, 'percentage' => $percentage, 'previous_percentage' => $update->previous_percentage,
                    'is_decrease' => $update->is_decrease, 'decrease_reason' => $update->decrease_reason,
                ]);

                return $update;
            });
        } catch (Throwable $exception) {
            foreach ($stored as $file) {
                $this->media->delete($file['disk'], $file['path']);
            }
            throw $exception;
        }
    }

    /**
     * FR-ADM-14: INSIDE is the publisher of its own projects, so the team posts
     * their progress directly. The update is approved on arrival and moves the
     * public percentage at once; the same decrease confirmation applies, and the
     * staff actor is kept in the audit log.
     *
     * @param  list<UploadedFile>  $images
     */
    public function publishAsInside(Project $project, StaffUser $staff, int $percentage, string $note, bool $confirmDecrease, ?string $decreaseReason, array $images): ProgressUpdate
    {
        $current = $project->completion_percentage;
        if ($percentage < $current && (! $confirmDecrease || $decreaseReason === null || trim($decreaseReason) === '')) {
            throw InvestmentException::decreaseNotConfirmed($current);
        }

        $stored = [];
        foreach ($images as $image) {
            $stored[] = $this->media->store($image, 'investments/projects/'.$project->id.'/progress');
        }

        try {
            $update = DB::transaction(function () use ($project, $staff, $percentage, $note, $decreaseReason, $stored): ProgressUpdate {
                $locked = Project::query()->whereKey($project->id)->lockForUpdate()->firstOrFail();
                if ($locked->publisher_type !== Project::PUBLISHER_INSIDE) {
                    throw InvestmentException::notPublishableAsInside();
                }
                if ($locked->status !== Project::STATUS_PUBLISHED) {
                    throw InvestmentException::projectNotPublished();
                }
                if (ProgressUpdate::query()->where('pending_project_id', $locked->id)->exists()) {
                    throw InvestmentException::progressUpdatePending();
                }

                $now = CarbonImmutable::now();
                $isDecrease = $percentage < $locked->completion_percentage;
                $update = ProgressUpdate::query()->create([
                    'project_id' => $locked->id,
                    'percentage' => $percentage,
                    'previous_percentage' => $locked->completion_percentage,
                    'note' => $note,
                    'is_decrease' => $isDecrease,
                    'decrease_reason' => $isDecrease ? $decreaseReason : null,
                    'status' => ProgressUpdate::STATUS_APPROVED,
                    'pending_project_id' => null,
                    'submitted_by_user_id' => null,
                    'submitted_at' => $now,
                    'decided_at' => $now,
                ]);
                $this->attachImages($locked, $update, $stored);
                $locked->forceFill(['completion_percentage' => $percentage])->save();
                $this->audit->record('investment.progress_update_published', $staff, 'investment_progress_update', $update->id, [
                    'project_id' => $locked->id, 'percentage' => $percentage, 'previous_percentage' => $update->previous_percentage,
                    'is_decrease' => $isDecrease, 'decrease_reason' => $update->decrease_reason,
                ]);

                return $update;
            });
        } catch (Throwable $exception) {
            foreach ($stored as $file) {
                $this->media->delete($file['disk'], $file['path']);
            }
            throw $exception;
        }

        $this->analytics->record('investment.progress_update_approved', 'investment.progress_update_approved:'.$update->id,
            ['percentage' => $update->percentage, 'is_decrease' => $update->is_decrease], $project->id, $update->decided_at);

        return $update;
    }

    /** @param  list<array<string, mixed>>  $stored */
    private function attachImages(Project $project, ProgressUpdate $update, array $stored): void
    {
        foreach ($stored as $index => $file) {
            $image = new ProjectMedia;
            $image->forceFill($file + [
                'project_id' => $project->id,
                'progress_update_id' => $update->id,
                'kind' => ProjectMedia::KIND_PROGRESS,
                'display_order' => $index + 1,
            ])->save();
        }
    }
}
