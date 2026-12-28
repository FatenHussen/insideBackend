<?php

namespace Modules\Investments\Application\Services;

use App\Shared\Contracts\AnalyticsRecorder;
use App\Shared\Contracts\NotificationDispatcher;
use Carbon\CarbonImmutable;
use Modules\Investments\Domain\Exceptions\InvestmentException;
use Modules\Investments\Infrastructure\Persistence\Models\Opportunity;
use Modules\Investments\Infrastructure\Persistence\Models\OpportunityCompletionUpdate;
use Modules\Investments\Infrastructure\Persistence\Models\ProgressUpdate;
use Modules\Investments\Infrastructure\Persistence\Models\Project;
use Modules\Investments\Infrastructure\Persistence\Models\ReviewTask;
use Modules\Organizations\Infrastructure\Persistence\Models\Organization;

/**
 * Applies a review decision to the reviewed subject (inside the decision
 * transaction) and, once committed, notifies the publisher (UC-51 step 3,
 * alternative a1) and records the analytics event. Each subject is locked and
 * must still be awaiting review in the submitted version.
 */
final class InvestmentReviewOutcomes
{
    public function __construct(private NotificationDispatcher $notifications, private AnalyticsRecorder $analytics) {}

    public function apply(ReviewTask $task, string $decision, ?string $reason, CarbonImmutable $now): void
    {
        match ($task->subject_type) {
            ReviewTask::SUBJECT_PROJECT => $this->applyToProject($task, $decision, $reason, $now),
            ReviewTask::SUBJECT_OPPORTUNITY => $this->applyToOpportunity($task, $decision, $reason, $now),
            ReviewTask::SUBJECT_COMPLETION_UPDATE => $this->applyToCompletionUpdate($task, $decision, $reason, $now),
            default => $this->applyToProgressUpdate($task, $decision, $reason, $now),
        };
    }

    public function afterDecision(ReviewTask $task): void
    {
        $suffix = match ($task->decision) {
            ReviewTask::DECISION_APPROVE => 'approved',
            ReviewTask::DECISION_REJECT => 'rejected',
            default => 'changes_requested',
        };

        if ($task->subject_type === ReviewTask::SUBJECT_COMPLETION_UPDATE) {
            $update = OpportunityCompletionUpdate::query()->findOrFail($task->subject_id);
            $opportunity = Opportunity::query()->withTrashed()->findOrFail($update->opportunity_id);
            $this->notifyOwner($opportunity->company_organization_id, 'investment.completion_update_'.$suffix, [
                'target_id' => $opportunity->id, 'title' => $opportunity->title, 'percentage' => $update->completion_percentage, 'reason' => $task->decision_reason,
            ], $task);

            return;
        }

        if ($task->subject_type === ReviewTask::SUBJECT_OPPORTUNITY) {
            $opportunity = Opportunity::query()->findOrFail($task->subject_id);
            $this->notifyOwner($opportunity->company_organization_id, 'investment.opportunity_'.$suffix, [
                'target_id' => $opportunity->id, 'title' => $opportunity->title, 'reason' => $task->decision_reason,
            ], $task);
            if ($task->decision === ReviewTask::DECISION_APPROVE) {
                $this->recordOpportunityPublished($opportunity);
            }

            return;
        }

        $project = Project::query()->findOrFail((string) $task->project_id);
        if ($task->subject_type === ReviewTask::SUBJECT_PROJECT) {
            $this->notifyOwner($project->developer_organization_id, 'investment.project_'.$suffix, [
                'target_id' => $project->id, 'name' => $project->name, 'reason' => $task->decision_reason,
            ], $task);
            if ($task->decision === ReviewTask::DECISION_APPROVE) {
                $this->recordProjectPublished($project);
            }

            return;
        }

        $update = ProgressUpdate::query()->findOrFail($task->subject_id);
        $this->notifyOwner($project->developer_organization_id, 'investment.progress_update_'.$suffix, [
            'target_id' => $project->id, 'name' => $project->name, 'percentage' => $update->percentage, 'reason' => $task->decision_reason,
        ], $task);
        if ($task->decision === ReviewTask::DECISION_APPROVE) {
            $this->analytics->record('investment.progress_update_approved', 'investment.progress_update_approved:'.$update->id,
                ['percentage' => $update->percentage, 'is_decrease' => $update->is_decrease], $project->id, $update->decided_at);
        }
    }

    public function recordProjectPublished(Project $project): void
    {
        $this->analytics->record('investment.project_published', 'investment.project_published:'.$project->id,
            ['publisher_type' => $project->publisher_type, 'payment_method' => $project->payment_method], $project->id, $project->published_at);
    }

