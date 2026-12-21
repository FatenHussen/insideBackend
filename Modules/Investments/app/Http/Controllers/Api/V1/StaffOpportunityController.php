<?php

namespace Modules\Investments\Http\Controllers\Api\V1;

use App\Shared\Http\ApiResponse;
use App\Shared\Http\PageSize;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;
use Modules\Investments\Application\Services\OpportunityPublishing;
use Modules\Investments\Domain\Exceptions\InvestmentException;
use Modules\Investments\Http\Requests\OpportunityRequest;
use Modules\Investments\Http\Resources\OpportunityResource;
use Modules\Investments\Http\Resources\ProjectResource;
use Modules\Investments\Infrastructure\Persistence\Models\Opportunity;
use Modules\Investments\Infrastructure\Persistence\Models\OpportunityFile;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * FR-ADM-14 / UC-33 a1: staff read every opportunity (investments.view) and,
 * with investments.publish_inside, write and publish deals and funds as
 * INSIDE, recorded as an authorized staff action.
 */
final class StaffOpportunityController extends Controller
{
    use ResolvesInvestmentActors;

    public function __construct(private OpportunityPublishing $opportunities) {}

    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'status' => ['sometimes', Rule::in([Opportunity::STATUS_DRAFT, Opportunity::STATUS_PENDING_REVIEW, Opportunity::STATUS_PUBLISHED, Opportunity::STATUS_REJECTED, Opportunity::STATUS_CHANGES_REQUESTED])],
            'publisher_type' => ['sometimes', Rule::in([Opportunity::PUBLISHER_COMPANY, Opportunity::PUBLISHER_INSIDE])],
            'page' => ['sometimes', 'integer', 'min:1'],
        ]);
        $page = Opportunity::query()
            ->when(isset($filters['status']), fn ($query) => $query->where('status', $filters['status']))
            ->when(isset($filters['publisher_type']), fn ($query) => $query->where('publisher_type', $filters['publisher_type']))
            ->latest('updated_at')->orderBy('id')->paginate(PageSize::from($request, 20));

        return ApiResponse::success($request, [
            'items' => $page->getCollection()->map(fn (Opportunity $opportunity): array => OpportunityResource::for($opportunity, ProjectResource::AUDIENCE_STAFF)->resolve($request))->values()->all(),
            'pagination' => $this->pagination($page),
        ]);
    }

    public function show(Request $request, Opportunity $opportunity): JsonResponse
    {
        return $this->respond($request, $opportunity);
    }

    public function file(Opportunity $opportunity, string $file): StreamedResponse
    {
        $stored = OpportunityFile::query()->where('opportunity_id', $opportunity->id)->whereKey($file)->firstOrFail();

        return $this->streamFile($stored->disk, $stored->path, 'private, no-store', $stored->original_name);
    }

    public function store(OpportunityRequest $request): JsonResponse
    {
        $opportunity = $this->opportunities->createDraft($request->validated(), Opportunity::PUBLISHER_INSIDE, null, $this->staff($request));

        return $this->respond($request, $opportunity->refresh(), 201);
    }

    public function update(OpportunityRequest $request, Opportunity $opportunity): JsonResponse
    {
        $this->assertInside($opportunity);

        return $this->respond($request, $this->opportunities->updateDraft($opportunity, $request->validated(), $this->staff($request))->refresh());
    }

    public function addFile(Request $request, Opportunity $opportunity): JsonResponse
    {
        $this->assertInside($opportunity);
        $data = $request->validate([
            'kind' => ['required', Rule::in(OpportunityFile::KINDS)],
            'is_public' => ['sometimes', 'boolean'],
            'file' => ['required', 'file', 'max:10240', $request->input('kind') === OpportunityFile::KIND_DOCUMENT ? 'mimes:pdf,jpg,jpeg,png,webp' : 'mimes:jpg,jpeg,png,webp'],
        ]);
        $file = $this->opportunities->addFile($opportunity, $data['kind'], (bool) ($data['is_public'] ?? $data['kind'] === OpportunityFile::KIND_IMAGE), $request->file('file'), $this->staff($request));

        return ApiResponse::success($request, ['file' => [
            'id' => $file->id,
            'kind' => $file->kind,
            'is_public' => $file->is_public,
            'url' => route('api.v1.admin.investments.opportunities.files.show', ['opportunity' => $opportunity->id, 'file' => $file->id]),
        ]], 201);
    }

    public function removeFile(Request $request, Opportunity $opportunity, string $file): JsonResponse
    {
        $this->assertInside($opportunity);
        $this->opportunities->removeFile($opportunity, $file, $this->staff($request));

        return ApiResponse::success($request, ['removed' => true]);
    }

    public function publish(Request $request, Opportunity $opportunity): JsonResponse
    {
        return $this->respond($request, $this->opportunities->publishAsInside($opportunity, $this->staff($request))->refresh());
    }

    private function assertInside(Opportunity $opportunity): void
    {
        if ($opportunity->publisher_type !== Opportunity::PUBLISHER_INSIDE) {
            throw InvestmentException::notPublishableAsInside();
        }
    }

    private function respond(Request $request, Opportunity $opportunity, int $status = 200): JsonResponse
    {
        return ApiResponse::success($request, ['opportunity' => OpportunityResource::for($opportunity, ProjectResource::AUDIENCE_STAFF)->resolve($request)], $status);
    }
}
