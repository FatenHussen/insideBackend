<?php

namespace Modules\Moderation\Http\Controllers\Api\V1;

use App\Shared\Contracts\AuditRecorder;
use App\Shared\Http\ApiResponse;
use App\Shared\Http\PageSize;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Modules\Identity\Infrastructure\Persistence\Models\StaffUser;
use Modules\Identity\Infrastructure\Persistence\Models\User;
use Modules\Listings\Application\Services\ListingReviewOutcomes;
use Modules\Listings\Infrastructure\Persistence\Models\Listing;
use Modules\Moderation\Domain\Exceptions\ModerationException;
use Modules\Moderation\Infrastructure\Persistence\Models\DuplicateCandidate;
use Modules\Moderation\Infrastructure\Persistence\Models\ListingReport;

/**
 * FR-SRCH-09 listing reports and FR-LST-10 duplicate candidates: the
 * "reported" and "duplicates" review queues.
 */
final class ReportController extends Controller
{
    public function __construct(private ListingReviewOutcomes $outcomes, private AuditRecorder $audit) {}

    /** A signed-in user reports a published listing; repeating the same reason is idempotent (AC-3). */
    public function store(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->status === 'active', 401);
        $data = $request->validate([
            'listing_id' => ['required', 'uuid'],
            'reason' => ['required', Rule::in(ListingReport::REASONS)],
            'description' => ['required_if:reason,other', 'nullable', 'string', 'max:1000'],
        ]);

        if (! Listing::query()->publiclyVisible()->whereKey($data['listing_id'])->exists()) {
            throw ModerationException::listingNotReportable();
        }

        $report = ListingReport::query()->firstOrCreate(
            ['listing_id' => $data['listing_id'], 'reporter_user_id' => $user->id, 'reason' => $data['reason']],
            ['description' => $data['description'] ?? null, 'status' => ListingReport::STATUS_OPEN],
        );

