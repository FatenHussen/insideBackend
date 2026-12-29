<?php

namespace Modules\Investments\Http\Controllers\Api\V1;

use App\Shared\Http\ApiResponse;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;
use Modules\Investments\Application\Services\InvestmentViewCounter;
use Modules\Investments\Application\Services\OpportunityCompletionUpdates;
use Modules\Investments\Application\Services\OpportunityPublishing;
use Modules\Investments\Http\Requests\CompletionUpdateRequest;
use Modules\Investments\Http\Requests\OpportunityRequest;
use Modules\Investments\Http\Resources\OpportunityResource;
use Modules\Investments\Http\Resources\ProjectResource;
use Modules\Investments\Infrastructure\Persistence\Models\Interest;
use Modules\Investments\Infrastructure\Persistence\Models\InvestmentView;
use Modules\Investments\Infrastructure\Persistence\Models\Opportunity;
use Modules\Investments\Infrastructure\Persistence\Models\OpportunityFile;
use Modules\Organizations\Infrastructure\Persistence\Models\Organization;
use Modules\Organizations\Infrastructure\Persistence\Models\OrganizationCapability;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * FR-INV-04 / UC-33: an investment company with an active capability manages
 * its deals and collective funds, closes one early, deletes one that was
 * never public, and submits completion updates for review. There is
 * deliberately no route that lists interested persons for a company:
 * registrations reach INSIDE only (FR-INV-04 AC-3, INS-ROL-105); the company
 * sees only how many there are.
 */
final class CompanyOpportunityController extends Controller
{
    use ResolvesInvestmentActors;

    /** «فرصي» tabs: `published` is open published opportunities, `closed` the published ones no longer taking registrations. */
    public const LIST_STATUSES = [
        Opportunity::STATUS_DRAFT, Opportunity::STATUS_PENDING_REVIEW, Opportunity::STATUS_PUBLISHED,
        Opportunity::STATUS_REJECTED, Opportunity::STATUS_CHANGES_REQUESTED, 'closed',
    ];

    public function __construct(
        private OpportunityPublishing $opportunities,
        private OpportunityCompletionUpdates $completion,
        private InvestmentViewCounter $views,
    ) {}

    /**
     * «فرصي» with its tabs (الكل / منشورة / قيد المراجعة / مغلقة), plus the
     * account-screen figures in `summary`: counts per tab, registrations of
     * interest in total and this calendar month («14 مهتم هذا الشهر»), and
     * public detail views. Numbers only, never who registered.
     */
    public function index(Request $request): JsonResponse
    {
        $organization = $this->company($request);
        $filters = $request->validate(['status' => ['sometimes', Rule::in(self::LIST_STATUSES)], 'page' => ['sometimes', 'integer', 'min:1']]);
        $status = $filters['status'] ?? null;
        $page = Opportunity::query()->where('company_organization_id', $organization->id)
            ->when($status === 'closed', fn (Builder $query) => $query->where('status', Opportunity::STATUS_PUBLISHED)->closedForInterest())
            ->when($status === Opportunity::STATUS_PUBLISHED, fn (Builder $query) => $query->where('status', Opportunity::STATUS_PUBLISHED)->openForInterest())
            ->when($status !== null && ! in_array($status, ['closed', Opportunity::STATUS_PUBLISHED], true), fn (Builder $query) => $query->where('status', $status))
            ->latest('updated_at')->orderBy('id')->paginate(20);

        return ApiResponse::success($request, [
            'items' => $page->getCollection()->map(fn (Opportunity $opportunity): array => OpportunityResource::for($opportunity, ProjectResource::AUDIENCE_PUBLISHER)->resolve($request))->values()->all(),
            'pagination' => $this->pagination($page),
            'summary' => $this->summary($organization),
        ]);
    }

    public function store(OpportunityRequest $request): JsonResponse
    {
        $organization = $this->company($request);
        $opportunity = $this->opportunities->createDraft($request->validated(), Opportunity::PUBLISHER_COMPANY, $organization->id, $this->customer($request));

        return $this->respond($request, $opportunity->refresh(), 201);
    }

    public function show(Request $request, string $opportunity): JsonResponse
    {
        return $this->respond($request, $this->owned($request, $opportunity));
    }

    public function update(OpportunityRequest $request, string $opportunity): JsonResponse
    {
        $record = $this->owned($request, $opportunity);

        return $this->respond($request, $this->opportunities->updateDraft($record, $request->validated(), $this->customer($request))->refresh());
    }

