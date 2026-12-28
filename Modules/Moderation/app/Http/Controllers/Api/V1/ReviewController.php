<?php

namespace Modules\Moderation\Http\Controllers\Api\V1;

use App\Shared\Contracts\AnalyticsRecorder;
use App\Shared\Contracts\AuditRecorder;
use App\Shared\Http\ApiResponse;
use App\Shared\Http\PageSize;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Modules\Identity\Infrastructure\Persistence\Models\StaffUser;
use Modules\Listings\Infrastructure\Persistence\Models\Listing;
use Modules\Listings\Infrastructure\Persistence\Models\ListingImage;
use Modules\Listings\Infrastructure\Persistence\Models\ListingRevision;
use Modules\Moderation\Application\Services\ReviewQueue;
use Modules\Moderation\Infrastructure\Persistence\Models\DuplicateCandidate;
use Modules\Moderation\Infrastructure\Persistence\Models\ListingReport;
use Modules\Moderation\Infrastructure\Persistence\Models\ReviewTask;

/**
 * FR-ADM-01 review queues: new and edited listings, detected duplicates,
 * reported listings and new offices (the office queue itself is served by
 * Organizations; its count is shown here).
 */
final class ReviewController extends Controller
{
    public function __construct(private ReviewQueue $queue, private AuditRecorder $audit, private AnalyticsRecorder $analytics) {}

