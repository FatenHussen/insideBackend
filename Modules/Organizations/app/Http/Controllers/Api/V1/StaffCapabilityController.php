<?php

namespace Modules\Organizations\Http\Controllers\Api\V1;

use App\Shared\Contracts\AuditRecorder;
use App\Shared\Http\ApiResponse;
use App\Shared\Http\PageSize;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Modules\Identity\Infrastructure\Persistence\Models\StaffUser;
use Modules\Organizations\Application\Services\CapabilityVerification;
use Modules\Organizations\Application\Services\DocumentRequirementRegistry;
use Modules\Organizations\Http\Resources\CapabilityDocumentResource;
use Modules\Organizations\Http\Resources\CapabilityRequestResource;
use Modules\Organizations\Http\Resources\StaffOrganizationResource;
use Modules\Organizations\Infrastructure\Persistence\Models\CapabilityDocument;
use Modules\Organizations\Infrastructure\Persistence\Models\CapabilityRequest;
use Modules\Organizations\Infrastructure\Persistence\Models\DocumentRequirement;
use Modules\Organizations\Infrastructure\Persistence\Models\Organization;
use Modules\Organizations\Infrastructure\Persistence\Models\OrganizationCapability;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * FR-INV-01 (D3) staff side: the developer/investment-company capability
 * queue and decisions (organizations.capabilities.review), the logged
 * evidence route, and the per-type document requirement list (AC-2), which
 * only organizations.manage may change.
 */
final class StaffCapabilityController extends Controller
{
    public function __construct(private CapabilityVerification $capabilities, private AuditRecorder $audit, private DocumentRequirementRegistry $requirements) {}

    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'status' => ['sometimes', Rule::in([CapabilityRequest::STATUS_PENDING, CapabilityRequest::DECISION_APPROVED, CapabilityRequest::DECISION_REJECTED, CapabilityRequest::DECISION_CHANGES_REQUESTED])],
            'type' => ['sometimes', Rule::in(OrganizationCapability::VERIFIABLE_TYPES)],
            'page' => ['sometimes', 'integer', 'min:1'],
        ]);
        $page = CapabilityRequest::query()->where('status', $filters['status'] ?? CapabilityRequest::STATUS_PENDING)
            ->when(isset($filters['type']), fn ($query) => $query->where('capability_type', $filters['type']))
            ->oldest('submitted_at')->orderBy('id')->paginate(PageSize::from($request, 20));
        $organizations = Organization::query()->whereIn('id', $page->getCollection()->pluck('organization_id'))->get()->keyBy('id');

        return ApiResponse::success($request, [
            'items' => $page->getCollection()->map(fn (CapabilityRequest $item): array => [
                ...(new CapabilityRequestResource($item))->resolve($request),
                'organization' => ['id' => $item->organization_id, 'commercial_name' => $organizations->get($item->organization_id)?->commercial_name],
            ])->values()->all(),
            'pagination' => ['current_page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'last_page' => $page->lastPage()],
        ]);
    }

    /** The submission with exactly the document versions it was submitted with. */
    public function show(Request $request, CapabilityRequest $capabilityRequest): JsonResponse
    {
        $organization = Organization::query()->findOrFail($capabilityRequest->organization_id);

        return ApiResponse::success($request, [
            'request' => (new CapabilityRequestResource($capabilityRequest))->resolve($request),
            'organization' => (new StaffOrganizationResource($organization))->resolve($request),
            'capabilities' => OrganizationCapability::query()->where('organization_id', $organization->id)->orderBy('type')
                ->get(['type', 'status'])->map(fn (OrganizationCapability $capability): array => ['type' => $capability->type, 'status' => $capability->status])->all(),
            'documents' => CapabilityDocumentResource::collection(CapabilityDocument::query()
                ->whereIn('id', array_keys($capabilityRequest->document_versions))->orderBy('document_type')->get())->resolve($request),
        ]);
    }

    public function decide(Request $request, CapabilityRequest $capabilityRequest): JsonResponse
    {
        $staff = $this->staff($request);
        $data = $request->validate([
            'decision' => ['required', Rule::in([CapabilityRequest::DECISION_APPROVED, CapabilityRequest::DECISION_REJECTED, CapabilityRequest::DECISION_CHANGES_REQUESTED])],
            'reason' => [Rule::requiredIf($request->input('decision') !== CapabilityRequest::DECISION_APPROVED), 'nullable', 'string', 'min:3', 'max:2000'],
        ]);

        $decided = $this->capabilities->decide($staff, $capabilityRequest, $data['decision'], $data['reason'] ?? null);

        return ApiResponse::success($request, ['request' => (new CapabilityRequestResource($decided))->resolve($request)]);
    }

    /**
     * BR-34: every staff access to evidence is written to the access log. A
     * file missing from storage was never read, so it is not logged.
     */
    public function document(Request $request, CapabilityDocument $capabilityDocument): StreamedResponse
    {
        $staff = $this->staff($request);
        abort_unless(Storage::disk($capabilityDocument->disk)->exists($capabilityDocument->path), 404);

        DB::table('sensitive_access_logs')->insert([
            'id' => (string) Str::uuid(), 'actor_type' => $staff->getMorphClass(), 'actor_id' => $staff->id,
            'target_type' => 'organization_capability_document', 'target_id' => $capabilityDocument->id, 'field' => 'file',
            'purpose' => 'organization capability review', 'request_id' => ApiResponse::requestId($request), 'metadata' => '{}', 'occurred_at' => now(),
        ]);
        $this->audit->record('organization.capability_document_accessed', $staff, 'organization_capability_document', $capabilityDocument->id);

        return Storage::disk($capabilityDocument->disk)->response($capabilityDocument->path, $capabilityDocument->original_name, ['Cache-Control' => 'no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function requirements(Request $request): JsonResponse
    {
        $filters = $request->validate(['organization_type' => ['sometimes', Rule::in(OrganizationCapability::VERIFIABLE_TYPES)]]);

        return ApiResponse::success($request, ['items' => $this->requirements->list(OrganizationCapability::VERIFIABLE_TYPES, $filters['organization_type'] ?? null)]);
    }

    public function storeRequirement(Request $request): JsonResponse
    {
        $staff = $this->staff($request);
        /** @var array{organization_type: string, code: string, name_ar: string, name_en: string, is_required?: bool, display_order?: int} $data */
        $data = $request->validate($this->requirements->creationRules(OrganizationCapability::VERIFIABLE_TYPES));
        $requirement = $this->requirements->create($staff, $data);

        return ApiResponse::success($request, ['requirement' => $this->requirements->payload($requirement)], 201);
    }

    /** Code and type are immutable so submitted evidence keeps its meaning. */
    public function updateRequirement(Request $request, DocumentRequirement $requirement): JsonResponse
    {
        abort_unless(in_array($requirement->organization_type, OrganizationCapability::VERIFIABLE_TYPES, true), 404);
        $staff = $this->staff($request);
        $requirement = $this->requirements->update($staff, $requirement, $request->validate($this->requirements->updateRules()));

        return ApiResponse::success($request, ['requirement' => $this->requirements->payload($requirement)]);
    }

    private function staff(Request $request): StaffUser
    {
        $staff = $request->user('staff');
        abort_unless($staff instanceof StaffUser, 401);

        return $staff;
    }
}
