<?php

namespace Modules\Investments\Http\Controllers\Api\V1;

use App\Shared\Http\ApiResponse;
use App\Shared\Http\PageSize;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;
use Modules\Identity\Infrastructure\Persistence\Models\StaffUser;
use Modules\Investments\Application\Services\InvestmentReviewQueue;
use Modules\Investments\Http\Resources\OpportunityResource;
use Modules\Investments\Http\Resources\ProjectResource;
use Modules\Investments\Infrastructure\Persistence\Models\Opportunity;
use Modules\Investments\Infrastructure\Persistence\Models\OpportunityCompletionUpdate;
use Modules\Investments\Infrastructure\Persistence\Models\ProgressUpdate;
use Modules\Investments\Infrastructure\Persistence\Models\Project;
use Modules\Investments\Infrastructure\Persistence\Models\ReviewTask;

/**
 * FR-ADM-14 / UC-51 review of projects, progress updates, opportunities and
 * opportunity completion updates (investments.review). The reviewer sees the
 * submitted data, its documents and the disclaimer that will be attached
 * (UC-51 step 2), claims the item, then approves, rejects with a reason, or
 * requests changes.
 */
final class StaffReviewController extends Controller
{
    use ResolvesInvestmentActors;

    public function __construct(private InvestmentReviewQueue $queue) {}

    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'subject_type' => ['sometimes', Rule::in(ReviewTask::SUBJECTS)],
            'status' => ['sometimes', Rule::in([ReviewTask::STATUS_OPEN, ReviewTask::STATUS_DECIDED])],
            'page' => ['sometimes', 'integer', 'min:1'],
        ]);
        $page = ReviewTask::query()->where('status', $filters['status'] ?? ReviewTask::STATUS_OPEN)
            ->when(isset($filters['subject_type']), fn ($query) => $query->where('subject_type', $filters['subject_type']))
            ->orderBy('submitted_at')->orderBy('id')->paginate(PageSize::from($request, 25));

        return ApiResponse::success($request, [
            'items' => $page->getCollection()->map(fn (ReviewTask $task): array => $this->taskSummary($task, $request))->values()->all(),
            'pagination' => $this->pagination($page),
        ]);
    }

    public function show(Request $request, ReviewTask $task): JsonResponse
    {
        $subject = match ($task->subject_type) {
            ReviewTask::SUBJECT_OPPORTUNITY => ['opportunity' => OpportunityResource::for(Opportunity::query()->withTrashed()->findOrFail($task->subject_id), ProjectResource::AUDIENCE_STAFF)->resolve($request)],
            ReviewTask::SUBJECT_COMPLETION_UPDATE => [
                'opportunity' => OpportunityResource::for(Opportunity::query()->withTrashed()->findOrFail((string) $task->opportunity_id), ProjectResource::AUDIENCE_STAFF)->resolve($request),
                'completion_update_id' => OpportunityCompletionUpdate::query()->findOrFail($task->subject_id)->id,
            ],
            ReviewTask::SUBJECT_PROJECT => ['project' => ProjectResource::for(Project::query()->withTrashed()->findOrFail($task->subject_id), ProjectResource::AUDIENCE_STAFF)->resolve($request)],
            default => [
                'project' => ProjectResource::for(Project::query()->withTrashed()->findOrFail((string) $task->project_id), ProjectResource::AUDIENCE_STAFF)->resolve($request),
                'progress_update_id' => ProgressUpdate::query()->findOrFail($task->subject_id)->id,
            ],
        };

        return ApiResponse::success($request, ['task' => $this->taskSummary($task, $request)] + $subject);
    }

    public function claim(Request $request, ReviewTask $task): JsonResponse
    {
        $result = $this->queue->claim($task, $this->staff($request));

        return ApiResponse::success($request, [
            'task' => $this->taskSummary($result['task'], $request),
            'claim_token' => $result['claim_token'],
            'claim_expires_at' => $result['task']->claim_expires_at?->toISOString(),
        ]);
    }

    public function release(Request $request, ReviewTask $task): JsonResponse
    {
        return ApiResponse::success($request, ['task' => $this->taskSummary($this->queue->release($task, $this->staff($request)), $request)]);
    }

    public function decide(Request $request, ReviewTask $task): JsonResponse
    {
        $data = $request->validate([
            'decision' => ['required', Rule::in([ReviewTask::DECISION_APPROVE, ReviewTask::DECISION_REJECT, ReviewTask::DECISION_CHANGES])],
            'claim_token' => ['required', 'string', 'size:64'],
            'reason' => ['required_unless:decision,approve', 'nullable', 'string', 'min:3', 'max:2000'],
        ]);

        $decided = $this->queue->decide($task, $this->staff($request), $data['claim_token'], $data['decision'], $data['reason'] ?? null);

        return ApiResponse::success($request, ['task' => $this->taskSummary($decided, $request)]);
    }

    /** @return array<string, mixed> */
    private function taskSummary(ReviewTask $task, Request $request): array
    {
        $staff = $request->user('staff');
        $lockedByOther = $task->hasLiveClaim() && (! $staff instanceof StaffUser || $task->claimed_by !== $staff->id);

        return [
            'id' => $task->id,
            'subject_type' => $task->subject_type,
            'subject_id' => $task->subject_id,
            'submission_version' => $task->submission_version,
            'project_id' => $task->project_id,
            'opportunity_id' => $task->opportunity_id,
            'status' => $task->status,
            'submitted_at' => $task->submitted_at->toISOString(),
            'claimed_by' => $task->hasLiveClaim() ? $task->claimed_by : null,
            'claim_expires_at' => $task->hasLiveClaim() ? $task->claim_expires_at?->toISOString() : null,
            'read_only' => $lockedByOther || $task->status !== ReviewTask::STATUS_OPEN,
            'decision' => $task->decision,
            'decision_reason' => $task->decision_reason,
            'decided_at' => $task->decided_at?->toISOString(),
            'review_seconds' => $task->review_seconds,
        ];
    }
}