    /**
     * Queue sizes for the review dashboard. The reported and office queues
     * are governed by their own grants, so a reviewer without one receives no
     * counter for it rather than a zero, as in the sidebar counters.
     */
    public function summary(Request $request): JsonResponse
    {
        /** @var StaffUser $staff */
        $staff = $request->user('staff');
        $open = ReviewTask::query()->where('status', ReviewTask::STATUS_OPEN);

        $queues = [
            'new' => (clone $open)->where('queue', ReviewTask::QUEUE_NEW)->count(),
            'edited' => (clone $open)->where('queue', ReviewTask::QUEUE_EDITED)->count(),
            'duplicates' => DuplicateCandidate::query()->where('status', DuplicateCandidate::STATUS_OPEN)->count(),
        ];
        if ($staff->can('listing_reports.manage')) {
            $queues['reported'] = ListingReport::query()->where('status', ListingReport::STATUS_OPEN)->distinct()->count('listing_id');
        }
        if ($staff->can('organizations.review')) {
            $queues['offices'] = DB::table('organization_verification_requests')->where('status', 'pending')->count();
        }

        return ApiResponse::success($request, ['queues' => $queues]);
    }

    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'queue' => ['sometimes', Rule::in([ReviewTask::QUEUE_NEW, ReviewTask::QUEUE_EDITED])],
            'status' => ['sometimes', Rule::in([ReviewTask::STATUS_OPEN, ReviewTask::STATUS_DECIDED, ReviewTask::STATUS_CANCELLED])],
            'page' => ['sometimes', 'integer', 'min:1'],
        ]);

        $page = ReviewTask::query()
            ->where('status', $filters['status'] ?? ReviewTask::STATUS_OPEN)
            ->when(isset($filters['queue']), fn ($query) => $query->where('queue', $filters['queue']))
            ->orderBy('submitted_at')->orderBy('id')->paginate(PageSize::from($request, 25));

        return ApiResponse::success($request, [
            'items' => $page->getCollection()->map(fn (ReviewTask $task): array => $this->taskSummary($task, $request))->values()->all(),
            'pagination' => ['current_page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'last_page' => $page->lastPage()],
        ]);
    }

    /** Item detail with the approved/submitted difference (AC-2) and duplicate candidates. */
    public function show(Request $request, ReviewTask $task): JsonResponse
    {
        $revision = ListingRevision::query()->findOrFail($task->subject_id);
        $listing = Listing::query()->findOrFail($task->listing_id);
        $approved = $listing->approved_revision_id === null ? null : ListingRevision::query()->find($listing->approved_revision_id);

        return ApiResponse::success($request, [
            'task' => $this->taskSummary($task, $request),
            'listing' => [
                'id' => $listing->id, 'reference' => $listing->reference, 'publisher_type' => $listing->publisher_type,
                'organization_id' => $listing->organization_id, 'owner_user_id' => $listing->owner_user_id,
            ],
            'submitted' => $this->revisionPayload($revision),
            'approved' => $approved === null ? null : $this->revisionPayload($approved),
            'changes' => $approved === null ? null : $this->diff($approved, $revision),
            'duplicates' => DuplicateCandidate::query()->where('listing_id', $listing->id)->where('status', DuplicateCandidate::STATUS_OPEN)
                ->orderByDesc('score')->get()->map(fn (DuplicateCandidate $candidate): array => [
                    'id' => $candidate->id, 'similar_listing_id' => $candidate->similar_listing_id,
                    'score' => $candidate->score, 'signals' => $candidate->signals,
                ])->values()->all(),
            'open_reports' => ListingReport::query()->where('listing_id', $listing->id)->where('status', ListingReport::STATUS_OPEN)->count(),
        ]);
    }

    public function claim(Request $request, ReviewTask $task): JsonResponse
    {
        $staff = $this->staff($request);
        $result = $this->queue->claim($task, $staff);

        return ApiResponse::success($request, [
            'task' => $this->taskSummary($result['task'], $request),
            'claim_token' => $result['claim_token'],
            'claim_expires_at' => $result['task']->claim_expires_at?->toISOString(),
        ]);
    }

    public function release(Request $request, ReviewTask $task): JsonResponse
    {
        $released = $this->queue->release($task, $this->staff($request));

        return ApiResponse::success($request, ['task' => $this->taskSummary($released, $request)]);
    }

    /** AC-1: approve, reject with reason, or request changes. */
    public function decide(Request $request, ReviewTask $task): JsonResponse
    {
        $staff = $this->staff($request);
        $data = $request->validate([
            'decision' => ['required', Rule::in([ReviewTask::DECISION_APPROVE, ReviewTask::DECISION_REJECT, ReviewTask::DECISION_CHANGES])],
            'claim_token' => ['required', 'string', 'size:64'],
            'reason_code' => ['required_unless:decision,approve', 'nullable', 'string', 'max:80'],
            'note' => ['nullable', 'string', 'max:2000'],
        ]);
        abort_unless($staff->can($data['decision'] === ReviewTask::DECISION_APPROVE ? 'listings.approve' : 'listings.reject'), 403);

        $statusBefore = $task->status;
        $decided = $this->queue->decide($task, $staff, $data['claim_token'], $data['decision'], $data['reason_code'] ?? null, $data['note'] ?? null);
        $this->audit->record('listing.review_decided', $staff, 'moderation_review_task', $decided->id, [
            'listing_id' => $decided->listing_id, 'revision_id' => $decided->subject_id,
            'decision' => $decided->decision, 'reason_code' => $decided->reason_code,
        ], ['status' => $statusBefore, 'decision' => null], [
            'status' => $decided->status, 'decision' => $decided->decision, 'reason_code' => $decided->reason_code, 'note' => $data['note'] ?? null,
        ]);
        $this->analytics->record('listing.reviewed', 'listing.reviewed:'.$decided->id, [
            'decision' => $decided->decision, 'queue' => $decided->queue, 'review_seconds' => $decided->review_seconds,
        ], $decided->listing_id, $decided->decided_at);

        return ApiResponse::success($request, ['task' => $this->taskSummary($decided, $request)]);
    }

    /** @return array<string, mixed> */
    private function taskSummary(ReviewTask $task, Request $request): array
    {
        $staff = $request->user('staff');
        $lockedByOther = $task->hasLiveClaim() && (! $staff instanceof StaffUser || $task->claimed_by !== $staff->id);

        return [
            'id' => $task->id,
            'queue' => $task->queue,
            'status' => $task->status,
            'listing_id' => $task->listing_id,
            'revision_id' => $task->subject_id,
            'submitted_at' => $task->submitted_at->toISOString(),
            'claimed_by' => $task->hasLiveClaim() ? $task->claimed_by : null,
            'claim_expires_at' => $task->hasLiveClaim() ? $task->claim_expires_at?->toISOString() : null,
            // TS-35-05: an item open with another reviewer is read-only.
            'read_only' => $lockedByOther || $task->status !== ReviewTask::STATUS_OPEN,
            'decision' => $task->decision,
            'reason_code' => $task->reason_code,
            'reason_note' => $task->reason_note,
            'decided_at' => $task->decided_at?->toISOString(),
            'review_seconds' => $task->review_seconds,
        ];
    }

    /** @return array<string, mixed> */
    private function revisionPayload(ListingRevision $revision): array
    {
        return [
            'id' => $revision->id,
            'revision_number' => $revision->revision_number,
            'payload' => (object) $revision->payload,
            'images' => $revision->images()->get()->map(fn (ListingImage $image): array => [
                'id' => $image->id,
                'content_hash' => $image->content_hash,
                'display_order' => $image->display_order,
                'original_url' => route('api.v1.admin.listings.images.original', ['listing' => $revision->listing_id, 'image' => $image->id]),
            ])->values()->all(),
        ];
    }

    /** @return array<string, array{before: mixed, after: mixed}> */
    private function diff(ListingRevision $approved, ListingRevision $submitted): array
    {
        $changes = [];
        $before = $approved->payload;
        $after = $submitted->payload;

        foreach ([...ListingRevision::CONTENT_FIELDS, 'attributes'] as $field) {
            if (($before[$field] ?? null) != ($after[$field] ?? null)) {
                $changes[$field] = ['before' => $before[$field] ?? null, 'after' => $after[$field] ?? null];
            }
        }

        $beforeImages = $approved->images()->pluck('content_hash')->all();
        $afterImages = $submitted->images()->pluck('content_hash')->all();
        if ($beforeImages !== $afterImages) {
            $changes['images'] = [
                'before' => ['count' => count($beforeImages)],
                'after' => [
                    'count' => count($afterImages),
                    'added' => count(array_diff($afterImages, $beforeImages)),
                    'removed' => count(array_diff($beforeImages, $afterImages)),
                ],
            ];
        }

        return $changes;
    }

    private function staff(Request $request): StaffUser
    {
        $staff = $request->user('staff');
        abort_unless($staff instanceof StaffUser, 401);

        return $staff;
    }
}
