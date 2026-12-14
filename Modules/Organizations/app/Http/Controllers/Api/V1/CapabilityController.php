<?php

namespace Modules\Organizations\Http\Controllers\Api\V1;

use App\Shared\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;
use Modules\Identity\Infrastructure\Persistence\Models\User;
use Modules\Organizations\Application\Services\CapabilityVerification;
use Modules\Organizations\Http\Resources\CapabilityDocumentResource;
use Modules\Organizations\Http\Resources\CapabilityRequestResource;
use Modules\Organizations\Infrastructure\Persistence\Models\CapabilityDocument;
use Modules\Organizations\Infrastructure\Persistence\Models\CapabilityRequest;
use Modules\Organizations\Infrastructure\Persistence\Models\DocumentRequirement;
use Modules\Organizations\Infrastructure\Persistence\Models\Organization;
use Modules\Organizations\Infrastructure\Persistence\Models\OrganizationCapability;

/**
 * FR-INV-01 / UC-30 (D3): the owner requests the developer and/or
 * investment-company capability for their organization, uploads the evidence
 * required for each type, and submits each for review. Another owner's
 * organization is indistinguishable from a missing one.
 */
final class CapabilityController extends Controller
{
    public function __construct(private CapabilityVerification $capabilities) {}

    /** Each verifiable capability with its status, requirements, evidence and latest decision. */
    public function index(Request $request, Organization $organization): JsonResponse
    {
        $this->owned($request, $organization);

        return ApiResponse::success($request, ['capabilities' => array_map(
            fn (string $type): array => $this->capabilityPayload($request, $organization, $type),
            OrganizationCapability::VERIFIABLE_TYPES,
        )]);
    }

    public function store(Request $request, Organization $organization): JsonResponse
    {
        $owner = $this->owned($request, $organization);
        $data = $request->validate([
            'type' => ['required', Rule::in(OrganizationCapability::VERIFIABLE_TYPES)],
            'status' => ['prohibited'],
        ]);

        $capability = $this->capabilities->request($owner, $organization, $data['type']);

        return ApiResponse::success($request, ['capability' => $this->capabilityPayload($request, $organization, $capability->type)], $capability->wasRecentlyCreated ? 201 : 200);
    }

    public function uploadDocument(Request $request, Organization $organization, string $type): JsonResponse
    {
        $owner = $this->owned($request, $organization);
        $data = $request->validate([
            'document_type' => ['required', 'string', 'max:80', 'regex:/^[a-z0-9_-]+$/'],
            'document' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:8192'],
        ]);

        $document = $this->capabilities->uploadDocument($owner, $organization, $type, $data['document_type'], $request->file('document'));

        return ApiResponse::success($request, ['document' => (new CapabilityDocumentResource($document))->resolve($request)], 201);
    }

    public function submit(Request $request, Organization $organization, string $type): JsonResponse
    {
        $owner = $this->owned($request, $organization);
        $submitted = $this->capabilities->submit($owner, $organization, $type);

        return ApiResponse::success($request, ['request' => (new CapabilityRequestResource($submitted))->resolve($request)], 202);
    }

    /** @return array<string, mixed> */
    private function capabilityPayload(Request $request, Organization $organization, string $type): array
    {
        $capability = $this->capabilities->capability($organization->id, $type);
        $latest = CapabilityRequest::query()->where('organization_id', $organization->id)->where('capability_type', $type)
            ->orderByDesc('submission_version')->first();

        return [
            'type' => $type,
            'status' => $capability?->status ?? 'not_requested',
            'requirements' => DocumentRequirement::query()->where('organization_type', $type)->where('is_active', true)
                ->orderByDesc('is_required')->orderBy('code')->get()
                ->map(fn (DocumentRequirement $requirement): array => [
                    'code' => $requirement->code,
                    'name' => ['ar' => $requirement->name_ar, 'en' => $requirement->name_en],
                    'is_required' => $requirement->is_required,
                ])->values()->all(),
            'documents' => CapabilityDocumentResource::collection(CapabilityDocument::query()->where('organization_id', $organization->id)
                ->where('capability_type', $type)->whereNull('replaced_at')->orderBy('document_type')->get())->resolve($request),
            'latest_request' => $latest === null ? null : (new CapabilityRequestResource($latest))->resolve($request),
        ];
    }

    private function owned(Request $request, Organization $organization): User
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->status === 'active', 401);
        abort_unless($organization->owner_user_id === $user->id, 404);

        return $user;
    }
}
