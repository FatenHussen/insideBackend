<?php

namespace Modules\Organizations\Http\Controllers\Api\V1;

use App\Shared\Contracts\AuditRecorder;
use App\Shared\Contracts\OrganizationSuspensionParticipant;
use App\Shared\Http\ApiResponse;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Modules\Identity\Infrastructure\Integrations\RegionDirectory;
use Modules\Identity\Infrastructure\Persistence\Models\StaffUser;
use Modules\Organizations\Domain\Exceptions\OrganizationException;
use Modules\Organizations\Http\Resources\OrganizationDocumentResource;
use Modules\Organizations\Http\Resources\StaffOrganizationResource;
use Modules\Organizations\Http\Resources\VerificationRequestResource;
use Modules\Organizations\Infrastructure\Persistence\Models\Organization;
use Modules\Organizations\Infrastructure\Persistence\Models\OrganizationDocument;
use Modules\Organizations\Infrastructure\Persistence\Models\VerificationRequest;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Staff office administration: the filtered office list and office page that
 * admin, support and sales read, the office logo and cover behind the staff
 * token, the verification queue and request detail reviewers work from, and
 * office account suspension under organizations.manage.
 */
final class StaffOrganizationController extends Controller
{
    private const VERIFICATION_STATUSES = ['draft', 'pending', 'verified', 'rejected', 'changes_requested'];

