<?php

namespace Modules\Listings\Http\Controllers\Api\V1;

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
use Modules\Listings\Application\Services\ListingPublishing;
use Modules\Listings\Application\Services\ListingReviewOutcomes;
use Modules\Listings\Application\Services\ListingSettings;
use Modules\Listings\Application\Services\ListingVisibility;
use Modules\Listings\Domain\Exceptions\ListingException;
use Modules\Listings\Http\Resources\StaffListingResource;
use Modules\Listings\Infrastructure\Persistence\Models\Listing;
use Modules\Listings\Infrastructure\Persistence\Models\ListingContactTask;
use Modules\Listings\Infrastructure\Persistence\Models\ListingImage;
use Modules\Organizations\Infrastructure\Persistence\Models\Organization;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Staff listing administration: search, detail, moderation hide, original
 * images (FR-LST-02 AC-1), transfer to an office (FR-LST-08 AC-3), owner
 * contact tasks (FR-LST-06 AC-3) and listing settings.
 */
final class StaffListingController extends Controller
{
    public function __construct(
        private ListingReviewOutcomes $outcomes,
        private ListingVisibility $visibility,
        private ListingSettings $settings,
        private ListingPublishing $publishing,
        private AuditRecorder $audit,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'status' => ['sometimes', Rule::in([Listing::STATUS_DRAFT, Listing::STATUS_PENDING_REVIEW, Listing::STATUS_PUBLISHED, Listing::STATUS_REJECTED, Listing::STATUS_CHANGES_REQUESTED])],
            'publisher_type' => ['sometimes', Rule::in([Listing::PUBLISHER_OWNER, Listing::PUBLISHER_OFFICE])],
            'owner_user_id' => ['sometimes', 'uuid'],
            'organization_id' => ['sometimes', 'uuid'],
            'visibility' => ['sometimes', Rule::in(['public', 'hidden', 'archived'])],
            'reference' => ['sometimes', 'string', 'max:32'],
            'search' => ['sometimes', 'string', 'min:2', 'max:100'],
            'created_by_staff' => ['sometimes', 'boolean'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ]);

        $query = Listing::query()->latest('updated_at')->orderBy('id');
        foreach (['status', 'publisher_type', 'owner_user_id', 'organization_id'] as $column) {
            if (isset($filters[$column])) {
                $query->where($column, $filters[$column]);
            }
        }
        if (isset($filters['created_by_staff'])) {
            $filters['created_by_staff'] ? $query->whereNotNull('created_by_staff_id') : $query->whereNull('created_by_staff_id');
        }
        if (isset($filters['reference'])) {
            $query->withReference($filters['reference']);
        }
        if (isset($filters['search'])) {
            $term = '%'.addcslashes($filters['search'], '%_\\').'%';
            $query->where(fn ($match) => $match->where('reference', 'like', $term)->orWhere('legacy_reference', 'like', $term)
                ->orWhere('title_ar', 'like', $term)->orWhere('title_en', 'like', $term));
        }
        match ($filters['visibility'] ?? null) {
            'public' => $query->publiclyVisible(),
            'hidden' => $query->whereNotNull('hidden_at')->whereNull('archived_at'),
            'archived' => $query->whereNotNull('archived_at'),
            default => null,
        };

        $page = $query->paginate(PageSize::from($request, 25));

        return ApiResponse::success($request, [
            'items' => StaffListingResource::collection($page->getCollection())->resolve($request),
            'pagination' => ['current_page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'last_page' => $page->lastPage()],
        ]);
    }

    public function show(Request $request, Listing $listing): JsonResponse
    {
        return ApiResponse::success($request, ['listing' => (new StaffListingResource($listing))->withDetail()->resolve($request)]);
    }