    public function recordOpportunityPublished(Opportunity $opportunity): void
    {
        $this->analytics->record('investment.opportunity_published', 'investment.opportunity_published:'.$opportunity->id,
            ['publisher_type' => $opportunity->publisher_type, 'kind' => $opportunity->kind, 'currency' => $opportunity->currency], $opportunity->id, $opportunity->published_at);
    }

    private function applyToProject(ReviewTask $task, string $decision, ?string $reason, CarbonImmutable $now): void
    {
        $project = Project::query()->whereKey($task->subject_id)->lockForUpdate()->firstOrFail();
        if ($project->status !== Project::STATUS_PENDING_REVIEW || $project->submission_version !== $task->submission_version) {
            throw InvestmentException::reviewAlreadyDecided();
        }

        $project->forceFill(match ($decision) {
            ReviewTask::DECISION_APPROVE => ['status' => Project::STATUS_PUBLISHED, 'published_at' => $project->published_at ?? $now, 'last_decision_reason' => null],
            ReviewTask::DECISION_REJECT => ['status' => Project::STATUS_REJECTED, 'last_decision_reason' => $reason],
            default => ['status' => Project::STATUS_CHANGES_REQUESTED, 'last_decision_reason' => $reason],
        })->save();
    }

    private function applyToOpportunity(ReviewTask $task, string $decision, ?string $reason, CarbonImmutable $now): void
    {
        $opportunity = Opportunity::query()->whereKey($task->subject_id)->lockForUpdate()->firstOrFail();
        if ($opportunity->status !== Opportunity::STATUS_PENDING_REVIEW || $opportunity->submission_version !== $task->submission_version) {
            throw InvestmentException::reviewAlreadyDecided();
        }

        $opportunity->forceFill(match ($decision) {
            ReviewTask::DECISION_APPROVE => ['status' => Opportunity::STATUS_PUBLISHED, 'published_at' => $opportunity->published_at ?? $now, 'last_decision_reason' => null],
            ReviewTask::DECISION_REJECT => ['status' => Opportunity::STATUS_REJECTED, 'last_decision_reason' => $reason],
            default => ['status' => Opportunity::STATUS_CHANGES_REQUESTED, 'last_decision_reason' => $reason],
        })->save();
    }

    /** FR-INV-03 AC-2: only an approved update moves the public percentage. */
    private function applyToProgressUpdate(ReviewTask $task, string $decision, ?string $reason, CarbonImmutable $now): void
    {
        $project = Project::query()->whereKey((string) $task->project_id)->lockForUpdate()->firstOrFail();
        $update = ProgressUpdate::query()->whereKey($task->subject_id)->lockForUpdate()->firstOrFail();
        if ($update->status !== ProgressUpdate::STATUS_PENDING_REVIEW) {
            throw InvestmentException::reviewAlreadyDecided();
        }

        $approved = $decision === ReviewTask::DECISION_APPROVE;
        $update->forceFill([
            'status' => $approved ? ProgressUpdate::STATUS_APPROVED : ProgressUpdate::STATUS_REJECTED,
            'pending_project_id' => null,
            'decided_at' => $now,
            'decision_reason' => $approved ? null : $reason,
        ])->save();

        if ($approved) {
            $project->forceFill(['completion_percentage' => $update->percentage])->save();
        }
    }

    /** Only an approved completion update moves the public percentage, as for project progress. */
    private function applyToCompletionUpdate(ReviewTask $task, string $decision, ?string $reason, CarbonImmutable $now): void
    {
        $opportunity = Opportunity::query()->whereKey((string) $task->opportunity_id)->lockForUpdate()->firstOrFail();
        $update = OpportunityCompletionUpdate::query()->whereKey($task->subject_id)->lockForUpdate()->firstOrFail();
        if ($update->status !== OpportunityCompletionUpdate::STATUS_PENDING_REVIEW) {
            throw InvestmentException::reviewAlreadyDecided();
        }

        $approved = $decision === ReviewTask::DECISION_APPROVE;
        $update->forceFill([
            'status' => $approved ? OpportunityCompletionUpdate::STATUS_APPROVED : OpportunityCompletionUpdate::STATUS_REJECTED,
            'pending_opportunity_id' => null,
            'decided_at' => $now,
            'decision_reason' => $approved ? null : $reason,
        ])->save();

        if ($approved) {
            $opportunity->forceFill(['completion_percentage' => $update->completion_percentage])->save();
        }
    }

    /** @param array<string, scalar|null> $data */
    private function notifyOwner(?string $organizationId, string $type, array $data, ReviewTask $task): void
    {
        $organization = $organizationId === null ? null : Organization::query()->find($organizationId);
        if (! $organization instanceof Organization) {
            return;
        }

        $this->notifications->toCustomer($organization->owner_user_id, $type, $data, 'investment.review:'.$task->id);
    }
}
