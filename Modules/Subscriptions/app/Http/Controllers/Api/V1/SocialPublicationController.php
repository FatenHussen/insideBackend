<?php

namespace Modules\Subscriptions\Http\Controllers\Api\V1;

use App\Shared\Contracts\AuditRecorder;
use App\Shared\Http\ApiResponse;
use App\Shared\Http\PageSize;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;
use Modules\Identity\Infrastructure\Persistence\Models\StaffUser;
use Modules\Identity\Infrastructure\Persistence\Models\User;
use Modules\Organizations\Infrastructure\Persistence\Models\Organization;
use Modules\Subscriptions\Application\Services\SocialPublicationService;
use Modules\Subscriptions\Domain\Contracts\OfficeListingDirectory;
use Modules\Subscriptions\Infrastructure\Persistence\Models\SocialPublicationRequest;

/**
 * D2 — FR-OFC-08 (office selection, UC-27) and the support queue of
 * FR-ADM-13 (UC-50). Gated by `feature:social_publication`.
 */
final class SocialPublicationController extends Controller
{
    public function __construct(private SocialPublicationService $publications, private AuditRecorder $audit, private OfficeListingDirectory $listings) {}

    /** UC-27 step 1: this month's remaining quota and the office's requests. */
    public function mine(Request $request): JsonResponse
    {
        $organization = $this->ownedOffice($request);
        $items = SocialPublicationRequest::query()->where('organization_id', $organization->id)
            ->latest('created_at')->orderBy('id')->limit(100)->get();

        return ApiResponse::success($request, [
            'quota' => $this->publications->quotaFor($organization),
            'items' => $this->present($items->all()),
        ]);
    }

    /** UC-27 steps 2–4. */
    public function store(Request $request): JsonResponse
    {
        $user = $this->customer($request);
        $organization = $this->ownedOffice($request);
        $data = $request->validate([
            'listing_ids' => ['required', 'array', 'min:1', 'max:50'],
            'listing_ids.*' => ['uuid', 'distinct'],
        ]);

        $created = $this->publications->request($organization, $user->id, array_values($data['listing_ids']));
        $this->audit->record('social_publication.requested', $user, 'organization', $organization->id, ['count' => count($created)]);

        return ApiResponse::success($request, [
            'quota' => $this->publications->quotaFor($organization),
            'items' => $this->present($created),
        ], 201);
    }

    public function cancel(Request $request, string $publication): JsonResponse
    {
        $organization = $this->ownedOffice($request);
        $record = SocialPublicationRequest::query()->where('organization_id', $organization->id)->find($publication);
        abort_if($record === null, 404);

        return ApiResponse::success($request, ['item' => $this->present([$this->publications->cancel($record)])[0]]);
    }

    /** FR-ADM-13 AC-1: search by office, date and status. */
    public function adminIndex(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'status' => ['sometimes', Rule::in(['new', 'scheduled', 'published', 'cancelled'])],
            'organization_id' => ['sometimes', 'uuid'],
            'from' => ['sometimes', 'date'],
            'to' => ['sometimes', 'date', 'after_or_equal:from'],
        ]);
        $page = SocialPublicationRequest::query()
            ->when(isset($filters['status']), fn ($query) => $query->where('status', $filters['status']))
            ->when(isset($filters['organization_id']), fn ($query) => $query->where('organization_id', $filters['organization_id']))
            ->when(isset($filters['from']), fn ($query) => $query->where('created_at', '>=', CarbonImmutable::parse($filters['from'])->startOfDay()))
            ->when(isset($filters['to']), fn ($query) => $query->where('created_at', '<=', CarbonImmutable::parse($filters['to'])->endOfDay()))
            ->orderBy('created_at')->orderBy('id')->paginate(PageSize::from($request, 25));

        return ApiResponse::success($request, [
            'items' => $this->present($page->getCollection()->all(), staff: true),
            'pagination' => ['current_page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'last_page' => $page->lastPage()],
        ]);
    }

    public function schedule(Request $request, SocialPublicationRequest $publication): JsonResponse
    {
        $staff = $this->staff($request);
        $data = $request->validate(['scheduled_for' => ['required', 'date', 'after:now'], 'note' => ['nullable', 'string', 'max:1000']]);
        $updated = $this->publications->schedule($publication, $staff->id, CarbonImmutable::parse($data['scheduled_for']), $data['note'] ?? null);
        $this->audit->record('social_publication.scheduled', $staff, 'social_publication_request', $updated->id, ['scheduled_for' => $updated->scheduled_for?->toISOString()]);

        return ApiResponse::success($request, ['item' => $this->present([$updated], staff: true)[0]]);
    }

    public function publish(Request $request, SocialPublicationRequest $publication): JsonResponse
    {
        $staff = $this->staff($request);
        $data = $request->validate(['post_url' => ['required', 'string', 'max:500', 'url:https']]);
        $updated = $this->publications->publish($publication, $staff->id, $data['post_url']);
        $this->audit->record('social_publication.published', $staff, 'social_publication_request', $updated->id, ['post_url' => $updated->post_url]);

        return ApiResponse::success($request, ['item' => $this->present([$updated], staff: true)[0]]);
    }

    /**
     * The rows with the listing each one is for (Figma 1:14471 names it), read
     * in one query.
     *
     * @param  array<int, SocialPublicationRequest>  $items
     * @return list<array<string, mixed>>
     */
    private function present(array $items, bool $staff = false): array
    {
        $listings = $this->listings->summaries(array_values(array_unique(array_map(fn (SocialPublicationRequest $item): string => $item->listing_id, $items))));

        return array_values(array_map(fn (SocialPublicationRequest $item): array => $staff
            ? $this->staffPayload($item, $listings[$item->listing_id] ?? null)
            : $this->payload($item, $listings[$item->listing_id] ?? null), $items));
    }

    /**
     * @param  array{id: string, reference: string|null, title_ar: string|null, title_en: string|null}|null  $listing
     * @return array<string, mixed>
     */
    private function payload(SocialPublicationRequest $item, ?array $listing): array
    {
        return [
            'id' => $item->id,
            'reference' => $item->reference,
            'listing_id' => $item->listing_id,
            'listing' => $listing,
            'status' => $item->status,
            'period_start' => $item->period_start->toISOString(),
            'scheduled_for' => $item->scheduled_for?->toISOString(),
            'post_url' => $item->post_url,
            'published_at' => $item->published_at?->toISOString(),
            'created_at' => $item->created_at->toISOString(),
        ];
    }

    /**
     * The staff view adds the office, the handling employee and the internal
     * scheduling note, none of which is shown to the office.
     *
     * @param  array{id: string, reference: string|null, title_ar: string|null, title_en: string|null}|null  $listing
     * @return array<string, mixed>
     */
    private function staffPayload(SocialPublicationRequest $item, ?array $listing): array
    {
        return $this->payload($item, $listing) + [
            'organization_id' => $item->organization_id,
            'handled_by' => $item->handled_by,
            'staff_note' => $item->staff_note,
        ];
    }

    private function ownedOffice(Request $request): Organization
    {
        $organization = Organization::query()->where('owner_user_id', $this->customer($request)->id)
            ->where('verification_status', 'verified')->where('account_status', 'active')->first();
        abort_if($organization === null, 404);

        return $organization;
    }

    private function customer(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->status === 'active', 401);

        return $user;
    }

    private function staff(Request $request): StaffUser
    {
        $staff = $request->user('staff');
        abort_unless($staff instanceof StaffUser, 401);

        return $staff;
    }
}
