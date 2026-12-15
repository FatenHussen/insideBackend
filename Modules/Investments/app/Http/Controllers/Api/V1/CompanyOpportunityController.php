<?php

namespace Modules\Investments\Http\Controllers\Api\V1;

use App\Shared\Http\ApiResponse;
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
use Modules\Organizations\Application\Services\CapabilityVerification;
use Modules\Organizations\Infrastructure\Persistence\Models\Organization;
use Modules\Organizations\Infrastructure\Persistence\Models\OrganizationCapability;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * FR-INV-04 / UC-33: an investment company with an active capability manages
 * its deals and collective funds. There is deliberately no route that lists
 * interested persons for a company: registrations reach INSIDE only
 * (FR-INV-04 AC-3, INS-ROL-105).
 */
final class CompanyOpportunityController extends Controller
{
    use ResolvesInvestmentActors;

    public function __construct(private OpportunityPublishing $opportunities, private CapabilityVerification $capabilities) {}

    public function index(Request $request): JsonResponse
    {
        $organization = $this->company($request);
        $page = Opportunity::query()->where('company_organization_id', $organization->id)->latest('updated_at')->orderBy('id')->paginate(20);

        return ApiResponse::success($request, [
            'items' => $page->getCollection()->map(fn (Opportunity $opportunity): array => OpportunityResource::for($opportunity, ProjectResource::AUDIENCE_PUBLISHER)->resolve($request))->values()->all(),
            'pagination' => $this->pagination($page),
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
        return $this->capabilities->activeOrganizationFor($this->customer($request)->id, OrganizationCapability::TYPE_INVESTMENT_COMPANY)
            ?? throw InvestmentException::capabilityNotActive(OrganizationCapability::TYPE_INVESTMENT_COMPANY);
    }
}