        return ApiResponse::success($request, ['report' => [
            'id' => $report->id, 'reason' => $report->reason, 'status' => $report->status,
            'already_reported' => ! $report->wasRecentlyCreated,
        ]], $report->wasRecentlyCreated ? 201 : 200);
    }

    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'status' => ['sometimes', Rule::in([ListingReport::STATUS_OPEN, ListingReport::STATUS_RESOLVED])],
            'listing_id' => ['sometimes', 'uuid'],
        ]);
        $page = ListingReport::query()->where('status', $filters['status'] ?? ListingReport::STATUS_OPEN)
            ->when(isset($filters['listing_id']), fn ($query) => $query->where('listing_id', $filters['listing_id']))
            ->orderBy('created_at')->orderBy('id')->paginate(PageSize::from($request, 25));

        return ApiResponse::success($request, [
            // Reporter identity stays out of the queue; the reason is what matters.
            'items' => $page->getCollection()->map(fn (ListingReport $report): array => [
                'id' => $report->id, 'listing_id' => $report->listing_id, 'reason' => $report->reason,
                'description' => $report->description, 'status' => $report->status,
                'resolution' => $report->resolution, 'resolution_note' => $report->resolution_note,
                'created_at' => $report->created_at->toISOString(), 'resolved_at' => $report->resolved_at?->toISOString(),
            ])->values()->all(),
            'pagination' => ['current_page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'last_page' => $page->lastPage()],
        ]);
    }

    /** Resolving one report resolves every open report on that listing. */
    public function resolve(Request $request, ListingReport $report): JsonResponse
    {
        $staff = $this->staff($request);
        $data = $request->validate([
            'action' => ['required', Rule::in([ListingReport::RESOLUTION_DISMISSED, ListingReport::RESOLUTION_LISTING_HIDDEN])],
            'note' => ['required', 'string', 'min:3', 'max:1000'],
        ]);

        $resolved = DB::transaction(function () use ($report, $staff, $data): int {
            $locked = ListingReport::query()->whereKey($report->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== ListingReport::STATUS_OPEN) {
                throw ModerationException::reportAlreadyResolved();
            }
            if ($data['action'] === ListingReport::RESOLUTION_LISTING_HIDDEN) {
                $this->outcomes->hideForModeration($locked->listing_id);
            }

            return ListingReport::query()->where('listing_id', $locked->listing_id)->where('status', ListingReport::STATUS_OPEN)->update([
                'status' => ListingReport::STATUS_RESOLVED, 'resolution' => $data['action'], 'resolution_note' => $data['note'],
                'resolved_by' => $staff->id, 'resolved_at' => now(), 'updated_at' => now(),
            ]);
        });
        $this->audit->record('listing.reports_resolved', $staff, 'listing', $report->listing_id, ['action' => $data['action'], 'reports' => $resolved, 'report_id' => $report->id],
            ['reports_status' => ListingReport::STATUS_OPEN],
            ['reports_status' => ListingReport::STATUS_RESOLVED, 'resolution' => $data['action'], 'resolution_note' => $data['note'],
                'listing_hidden_for_moderation' => $data['action'] === ListingReport::RESOLUTION_LISTING_HIDDEN]);

        return ApiResponse::success($request, ['resolved_reports' => $resolved, 'action' => $data['action']]);
    }

    public function duplicates(Request $request): JsonResponse
    {
        $filters = $request->validate(['status' => ['sometimes', Rule::in([DuplicateCandidate::STATUS_OPEN, DuplicateCandidate::STATUS_CONFIRMED, DuplicateCandidate::STATUS_DISMISSED])]]);
        $page = DuplicateCandidate::query()->where('status', $filters['status'] ?? DuplicateCandidate::STATUS_OPEN)
            ->orderByDesc('score')->orderBy('id')->paginate(PageSize::from($request, 25));

        return ApiResponse::success($request, [
            'items' => $page->getCollection()->map(fn (DuplicateCandidate $candidate): array => [
                'id' => $candidate->id, 'listing_id' => $candidate->listing_id, 'similar_listing_id' => $candidate->similar_listing_id,
                'score' => $candidate->score, 'signals' => $candidate->signals, 'status' => $candidate->status,
                'created_at' => $candidate->created_at->toISOString(),
            ])->values()->all(),
            'pagination' => ['current_page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'last_page' => $page->lastPage()],
        ]);
    }

    /** Confirming hides the newer listing for moderation; dismissing keeps both. */
    public function decideDuplicate(Request $request, DuplicateCandidate $candidate): JsonResponse
    {
        $staff = $this->staff($request);
        $data = $request->validate(['decision' => ['required', Rule::in([DuplicateCandidate::STATUS_CONFIRMED, DuplicateCandidate::STATUS_DISMISSED])]]);

        $decided = DB::transaction(function () use ($candidate, $staff, $data): DuplicateCandidate {
            $locked = DuplicateCandidate::query()->whereKey($candidate->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== DuplicateCandidate::STATUS_OPEN) {
                throw ModerationException::candidateAlreadyDecided();
            }
            if ($data['decision'] === DuplicateCandidate::STATUS_CONFIRMED) {
                $this->outcomes->hideForModeration($locked->listing_id);
            }
            $locked->forceFill(['status' => $data['decision'], 'decided_by' => $staff->id, 'decided_at' => now()])->save();

            return $locked;
        });
        $this->audit->record('listing.duplicate_decided', $staff, 'listing', $decided->listing_id, ['candidate_id' => $decided->id, 'decision' => $decided->status, 'similar_listing_id' => $decided->similar_listing_id],
            ['candidate_status' => DuplicateCandidate::STATUS_OPEN],
            ['candidate_status' => $decided->status, 'listing_hidden_for_moderation' => $decided->status === DuplicateCandidate::STATUS_CONFIRMED]);

        return ApiResponse::success($request, ['candidate' => ['id' => $decided->id, 'status' => $decided->status]]);
    }

    private function staff(Request $request): StaffUser
    {
        $staff = $request->user('staff');
        abort_unless($staff instanceof StaffUser, 401);

        return $staff;
    }
}
