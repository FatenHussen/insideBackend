<?php

namespace Modules\Organizations\Http\Controllers\Api\V1;

use App\Shared\Contracts\AuditRecorder;
use App\Shared\Http\ApiResponse;
use App\Shared\Http\PageSize;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Modules\Identity\Infrastructure\Persistence\Models\StaffUser;
use Modules\Organizations\Application\Services\CapabilityVerification;
use Modules\Organizations\Domain\Exceptions\CapabilityException;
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
    public function __construct(private CapabilityVerification $capabilities, private AuditRecorder $audit) {}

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
        $items = DocumentRequirement::query()->whereIn('organization_type', OrganizationCapability::VERIFIABLE_TYPES)
            ->when(isset($filters['organization_type']), fn ($query) => $query->where('organization_type', $filters['organization_type']))
            ->orderBy('organization_type')->orderBy('code')->get();

        return ApiResponse::success($request, ['items' => $items->map(fn (DocumentRequirement $requirement): array => $this->requirementPayload($requirement))->values()->all()]);
    }

    public function storeRequirement(Request $request): JsonResponse
    {
        $staff = $this->staff($request);
        $data = $request->validate([
            'organization_type' => ['required', Rule::in(OrganizationCapability::VERIFIABLE_TYPES)],
            'code' => ['required', 'string', 'max:80', 'regex:/^[a-z0-9_-]+$/'],
            'name_ar' => ['required', 'string', 'max:160'],
            'name_en' => ['required', 'string', 'max:160'],
            'is_required' => ['sometimes', 'boolean'],
        ]);

        try {
            $requirement = DocumentRequirement::query()->create($data + ['is_required' => true, 'is_active' => true]);
        } catch (UniqueConstraintViolationException) {
            throw CapabilityException::requirementExists();
        }
        $this->audit->record('organization.document_requirement_created', $staff, 'organization_document_requirement', $requirement->id, [], [], $this->requirementPayload($requirement));

        return ApiResponse::success($request, ['requirement' => $this->requirementPayload($requirement)], 201);
    }

    /** Code and type are immutable so submitted evidence keeps its meaning. */
    public function updateRequirement(Request $request, DocumentRequirement $requirement): JsonResponse
    {
        abort_unless(in_array($requirement->organization_type, OrganizationCapability::VERIFIABLE_TYPES, true), 404);
        $staff = $this->staff($request);
        $data = $request->validate([
            'name_ar' => ['sometimes', 'string', 'max:160'],
            'name_en' => ['sometimes', 'string', 'max:160'],
            'is_required' => ['sometimes', 'boolean'],
            'is_active' => ['sometimes', 'boolean'],
            'code' => ['prohibited'],
            'organization_type' => ['prohibited'],
        ]);

        $before = $this->requirementPayload($requirement);
        $requirement->fill($data)->save();
        $this->audit->record('organization.document_requirement_updated', $staff, 'organization_document_requirement', $requirement->id, [], $before, $this->requirementPayload($requirement));

        return ApiResponse::success($request, ['requirement' => $this->requirementPayload($requirement)]);
    }

    /** @return array<string, mixed> */
    private function requirementPayload(DocumentRequirement $requirement): array
    {
        return [
            'id' => $requirement->id,
            'organization_type' => $requirement->organization_type,
            'code' => $requirement->code,
            'name' => ['ar' => $requirement->name_ar, 'en' => $requirement->name_en],
            'is_required' => $requirement->is_required,
            'is_active' => $requirement->is_active,
        ];
    }

    private function staff(Request $request): StaffUser
    {
        $staff = $request->user('staff');
        abort_unless($staff instanceof StaffUser, 401);

        return $staff;
    }
}
