<?php

namespace Modules\Moderation\Http\Controllers\Api\V1;

use App\Shared\Contracts\AuditRecorder;
use App\Shared\Http\ApiResponse;
use App\Shared\Http\PageSize;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Modules\Identity\Infrastructure\Persistence\Models\StaffUser;
use Modules\Identity\Infrastructure\Persistence\Models\User;
use Modules\Listings\Application\Services\ListingReviewOutcomes;
use Modules\Listings\Infrastructure\Persistence\Models\Listing;
use Modules\Moderation\Application\Services\QueueClaims;
use Modules\Moderation\Domain\Exceptions\ModerationException;
use Modules\Moderation\Infrastructure\Persistence\Models\DuplicateCandidate;
use Modules\Moderation\Infrastructure\Persistence\Models\ListingReport;

/**
 * FR-SRCH-09 listing reports and FR-LST-10 duplicate candidates: the
 * "reported" and "duplicates" review queues. Opening an item claims it
 * (FR-ADM-01 AC-4) and review time runs from creation to decision (AC-3).
 */
final class ReportController extends Controller
{
    public function __construct(private ListingReviewOutcomes $outcomes, private AuditRecorder $audit, private QueueClaims $claims) {}

    /**
     * A signed-in user reports a published listing. Repeating the same reason
     * while that report is still open is idempotent (AC-3): it returns the
     * open report and only fills in a description the first one lacked.
     * After it is closed the same user may report again. The description is
     * optional, including when the reason is "other".
     */
    public function store(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->status === 'active', 401);
        $data = $request->validate([
            'listing_id' => ['required', 'uuid'],
            'reason' => ['required', Rule::in(ListingReport::REASONS)],
            'description' => ['nullable', 'string', 'max:1000'],
        ]);

        if (! Listing::query()->publiclyVisible()->whereKey($data['listing_id'])->exists()) {
            throw ModerationException::listingNotReportable();
        }

        $description = isset($data['description']) && trim($data['description']) !== '' ? trim($data['description']) : null;
        $openKey = ListingReport::openKey($data['listing_id'], $user->id, $data['reason']);
        try {
            $report = $this->fileReport($user, $data['listing_id'], $data['reason'], $description, $openKey);
        } catch (UniqueConstraintViolationException) {
            // A concurrent identical report won the open slot; answer with it.
            $report = $this->fileReport($user, $data['listing_id'], $data['reason'], $description, $openKey);
        }