    public function __construct(private AuditRecorder $audit, private RegionDirectory $regions) {}

    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'search' => ['sometimes', 'string', 'min:2', 'max:100'],
            'verification_status' => ['sometimes', Rule::in(self::VERIFICATION_STATUSES)],
            'account_status' => ['sometimes', Rule::in(['active', 'suspended'])],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ]);
        $query = Organization::query()->latest('created_at')->orderByDesc('id');

        foreach (['verification_status', 'account_status'] as $column) {
            if (isset($filters[$column])) {
                $query->where($column, $filters[$column]);
            }
        }

        if (isset($filters['search'])) {
            $query->where('commercial_name', 'like', '%'.addcslashes($filters['search'], '%_\\').'%');
        }

        $page = $query->paginate((int) ($filters['per_page'] ?? 20));
        /** One lookup for the page's areas; each row then reads the request-scoped directory. */
        $this->regions->summaries(collect($page->items())->pluck('region_id'));

        return ApiResponse::success($request, [
            'items' => StaffOrganizationResource::collection($page->items())->resolve($request),
            'pagination' => $this->pagination($page),
        ]);
    }

    /**
     * Office page: profile, evidence metadata and the full verification
     * history. Evidence files themselves stay behind the logged document route.
     */
    public function show(Request $request, Organization $organization): JsonResponse
    {
        $verifications = VerificationRequest::query()->where('organization_id', $organization->id)
            ->orderByDesc('submission_version')->get();
        $decisions = DB::table('organization_verification_decisions')
            ->whereIn('verification_request_id', $verifications->pluck('id'))->get()->keyBy('verification_request_id');

        return ApiResponse::success($request, [
            'organization' => (new StaffOrganizationResource($organization))->resolve($request),
            'capabilities' => DB::table('organization_capabilities')->where('organization_id', $organization->id)
                ->orderBy('type')->get(['type', 'status'])->all(),
            'documents' => $this->documents(OrganizationDocument::query()->where('organization_id', $organization->id)
                ->orderBy('document_type')->orderByDesc('version')->get()),
            'verifications' => $verifications->map(fn (VerificationRequest $verification): array => [
                ...(new VerificationRequestResource($verification))->resolve($request),
                ...VerificationRequestResource::reviewState($verification, $this->staff($request)),
                'decision' => VerificationRequestResource::decision($decisions->get($verification->id)),
            ])->all(),
        ]);
    }

    public function verifications(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'status' => ['sometimes', Rule::in(['pending', 'approved', 'rejected', 'changes_requested'])],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ]);
        $page = VerificationRequest::query()->where('status', $filters['status'] ?? 'pending')
            ->oldest('submitted_at')->orderBy('id')->paginate((int) ($filters['per_page'] ?? 20));
        $organizations = Organization::query()->whereIn('id', collect($page->items())->pluck('organization_id'))->get()->keyBy('id');

        return ApiResponse::success($request, [
            'items' => collect($page->items())->map(fn (VerificationRequest $verification): array => [
                ...(new VerificationRequestResource($verification))->resolve($request),
                ...VerificationRequestResource::reviewState($verification, $this->staff($request)),
                'organization' => [
                    'id' => $verification->organization_id,
                    'commercial_name' => $organizations->get($verification->organization_id)?->commercial_name,
                ],
            ])->all(),
            'pagination' => $this->pagination($page),
        ]);
    }

    /**
     * The review screen: the submission together with exactly the document
     * versions it was submitted with, so a reviewer decides on what was sent.
     */
    public function verification(Request $request, VerificationRequest $verification): JsonResponse
    {
        $organization = Organization::query()->findOrFail($verification->organization_id);
        /** @var array<string, int> $versions */
        $versions = $verification->getAttribute('document_versions') ?? [];
        $decision = DB::table('organization_verification_decisions')->where('verification_request_id', $verification->id)->first();

        return ApiResponse::success($request, [
            'verification' => [
                ...(new VerificationRequestResource($verification))->resolve($request),
                ...VerificationRequestResource::reviewState($verification, $this->staff($request)),
                'decision' => VerificationRequestResource::decision($decision),
            ],
            'organization' => (new StaffOrganizationResource($organization))->resolve($request),
            'documents' => $this->documents(OrganizationDocument::query()->whereIn('id', array_keys($versions))
                ->orderBy('document_type')->get()),
        ]);
    }

    /**
     * Staff see an office's logo and cover whatever its verification or account
     * state, so a reviewer can judge the images of an office awaiting review;
     * the public image routes serve active, verified offices only.
     */
    /**
     * FR-ADM-01 AC-4: opening a pending request claims it for
     * VerificationRequest::CLAIM_MINUTES; while the claim lives another
     * reviewer sees it read-only and cannot decide it. Claiming again
     * extends the caller's own claim.
     */
    public function claimVerification(Request $request, VerificationRequest $verification): JsonResponse
    {
        $staff = $this->staff($request);

        $claimed = DB::transaction(function () use ($staff, $verification): VerificationRequest {
            $locked = VerificationRequest::query()->whereKey($verification->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== VerificationRequest::STATUS_PENDING) {
                throw OrganizationException::verificationAlreadyDecided();
            }
            if ($locked->hasLiveClaim() && $locked->locked_by !== $staff->id) {
                throw OrganizationException::verificationLocked();
            }
            $locked->forceFill(['locked_by' => $staff->id, 'locked_at' => now()])->save();

            return $locked;
        });

        return ApiResponse::success($request, ['verification' => $this->claimView($request, $claimed, $staff)]);
    }

    /** Drops the caller's claim; a claim held by someone else is left alone. */
    public function releaseVerification(Request $request, VerificationRequest $verification): JsonResponse
    {
        $staff = $this->staff($request);
        VerificationRequest::query()->whereKey($verification->id)
            ->where('status', VerificationRequest::STATUS_PENDING)
            ->where('locked_by', $staff->id)
            ->update(['locked_by' => null, 'locked_at' => null, 'updated_at' => now()]);

        return ApiResponse::success($request, ['verification' => $this->claimView($request, $verification->refresh(), $staff)]);
    }

    public function logo(Organization $organization): StreamedResponse
    {
        return $this->image($organization->logo_path);
    }

    public function cover(Organization $organization): StreamedResponse
    {
        return $this->image($organization->cover_path);
    }

    public function suspend(Request $request, Organization $organization): JsonResponse
    {
        return $this->changeAccountStatus($request, $organization, 'active', 'suspended', 'organization.suspended');
    }

    public function reactivate(Request $request, Organization $organization): JsonResponse
    {
        return $this->changeAccountStatus($request, $organization, 'suspended', 'active', 'organization.reactivated');
    }

    /**
     * A suspended office disappears from public pages and promotions and can
     * no longer change its profile or evidence; verification is kept as is.
     */
    private function changeAccountStatus(Request $request, Organization $organization, string $from, string $to, string $event): JsonResponse
    {
        $staff = $request->user('staff');
        abort_unless($staff instanceof StaffUser, 401);
        $data = $request->validate([
            'reason' => ['required', 'string', 'min:3', 'max:1000'],
            /** Shown to the office on its suspended screen; `reason` stays internal (audit only). */
            'public_reason' => [$to === 'suspended' ? 'sometimes' : 'prohibited', 'nullable', 'string', 'min:3', 'max:500'],
            'account_status' => ['prohibited'],
        ]);
        $publicReason = isset($data['public_reason']) && trim($data['public_reason']) !== '' ? trim($data['public_reason']) : null;

        $updated = DB::transaction(function () use ($staff, $organization, $from, $to, $event, $data, $publicReason): Organization {
            $locked = Organization::query()->whereKey($organization->id)->lockForUpdate()->firstOrFail();
            if ($locked->account_status !== $from) {
                throw $from === 'active' ? OrganizationException::notActive() : OrganizationException::notSuspended();
            }
            $locked->forceFill($to === 'suspended'
                ? ['account_status' => $to, 'suspended_at' => now(), 'suspension_reason' => $publicReason]
                : ['account_status' => $to, 'suspended_at' => null, 'suspension_reason' => null])->save();
            $this->audit->record($event, $staff, 'organization', $locked->id,
                ['reason' => $data['reason']], ['account_status' => $from], ['account_status' => $to]);
            // e.g. Listings hides or restores the office's listings in the same transaction.
            foreach (app()->tagged('inside.organization_suspension_participants') as $participant) {
                if ($participant instanceof OrganizationSuspensionParticipant) {
                    $to === 'suspended' ? $participant->organizationSuspended($locked->id) : $participant->organizationReactivated($locked->id);
                }
            }

            return $locked;
        });

        return ApiResponse::success($request, ['organization' => (new StaffOrganizationResource($updated))->resolve($request)]);
    }

    /** @return array<string, mixed> */
    private function claimView(Request $request, VerificationRequest $verification, StaffUser $staff): array
    {
        return [
            ...(new VerificationRequestResource($verification))->resolve($request),
            ...VerificationRequestResource::reviewState($verification, $staff),
        ];
    }

    private function staff(Request $request): StaffUser
    {
        $staff = $request->user('staff');
        abort_unless($staff instanceof StaffUser, 401);

        return $staff;
    }

    private function image(?string $path): StreamedResponse
    {
        abort_unless(is_string($path) && $path !== '' && Storage::disk('public')->exists($path), 404);

        return Storage::disk('public')->response($path, headers: ['Cache-Control' => 'no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    /**
     * @param  Collection<int, OrganizationDocument>  $documents
     * @return list<array<string, mixed>>
     */
    private function documents(Collection $documents): array
    {
        return $documents->map(fn (OrganizationDocument $document): array => (new OrganizationDocumentResource($document))->resolve())->values()->all();
    }

    /**
     * @param  LengthAwarePaginator<int, mixed>  $page
     * @return array{current_page: int, per_page: int, total: int, last_page: int}
     */
    private function pagination(LengthAwarePaginator $page): array
    {
        return ['current_page' => $page->currentPage(), 'per_page' => $page->perPage(),
            'total' => $page->total(), 'last_page' => $page->lastPage()];
    }
}