    /** UC-33 step 4: one document or image per call. */
    public function addFile(Request $request, string $opportunity): JsonResponse
    {
        $record = $this->owned($request, $opportunity);
        $data = $request->validate([
            'kind' => ['required', Rule::in(OpportunityFile::KINDS)],
            'is_public' => ['sometimes', 'boolean'],
            'file' => ['required', 'file', 'max:10240', $request->input('kind') === OpportunityFile::KIND_DOCUMENT ? 'mimes:pdf,jpg,jpeg,png,webp' : 'mimes:jpg,jpeg,png,webp'],
        ]);

        $file = $this->opportunities->addFile($record, $data['kind'], (bool) ($data['is_public'] ?? $data['kind'] === OpportunityFile::KIND_IMAGE), $request->file('file'), $this->customer($request));

        return ApiResponse::success($request, ['file' => [
            'id' => $file->id,
            'kind' => $file->kind,
            'is_public' => $file->is_public,
            'url' => route('api.v1.mobile.investments.company.opportunities.files.show', ['opportunity' => $record->id, 'file' => $file->id]),
        ]], 201);
    }

    public function file(Request $request, string $opportunity, string $file): StreamedResponse
    {
        $record = $this->owned($request, $opportunity);
        $stored = OpportunityFile::query()->where('opportunity_id', $record->id)->whereKey($file)->firstOrFail();

        return $this->streamFile($stored->disk, $stored->path, 'private, max-age=300', $stored->original_name);
    }

    public function removeFile(Request $request, string $opportunity, string $file): JsonResponse
    {
        $record = $this->owned($request, $opportunity);
        $this->opportunities->removeFile($record, $file, $this->customer($request));

        return ApiResponse::success($request, ['removed' => true]);
    }

    public function submit(Request $request, string $opportunity): JsonResponse
    {
        $record = $this->owned($request, $opportunity);

        return $this->respond($request, $this->opportunities->submit($record, $this->customer($request))->refresh());
    }

    /** Screen «إغلاق الفرصة»: stops new registrations of a published, open opportunity. */
    public function close(Request $request, string $opportunity): JsonResponse
    {
        $record = $this->owned($request, $opportunity);
        $data = $request->validate(['reason' => ['sometimes', 'nullable', 'string', 'min:3', 'max:500']]);

        return $this->respond($request, $this->opportunities->close($record, $data['reason'] ?? null, $this->customer($request))->refresh());
    }

    /** Screen «فرصة مرفوضة» → «حذف»: only an opportunity that is not public (draft, rejected, changes requested). */
    public function destroy(Request $request, string $opportunity): JsonResponse
    {
        $record = $this->owned($request, $opportunity);
        $this->opportunities->delete($record, $this->customer($request));

        return ApiResponse::success($request, ['deleted' => true]);
    }

    /** SRS R05 «تحديث نسبة الاكتمال»: reviewed before the public percentage moves. */
    public function storeCompletionUpdate(CompletionUpdateRequest $request, string $opportunity): JsonResponse
    {
        $record = $this->owned($request, $opportunity);
        $data = $request->validated();
        $this->completion->submit($record, $this->customer($request), (int) $data['completion_percentage'], $data['note'] ?? null);

        return $this->respond($request, $record->refresh(), 201);
    }

    /**
     * @return array{total: int, by_status: array<string, int>, interest_count: int, interests_this_month: int, views_count: int}
     */
    private function summary(Organization $organization): array
    {
        $owned = fn (): Builder => Opportunity::query()->where('company_organization_id', $organization->id);
        $counts = $owned()->selectRaw('status, count(*) as aggregate')->groupBy('status')->pluck('aggregate', 'status');
        $closed = $owned()->where('status', Opportunity::STATUS_PUBLISHED)->closedForInterest()->count();
        $byStatus = [];
        foreach ([Opportunity::STATUS_DRAFT, Opportunity::STATUS_PENDING_REVIEW, Opportunity::STATUS_PUBLISHED, Opportunity::STATUS_REJECTED, Opportunity::STATUS_CHANGES_REQUESTED] as $status) {
            $byStatus[$status] = (int) ($counts[$status] ?? 0);
        }
        $byStatus[Opportunity::STATUS_PUBLISHED] -= $closed;
        $byStatus['closed'] = $closed;
        $ids = $owned()->pluck('id')->map(fn (mixed $id): string => (string) $id)->all();
        $interests = Interest::query()->whereIn('opportunity_id', $owned()->select('id'));

        return [
            'total' => array_sum($byStatus),
            'by_status' => $byStatus,
            'interest_count' => (clone $interests)->count(),
            'interests_this_month' => (clone $interests)->where('created_at', '>=', now()->startOfMonth())->count(),
            'views_count' => $this->views->totalFor(InvestmentView::SUBJECT_OPPORTUNITY, $ids),
        ];
    }

    private function respond(Request $request, Opportunity $opportunity, int $status = 200): JsonResponse
    {
        return ApiResponse::success($request, ['opportunity' => OpportunityResource::for($opportunity, ProjectResource::AUDIENCE_PUBLISHER)->resolve($request)], $status);
    }

    private function owned(Request $request, string $opportunityId): Opportunity
    {
        $organization = $this->company($request);
        $opportunity = Opportunity::query()->where('company_organization_id', $organization->id)->find($opportunityId);
        abort_if($opportunity === null, 404);

        return $opportunity;
    }

    private function company(Request $request): Organization
    {
        return $this->organizationActingAs($request, OrganizationCapability::TYPE_INVESTMENT_COMPANY);
    }
}