        return ApiResponse::success($request, ['report' => $this->customerReport($report)], $report->wasRecentlyCreated ? 201 : 200);
    }

    private function fileReport(User $user, string $listingId, string $reason, ?string $description, string $openKey): ListingReport
    {
        return DB::transaction(function () use ($user, $listingId, $reason, $description, $openKey): ListingReport {
            $open = ListingReport::query()->where('open_key', $openKey)->lockForUpdate()->first();
            if ($open instanceof ListingReport) {
                if ($open->description === null && $description !== null) {
                    $open->forceFill(['description' => $description])->save();
                }
                $open->wasRecentlyCreated = false;

                return $open;
            }

            $number = ((int) ListingReport::query()->lockForUpdate()->max('reference_number')) + 1;
            $report = new ListingReport;
            $report->forceFill([
                'reference_number' => $number,
                'reference' => ListingReport::referenceFor($number),
                'listing_id' => $listingId,
                'reporter_user_id' => $user->id,
                'reason' => $reason,
                'open_key' => $openKey,
                'description' => $description,
                'status' => ListingReport::STATUS_OPEN,
            ])->save();

            return $report;
        });
    }

    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'status' => ['sometimes', Rule::in([ListingReport::STATUS_OPEN, ListingReport::STATUS_RESOLVED])],
            'listing_id' => ['sometimes', 'uuid'],
            'reference' => ['sometimes', 'string', 'max:20'],
        ]);
        $page = ListingReport::query()
            // A report number names one report, whatever its state.
            ->when(isset($filters['reference']),
                fn ($query) => $query->where('reference', mb_strtoupper(trim($filters['reference']))),
                fn ($query) => $query->where('status', $filters['status'] ?? ListingReport::STATUS_OPEN))
            ->when(isset($filters['listing_id']), fn ($query) => $query->where('listing_id', $filters['listing_id']))
            ->orderBy('created_at')->orderBy('id')->paginate(PageSize::from($request, 25));

        $staff = $this->staff($request);

        return ApiResponse::success($request, [
            'items' => $page->getCollection()->map(fn (ListingReport $report): array => $this->reportItem($report, $staff))->values()->all(),
            'pagination' => ['current_page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'last_page' => $page->lastPage()],
        ]);
    }

    /** AC-4: opening a report claims every open report on its listing. */
    public function claimReport(Request $request, ListingReport $report): JsonResponse
    {
        $staff = $this->staff($request);

        return ApiResponse::success($request, ['report' => $this->reportItem($this->claims->claimReports($report, $staff), $staff)]);
    }

    public function releaseReport(Request $request, ListingReport $report): JsonResponse
    {
        $staff = $this->staff($request);

        return ApiResponse::success($request, ['report' => $this->reportItem($this->claims->releaseReports($report, $staff), $staff)]);
    }

    /**
     * Resolving one report resolves every open report on that listing. An
     * unclaimed report can be resolved directly; one another reviewer holds
     * cannot.
     */
    public function resolve(Request $request, ListingReport $report): JsonResponse
    {
        $staff = $this->staff($request);
        $data = $request->validate([
            'action' => ['required', Rule::in([ListingReport::RESOLUTION_DISMISSED, ListingReport::RESOLUTION_LISTING_HIDDEN])],
            'note' => ['required', 'string', 'min:3', 'max:1000'],
        ]);

        $resolved = DB::transaction(function () use ($report, $staff, $data): int {
            $now = CarbonImmutable::now();
            $open = $this->claims->lockOpenReports($report, $staff, $now);
            if ($data['action'] === ListingReport::RESOLUTION_LISTING_HIDDEN) {
                $this->outcomes->hideForModeration($report->listing_id);
            }

            return ListingReport::query()->whereKey($open->modelKeys())->update([
                'status' => ListingReport::STATUS_RESOLVED, 'resolution' => $data['action'], 'resolution_note' => $data['note'],
                'resolved_by' => $staff->id, 'resolved_at' => $now, 'claimed_by' => null, 'claim_expires_at' => null, 'updated_at' => $now,
                // The reporter may file the same reason again from now on.
                'open_key' => null,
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

        $staff = $this->staff($request);

        return ApiResponse::success($request, [
            'items' => $page->getCollection()->map(fn (DuplicateCandidate $candidate): array => $this->candidateItem($candidate, $staff))->values()->all(),
            'pagination' => ['current_page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'last_page' => $page->lastPage()],
        ]);
    }

    /** AC-4: opening a duplicate candidate claims it. */
    public function claimDuplicate(Request $request, DuplicateCandidate $candidate): JsonResponse
    {
        $staff = $this->staff($request);

        return ApiResponse::success($request, ['candidate' => $this->candidateItem($this->claims->claimDuplicate($candidate, $staff), $staff)]);
    }

    public function releaseDuplicate(Request $request, DuplicateCandidate $candidate): JsonResponse
    {
        $staff = $this->staff($request);

        return ApiResponse::success($request, ['candidate' => $this->candidateItem($this->claims->releaseDuplicate($candidate, $staff), $staff)]);
    }

    /**
     * Confirming hides the newer listing for moderation; dismissing keeps
     * both. A candidate another reviewer holds cannot be decided.
     */
    public function decideDuplicate(Request $request, DuplicateCandidate $candidate): JsonResponse
    {
        $staff = $this->staff($request);
        $data = $request->validate(['decision' => ['required', Rule::in([DuplicateCandidate::STATUS_CONFIRMED, DuplicateCandidate::STATUS_DISMISSED])]]);

        $decided = DB::transaction(function () use ($candidate, $staff, $data): DuplicateCandidate {
            $now = CarbonImmutable::now();
            $locked = $this->claims->lockOpenDuplicate($candidate, $staff, $now);
            if ($data['decision'] === DuplicateCandidate::STATUS_CONFIRMED) {
                $this->outcomes->hideForModeration($locked->listing_id);
            }
            $locked->forceFill([
                'status' => $data['decision'], 'decided_by' => $staff->id, 'decided_at' => $now,
                'claimed_by' => null, 'claim_expires_at' => null,
            ])->save();

            return $locked;
        });
        $this->audit->record('listing.duplicate_decided', $staff, 'listing', $decided->listing_id, ['candidate_id' => $decided->id, 'decision' => $decided->status, 'similar_listing_id' => $decided->similar_listing_id],
            ['candidate_status' => DuplicateCandidate::STATUS_OPEN],
            ['candidate_status' => $decided->status, 'listing_hidden_for_moderation' => $decided->status === DuplicateCandidate::STATUS_CONFIRMED]);

        return ApiResponse::success($request, ['candidate' => ['id' => $decided->id, 'status' => $decided->status]]);
    }

    /**
     * A queue row. The reporter's identity stays out of the queue; the
     * reason is what matters. An item is read-only while another reviewer
     * holds it (TS-35-05) or once it is closed.
     *
     * @return array<string, mixed>
     */
    private function reportItem(ListingReport $report, StaffUser $viewer): array
    {
        $claimed = $report->hasLiveClaim();

        return [
            'id' => $report->id, 'reference' => $report->reference, 'listing_id' => $report->listing_id, 'reason' => $report->reason,
            'description' => $report->description, 'status' => $report->status,
            'resolution' => $report->resolution, 'resolution_note' => $report->resolution_note,
            'claimed_by' => $claimed ? $report->claimed_by : null,
            'claim_expires_at' => $claimed ? $report->claim_expires_at?->toISOString() : null,
            'read_only' => ($claimed && $report->claimed_by !== $viewer->id) || $report->status !== ListingReport::STATUS_OPEN,
            'created_at' => $report->created_at->toISOString(), 'resolved_at' => $report->resolved_at?->toISOString(),
            'review_seconds' => $report->resolved_at === null ? null : max(0, $report->resolved_at->getTimestamp() - $report->created_at->getTimestamp()),
        ];
    }

    /** @return array<string, mixed> */
    private function candidateItem(DuplicateCandidate $candidate, StaffUser $viewer): array
    {
        $claimed = $candidate->hasLiveClaim();

        return [
            'id' => $candidate->id, 'listing_id' => $candidate->listing_id, 'similar_listing_id' => $candidate->similar_listing_id,
            'score' => $candidate->score, 'signals' => $candidate->signals, 'status' => $candidate->status,
            'claimed_by' => $claimed ? $candidate->claimed_by : null,
            'claim_expires_at' => $claimed ? $candidate->claim_expires_at?->toISOString() : null,
            'read_only' => ($claimed && $candidate->claimed_by !== $viewer->id) || $candidate->status !== DuplicateCandidate::STATUS_OPEN,
            'created_at' => $candidate->created_at->toISOString(), 'decided_at' => $candidate->decided_at?->toISOString(),
            'review_seconds' => $candidate->decided_at === null ? null : max(0, $candidate->decided_at->getTimestamp() - $candidate->created_at->getTimestamp()),
        ];
    }

    /** @return array<string, mixed> */
    private function customerReport(ListingReport $report): array
    {
        $listingReference = Listing::query()->whereKey($report->listing_id)->value('reference');

        return [
            'id' => $report->id,
            'reference' => $report->reference,
            'reason' => $report->reason,
            'reason_label' => ListingReport::reasonLabels($report->reason),
            'description' => $report->description,
            'status' => $report->status,
            'status_label' => ListingReport::statusLabels($report->status),
            'listing_reference' => is_string($listingReference) ? $listingReference : null,
            'created_at' => $report->created_at->toISOString(),
            'already_reported' => ! $report->wasRecentlyCreated,
        ];
    }

    private function staff(Request $request): StaffUser
    {
        $staff = $request->user('staff');
        abort_unless($staff instanceof StaffUser, 401);

        return $staff;
    }
}
