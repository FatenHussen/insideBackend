<?php

namespace Modules\Brokerage\Http\Controllers\Api\V1;

use App\Shared\Contracts\AuditRecorder;
use App\Shared\Http\ApiResponse;
use App\Shared\Http\PageSize;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\Brokerage\Application\Services\BrokerageTermsService;
use Modules\Brokerage\Http\Requests\BrokerageTermsVersionRequest;
use Modules\Brokerage\Http\Resources\BrokerageConsentResource;
use Modules\Brokerage\Http\Resources\BrokerageTermsVersionResource;
use Modules\Brokerage\Infrastructure\Persistence\Models\BrokerageConsent;
use Modules\Brokerage\Infrastructure\Persistence\Models\BrokerageTermsVersion;
use Modules\Identity\Infrastructure\Persistence\Models\StaffUser;
use Modules\Identity\Infrastructure\Persistence\Models\User;

final class BrokerageTermsController extends Controller
{
    public function __construct(private BrokerageTermsService $terms, private AuditRecorder $audit) {}

    /** The published terms text, readable without authentication before consent. */
    public function publicCurrent(Request $request): JsonResponse
    {
        $current = $this->terms->currentPublished();
        abort_if($current === null, 404);

        return ApiResponse::success($request, ['terms_version' => (new BrokerageTermsVersionResource($current))->resolve($request)]);
    }

    public function adminIndex(Request $request): JsonResponse
    {
        $versions = BrokerageTermsVersion::query()
            ->withCount('consents')
            ->orderByDesc('version_number')
            ->paginate(PageSize::from($request, 25));

        return ApiResponse::success($request, ['items' => BrokerageTermsVersionResource::collection($versions)->toResponse($request)->getData(true)]);
    }

    public function adminShow(Request $request, BrokerageTermsVersion $version): JsonResponse
    {
        $version->loadCount('consents');

        return ApiResponse::success($request, ['terms_version' => (new BrokerageTermsVersionResource($version))->resolve($request)]);
    }

    public function store(BrokerageTermsVersionRequest $request): JsonResponse
    {
        $staff = $this->staff($request);
        /** @var array{title_ar: string, title_en: string, body_ar: string, body_en: string} $attributes */
        $attributes = $request->validated();
        $version = $this->terms->draft($attributes, (string) $staff->id);
        $this->audit->record('brokerage_terms.drafted', $staff, 'brokerage_terms_version', (string) $version->id, ['version_number' => $version->version_number]);

        return ApiResponse::success($request, ['terms_version' => (new BrokerageTermsVersionResource($version))->resolve($request)], 201);
    }

    public function update(BrokerageTermsVersionRequest $request, BrokerageTermsVersion $version): JsonResponse
    {
        $staff = $this->staff($request);
        /** @var array<string, string> $attributes */
        $attributes = $request->validated();
        $updated = $this->terms->updateDraft($version, $attributes);
        $this->audit->record('brokerage_terms.updated', $staff, 'brokerage_terms_version', (string) $updated->id, ['version_number' => $updated->version_number]);

        return ApiResponse::success($request, ['terms_version' => (new BrokerageTermsVersionResource($updated))->resolve($request)]);
    }

    public function publish(Request $request, BrokerageTermsVersion $version): JsonResponse
    {
        $staff = $this->staff($request);
        $published = $this->terms->publish($version, (string) $staff->id);
        $this->audit->record('brokerage_terms.published', $staff, 'brokerage_terms_version', (string) $published->id, ['version_number' => $published->version_number]);

        return ApiResponse::success($request, ['terms_version' => (new BrokerageTermsVersionResource($published))->resolve($request)]);
    }

    public function destroy(Request $request, BrokerageTermsVersion $version): JsonResponse
    {
        $staff = $this->staff($request);
        $versionNumber = $version->version_number;
        $this->terms->deleteDraft($version);
        $this->audit->record('brokerage_terms.draft_deleted', $staff, 'brokerage_terms_version', (string) $version->id, ['version_number' => $versionNumber]);

        return ApiResponse::success($request, ['deleted' => true]);
    }

    /** Who accepted a version and when (FR-ADM-11). */
    public function consents(Request $request, BrokerageTermsVersion $version): JsonResponse
    {
        $consents = BrokerageConsent::query()
            ->where('terms_version_id', $version->id)
            ->orderByDesc('accepted_at')
            ->paginate(PageSize::from($request, 50));

        // The register is the authorized staff view, so it carries the
        // accepting user and the recorded acceptance evidence.
        $consents->setCollection($consents->getCollection()->map(
            fn (BrokerageConsent $consent): array => (new BrokerageConsentResource($consent))->withStaffEvidence()->resolve($request)
        ));

        return ApiResponse::success($request, ['items' => $consents]);
    }

    /** The owner accepts the published version (UC-17). Repeat calls are idempotent. */
    public function accept(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        $current = $this->terms->currentPublished();
        if ($current === null) {
            return ApiResponse::error($request, 'TERMS_VERSION_NOT_PUBLISHED', 'No brokerage terms version is currently published.', 409);
        }

        $consent = $this->terms->recordConsent($current, (string) $user->id, $request->ip(), $request->userAgent());
        $this->audit->record('brokerage_terms.accepted', $user, 'brokerage_terms_version', (string) $current->id, ['version_number' => $current->version_number]);

        return ApiResponse::success($request, ['consent' => (new BrokerageConsentResource($consent))->resolve($request)], 201);
    }

    /** The owner's own consent state against the published version. */
    public function myConsent(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        $current = $this->terms->currentPublished();
        $consent = $current === null ? null : $this->terms->consentFor($current, (string) $user->id);

        return ApiResponse::success($request, [
            'requires_acceptance' => $current !== null && $consent === null,
            'current_version_number' => $current?->version_number,
            'consent' => $consent === null ? null : (new BrokerageConsentResource($consent))->resolve($request),
        ]);
    }

    private function staff(Request $request): StaffUser
    {
        $staff = $request->user('staff');
        abort_unless($staff instanceof StaffUser, 401);

        return $staff;
    }
}