    /** The unwatermarked original, kept for the team (FR-LST-02 AC-1); access is logged. */
    public function originalImage(Request $request, Listing $listing, string $image): StreamedResponse
    {
        $staff = $this->staff($request);
        $file = ListingImage::query()->where('listing_id', $listing->id)->whereKey($image)->firstOrFail();
        abort_unless(Storage::disk($file->disk)->exists($file->path), 404);

        DB::table('sensitive_access_logs')->insert([
            'id' => (string) Str::uuid(), 'actor_type' => $staff->getMorphClass(), 'actor_id' => $staff->id,
            'target_type' => 'listing_image', 'target_id' => $file->id, 'field' => 'original',
            'purpose' => 'listing review', 'request_id' => ApiResponse::requestId($request), 'metadata' => '{}', 'occurred_at' => now(),
        ]);
        $this->audit->record('listing.original_image_accessed', $staff, 'listing_image', $file->id, ['listing_id' => $listing->id]);

        return Storage::disk($file->disk)->response($file->path, null, ['Cache-Control' => 'no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function hide(Request $request, Listing $listing): JsonResponse
    {
        $staff = $this->staff($request);
        $data = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:500']]);
        $changed = $this->outcomes->hideForModeration($listing->id);
        $this->audit->record('listing.hidden_by_staff', $staff, 'listing', $listing->id, ['reason' => $data['reason'], 'changed' => $changed]);

        return ApiResponse::success($request, ['listing' => (new StaffListingResource($listing->refresh()))->resolve($request)]);
    }

    public function unhide(Request $request, Listing $listing): JsonResponse
    {
        $staff = $this->staff($request);
        $data = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:500']]);
        $changed = $this->outcomes->restoreFromModeration($listing->id);
        $this->audit->record('listing.unhidden_by_staff', $staff, 'listing', $listing->id, ['reason' => $data['reason'], 'changed' => $changed]);

        return ApiResponse::success($request, ['listing' => (new StaffListingResource($listing->refresh()))->resolve($request)]);
    }

    /**
     * FR-LST-08 AC-3: after an owner's office is verified, the team decides
     * which of the owner's existing listings move to the office. Nothing is
     * deleted; moved listings then follow the office package rules.
     */
    public function transferToOffice(Request $request): JsonResponse
    {
        $staff = $this->staff($request);
        $data = $request->validate([
            'organization_id' => ['required', 'uuid'],
            'listing_ids' => ['required', 'array', 'min:1', 'max:100'],
            'listing_ids.*' => ['uuid', 'distinct'],
            'reason' => ['required', 'string', 'min:3', 'max:500'],
        ]);

        $moved = DB::transaction(function () use ($data): array {
            $organization = Organization::query()->whereKey($data['organization_id'])->lockForUpdate()->firstOrFail();
            if ($organization->verification_status !== 'verified' || $organization->account_status !== 'active') {
                throw ListingException::officeNotEntitled();
            }
            $listings = Listing::query()->whereIn('id', $data['listing_ids'])->lockForUpdate()->get();
            if ($listings->count() !== count($data['listing_ids'])
                || $listings->contains(fn (Listing $listing): bool => $listing->owner_user_id !== $organization->owner_user_id || $listing->publisher_type !== Listing::PUBLISHER_OWNER)) {
                throw ListingException::invalidTransition();
            }
            foreach ($listings as $listing) {
                $listing->forceFill(['publisher_type' => Listing::PUBLISHER_OFFICE, 'organization_id' => $organization->id])->save();
            }

            return $listings->pluck('id')->all();
        });

        // Moved listings immediately follow the office's package visibility.
        $this->visibility->syncSubscriptionVisibility();
        $this->audit->record('listing.transferred_to_office', $staff, 'organization', $data['organization_id'], ['listing_ids' => $moved, 'reason' => $data['reason']]);

        return ApiResponse::success($request, ['transferred' => $moved]);
    }

    public function settings(Request $request): JsonResponse
    {
        return ApiResponse::success($request, ['settings' => $this->settings->all()]);
    }

    public function updateSettings(Request $request): JsonResponse
    {
        $staff = $this->staff($request);
        $rules = [];
        foreach (ListingSettings::SCHEMA as $key => $definition) {
            $rules[$key] = ['sometimes', 'integer', 'between:'.$definition['min'].','.$definition['max']];
        }
        $data = $request->validate($rules);

        $change = $this->settings->update(array_map('intval', $data), $staff->id);
        $this->audit->record('listing.settings_updated', $staff, null, null, [], $change['before'], $change['after']);

        return ApiResponse::success($request, ['settings' => $change['after']]);
    }

    /** FR-LST-06 AC-3: owners who did not answer the availability question. */
    public function contactTasks(Request $request): JsonResponse
    {
        $filters = $request->validate(['status' => ['sometimes', Rule::in([ListingContactTask::STATUS_OPEN, ListingContactTask::STATUS_DONE])]]);
        $page = ListingContactTask::query()->with('listing')
            ->where('status', $filters['status'] ?? ListingContactTask::STATUS_OPEN)
            ->orderBy('created_at')->orderBy('id')->paginate(PageSize::from($request, 25));

        return ApiResponse::success($request, [
            'items' => $page->getCollection()->map(fn (ListingContactTask $task): array => [
                'id' => $task->id,
                'status' => $task->status,
                'listing' => ['id' => $task->listing_id, 'reference' => $task->listing?->reference, 'owner_user_id' => $task->listing?->owner_user_id],
                'assigned_staff_id' => $task->assigned_staff_id,
                'resolution_note' => $task->resolution_note,
                'outcome' => $task->outcome,
                'created_at' => $task->created_at->toISOString(),
                'resolved_at' => $task->resolved_at?->toISOString(),
            ])->values()->all(),
            'pagination' => ['current_page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'last_page' => $page->lastPage()],
        ]);
    }

    /**
     * FR-LST-06 AC-3: closes the call with its result. `available`, `sold`
     * and `rented` answer the availability question for the owner, so the
     * count restarts or the listing moves to the archive in the same step;
     * `no_answer` (or no outcome) only records the note.
     */
    public function resolveContactTask(Request $request, ListingContactTask $task): JsonResponse
    {
        $staff = $this->staff($request);
        $data = $request->validate([
            'note' => ['required', 'string', 'min:3', 'max:1000'],
            'outcome' => ['sometimes', 'nullable', Rule::in(ListingContactTask::OUTCOMES)],
        ]);
        $outcome = $data['outcome'] ?? null;

        $resolved = DB::transaction(function () use ($task, $staff, $data, $outcome): ListingContactTask {
            $locked = ListingContactTask::query()->whereKey($task->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== ListingContactTask::STATUS_OPEN) {
                throw ListingException::invalidTransition();
            }
            if ($outcome !== null && $outcome !== ListingContactTask::OUTCOME_NO_ANSWER) {
                $this->publishing->respondToAvailability(Listing::query()->findOrFail($locked->listing_id), $staff, $outcome);
            }
            $locked->forceFill([
                'status' => ListingContactTask::STATUS_DONE,
                'outcome' => $outcome,
                'resolution_note' => $data['note'],
                'resolved_at' => now(),
                'resolved_by' => $staff->id,
                'assigned_staff_id' => $locked->assigned_staff_id ?? $staff->id,
            ])->save();

            return $locked;
        });
        $this->audit->record('listing.contact_task_resolved', $staff, 'listing_contact_task', $resolved->id, ['outcome' => $outcome]);

        return ApiResponse::success($request, ['task' => ['id' => $resolved->id, 'status' => $resolved->status, 'outcome' => $resolved->outcome]]);
    }

    private function staff(Request $request): StaffUser
    {
        $staff = $request->user('staff');
        abort_unless($staff instanceof StaffUser, 401);

        return $staff;
    }
}
