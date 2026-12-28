<?php

namespace Modules\Listings\Http\Controllers\Api\V1;

use App\Shared\Contracts\AuditRecorder;
use App\Shared\Http\ApiResponse;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Modules\Brokerage\Application\Services\BrokerageTermsService;
use Modules\Identity\Infrastructure\Persistence\Models\User;
use Modules\Listings\Application\Services\ListingDisplayStatus;
use Modules\Listings\Application\Services\ListingFeaturingService;
use Modules\Listings\Application\Services\ListingPublishing;
use Modules\Listings\Application\Services\ListingVisibility;
use Modules\Listings\Domain\Exceptions\ListingException;
use Modules\Listings\Http\Requests\ListingDraftRequest;
use Modules\Listings\Http\Resources\PublisherListingResource;
use Modules\Listings\Infrastructure\Persistence\Models\Listing;
use Modules\Listings\Infrastructure\Persistence\Models\ListingAvailabilityCheck;
use Modules\Listings\Infrastructure\Persistence\Models\ListingImage;
use Modules\Listings\Infrastructure\Persistence\Models\ListingPriceChange;
use Modules\Listings\Infrastructure\Persistence\Models\ListingRevision;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Owner and office listing management (FR-LST-01/03/04/05/06/07/08/09,
 * UC-17/18/19/20/23/24). Every action is scoped to listings the caller
 * published; another publisher's listing is indistinguishable from a missing
 * one.
 */
final class PublisherListingController extends Controller
{
    public function __construct(
        private ListingPublishing $publishing,
        private ListingFeaturingService $featuring,
        private BrokerageTermsService $terms,
        private AuditRecorder $audit,
        private ListingVisibility $visibility,
    ) {}

    /**
     * "My listings", with the archive as its own section (FR-LST-07 AC-2).
     * `status` selects one tab ({@see ListingDisplayStatus}) instead of a
     * section. `publisher_type` narrows the list and the tab counts to owner
     * or office listings, counted as eligibility counts them; without it the
     * list keeps covering every listing of the caller. The summary's active
     * figures are eligibility's own (owner when no type is given).
     * `awaiting_availability` counts unanswered "still available?" questions
     * (the availability screen's badge) and `over_limit` the listings a
     * smaller package keeps hidden for the office to choose (FR-OFC-05 AC-2).
     */
    public function index(Request $request): JsonResponse
    {
        $user = $this->customer($request);
        $filters = $request->validate([
            'section' => ['sometimes', Rule::in(['active', 'drafts', 'archived', 'all'])],
            'status' => ['sometimes', 'prohibits:section', Rule::in(ListingDisplayStatus::ALL)],
            'publisher_type' => ['sometimes', Rule::in([Listing::PUBLISHER_OWNER, Listing::PUBLISHER_OFFICE])],
            'page' => ['sometimes', 'integer', 'min:1'],
        ]);
        $base = $this->publisherListings($user, $filters['publisher_type'] ?? null);

        $page = (clone $base)
            ->when($filters['status'] ?? null, fn ($query, $status) => ListingDisplayStatus::constrain($query, (string) $status))
            ->when(($filters['section'] ?? 'all') === 'archived', fn ($query) => $query->whereNotNull('archived_at'))
            ->when(($filters['section'] ?? 'all') === 'active', fn ($query) => $query->whereNull('archived_at')->whereIn('status', [Listing::STATUS_PENDING_REVIEW, Listing::STATUS_PUBLISHED]))
            ->when(($filters['section'] ?? 'all') === 'drafts', fn ($query) => $query->whereNull('archived_at')->whereIn('status', [Listing::STATUS_DRAFT, Listing::STATUS_REJECTED, Listing::STATUS_CHANGES_REQUESTED]))
            ->with(PublisherListingResource::CARD_RELATIONS)
            ->latest('updated_at')->orderBy('id')->paginate(20);

        $counts = [];
        foreach (ListingDisplayStatus::ALL as $status) {
            $counts[$status] = ListingDisplayStatus::constrain(clone $base, $status)->count();
        }
        $eligibility = $this->publishing->eligibility($user, $filters['publisher_type'] ?? Listing::PUBLISHER_OWNER);

        return ApiResponse::success($request, [
            'items' => PublisherListingResource::collection($page->getCollection())->resolve($request),
            'pagination' => ['current_page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'last_page' => $page->lastPage()],
            'summary' => [
                'counts' => $counts,
                'active' => ['used' => $eligibility['active'], 'limit' => $eligibility['limit']],
                'awaiting_availability' => (clone $base)->whereNull('archived_at')
                    ->whereIn('id', ListingAvailabilityCheck::query()->whereNull('responded_at')->select('listing_id'))->count(),
                'over_limit' => (clone $base)->whereNull('archived_at')
                    ->where('hidden_reason', 'like', '%'.Listing::HIDDEN_OVER_LIMIT.'%')->count(),
                /** «1,240 مشاهدة» on «حسابي/مكتب» (Figma 1:13317), archived listings included. */
                'views_total' => (int) (clone $base)->sum('views_count'),
            ],
        ]);
    }

    /**
     * FR-LST-03 AC-1 / FR-LST-08: checked before the wizard opens. Also returns
     * the brokerage terms version an owner must accept (FR-LST-01 AC-3).
     */
    public function eligibility(Request $request): JsonResponse
    {
        $user = $this->customer($request);
        $data = $request->validate(['publisher_type' => ['required', Rule::in([Listing::PUBLISHER_OWNER, Listing::PUBLISHER_OFFICE])]]);
        $current = $data['publisher_type'] === Listing::PUBLISHER_OWNER ? $this->terms->currentPublished() : null;

        return ApiResponse::success($request, [
            'eligibility' => $this->publishing->eligibility($user, $data['publisher_type']),
            'brokerage_terms' => $current === null ? null : [
                'id' => $current->id,
                'version_number' => $current->version_number,
                'title' => ['ar' => $current->title_ar, 'en' => $current->title_en],
                'body' => ['ar' => $current->body_ar, 'en' => $current->body_en],
                'already_accepted' => $this->terms->hasAcceptedCurrentVersion($user->id),
            ],
        ]);
    }

    /** Wizard step 1: publisher, type and purpose. */
    public function store(Request $request): JsonResponse
    {
        $user = $this->customer($request);
        $data = $request->validate([
            'publisher_type' => ['required', Rule::in([Listing::PUBLISHER_OWNER, Listing::PUBLISHER_OFFICE])],
            'property_type_id' => ['required', 'uuid', Rule::exists('catalog_property_types', 'id')->where('is_active', true)],
            'purpose_id' => ['required', 'uuid', Rule::exists('catalog_property_purposes', 'id')->where('is_active', true)],
            'wizard_step' => ['sometimes', 'integer', 'between:1,'.ListingRevision::WIZARD_STEPS],
        ]);

        $listing = $this->publishing->createDraft(
            $user, $data['publisher_type'], $data['property_type_id'], $data['purpose_id'],
            isset($data['wizard_step']) ? (int) $data['wizard_step'] : null,
        );
        $this->audit->record('listing.draft_created', $user, 'listing', $listing->id, ['publisher_type' => $listing->publisher_type]);

        return ApiResponse::success($request, ['listing' => (new PublisherListingResource($listing->refresh()))->resolve($request)], 201);
    }

    public function show(Request $request, string $listing): JsonResponse
    {
        $record = $this->owned($request, $listing);

        return ApiResponse::success($request, ['listing' => (new PublisherListingResource($record))->resolve($request)]);
    }

    /** Wizard step 2 and later edits; saves the draft (FR-LST-01 AC-4, FR-LST-05). */
    public function updateDraft(ListingDraftRequest $request, string $listing): JsonResponse
    {
        $record = $this->owned($request, $listing);
        $this->publishing->updateDraft($record, $this->customer($request), $request->validated());

        return ApiResponse::success($request, ['listing' => (new PublisherListingResource($record->refresh()))->resolve($request)]);
    }

    /** «إلغاء» on «تعديل إعلان منشور»: drop the unsent edit (404 when there is none). */
    public function discardDraft(Request $request, string $listing): JsonResponse
    {
        $record = $this->owned($request, $listing);
        $updated = $this->publishing->discardDraft($record, $this->customer($request));

        return ApiResponse::success($request, ['listing' => (new PublisherListingResource($updated->refresh()))->resolve($request)]);
    }

    /** Wizard step 3: one image per call; the client compresses before upload (FR-LST-02 AC-2). */
    public function addImage(Request $request, string $listing): JsonResponse
    {
        $record = $this->owned($request, $listing);
        $request->validate(['image' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:8192', 'dimensions:min_width=320,min_height=240']]);

        $image = $this->publishing->addImage($record, $this->customer($request), $request->file('image'));

        return ApiResponse::success($request, ['image' => [
            'id' => $image->id,
            'display_order' => $image->display_order,
            'url' => route('api.v1.mobile.listings.images.show', ['listing' => $record->id, 'image' => $image->id]),
        ]], 201);
    }

    public function removeImage(Request $request, string $listing, string $image): JsonResponse
    {
        $record = $this->owned($request, $listing);
        $this->publishing->removeImage($record, $this->customer($request), $image);

        return ApiResponse::success($request, ['removed' => true]);
    }

    public function reorderImages(Request $request, string $listing): JsonResponse
    {
        $record = $this->owned($request, $listing);
        $data = $request->validate(['image_ids' => ['required', 'array', 'min:1', 'max:20'], 'image_ids.*' => ['uuid', 'distinct']]);
        $this->publishing->reorderImages($record, $this->customer($request), array_values($data['image_ids']));

        return ApiResponse::success($request, ['listing' => (new PublisherListingResource($record->refresh()))->resolve($request)]);
    }

    /** The publisher's preview of any of its own listing's images, including drafts. */
    public function image(Request $request, string $listing, string $image): StreamedResponse
    {
        $record = $this->owned($request, $listing);
        $file = ListingImage::query()->where('listing_id', $record->id)->whereKey($image)->firstOrFail();
        $public = $file->publicFile();
        abort_unless(Storage::disk($public['disk'])->exists($public['path']), 404);

        return Storage::disk($public['disk'])->response($public['path'], null, ['Cache-Control' => 'private, max-age=300', 'X-Content-Type-Options' => 'nosniff']);
    }

    /** Wizard step 4: submit for review (FR-LST-01 AC-5). */
    public function submit(Request $request, string $listing): JsonResponse
    {
        $record = $this->owned($request, $listing);
        $data = $request->validate([
            'accepted_terms_version_id' => ['sometimes', 'nullable', 'uuid'],
            /** «ميّز الإعلان بعد القبول» (Figma 1:14072): office listings only. */
            'feature_on_approval' => [$record->publisher_type === Listing::PUBLISHER_OFFICE ? 'sometimes' : 'prohibited', 'boolean'],
        ]);

        $this->publishing->submit(
            $record, $this->customer($request), $data['accepted_terms_version_id'] ?? null, $request->ip(), $request->userAgent(),
            (bool) ($data['feature_on_approval'] ?? false),
        );

        return ApiResponse::success($request, ['listing' => (new PublisherListingResource($record->refresh()))->resolve($request)]);
    }

    /** FR-LST-07: mark as sold or rented, moving it to the archive. */
    public function archive(Request $request, string $listing): JsonResponse
    {
        $record = $this->owned($request, $listing);
        $data = $request->validate(['reason' => ['required', Rule::in([Listing::ARCHIVE_SOLD, Listing::ARCHIVE_RENTED])]]);

        $updated = $this->publishing->archive($record, $this->customer($request), $data['reason']);

        return ApiResponse::success($request, ['listing' => (new PublisherListingResource($updated))->resolve($request)]);
    }

    /**
     * FR-OFC-05 AC-2: show a listing the package limit kept hidden, when the
     * limit has room (409 LISTING_LIMIT_REACHED otherwise).
     */
    public function showWithinLimit(Request $request, string $listing): JsonResponse
    {
        $record = $this->owned($request, $listing);
        $updated = $this->visibility->showWithinLimit($record);
        $this->audit->record('listing.shown_within_limit', $this->customer($request), 'listing', $record->id, []);

        return ApiResponse::success($request, ['listing' => (new PublisherListingResource($updated->refresh()))->resolve($request)]);
    }

    /** FR-OFC-05 AC-2: take an office listing off the page to make room for another. */
    public function hideToMakeRoom(Request $request, string $listing): JsonResponse
    {
        $record = $this->owned($request, $listing);
        $updated = $this->visibility->hideToMakeRoom($record);
        $this->audit->record('listing.hidden_to_make_room', $this->customer($request), 'listing', $record->id, []);

        return ApiResponse::success($request, ['listing' => (new PublisherListingResource($updated->refresh()))->resolve($request)]);
    }

    /** FR-LST-06 AC-1: answer "is it still available?", or confirm it before being asked. */
    public function respondToAvailability(Request $request, string $listing): JsonResponse
    {
        $record = $this->owned($request, $listing);
        $data = $request->validate(['response' => ['required', Rule::in(['available', Listing::ARCHIVE_SOLD, Listing::ARCHIVE_RENTED])]]);

        $updated = $this->publishing->respondToAvailability($record, $this->customer($request), $data['response']);
        $this->audit->record('listing.availability_answered', $this->customer($request), 'listing', $record->id, ['response' => $data['response']]);

        return ApiResponse::success($request, ['listing' => (new PublisherListingResource($updated->refresh()))->resolve($request)]);
    }

    /** FR-LST-09 D1: feature an office listing from package credit. */
    public function feature(Request $request, string $listing): JsonResponse
    {
        $user = $this->customer($request);
        $record = $this->owned($request, $listing);
        $data = $request->validate(['starts_at' => ['sometimes', 'nullable', 'date', 'after_or_equal:now', 'before:+90 days']]);

        $featuring = $this->featuring->feature($record, isset($data['starts_at']) ? CarbonImmutable::parse($data['starts_at']) : null);
        $this->audit->record('listing.featured', $user, 'listing', $record->id, ['featuring_id' => $featuring->id, 'ends_at' => $featuring->ends_at->toISOString()]);

        return ApiResponse::success($request, [
            'featuring' => [
                'id' => $featuring->id,
                'starts_at' => $featuring->starts_at->toISOString(),
                'ends_at' => $featuring->ends_at->toISOString(),
            ],
            'credit' => $this->featuring->creditOf($featuring),
            'duration_days' => $this->featuring->durationDays(),
        ], 201);
    }

    /**
     * FR-LST-09 D1 / FR-OFC-03: the office's featuring credit, the duration
     * the administration sets, and its running and scheduled featurings.
     */
    public function featuringOverview(Request $request): JsonResponse
    {
        $organization = $this->publishing->ownedOrganization($this->customer($request));
        if ($organization === null) {
            throw ListingException::officeNotEntitled('no_office');
        }

        return ApiResponse::success($request, $this->featuring->overview($organization->id));
    }

    public function cancelFeature(Request $request, string $listing): JsonResponse
    {
        $user = $this->customer($request);
        $record = $this->owned($request, $listing);
        $featuring = $this->featuring->cancel($record);
        $this->audit->record('listing.featuring_cancelled', $user, 'listing', $record->id, ['credit_returned' => $featuring->credit_returned]);

        return ApiResponse::success($request, ['featuring' => ['id' => $featuring->id, 'cancelled_at' => $featuring->cancelled_at?->toISOString(), 'credit_returned' => $featuring->credit_returned]]);
    }

    /** FR-LST-05 AC-2: the listing's price history. */
    public function priceHistory(Request $request, string $listing): JsonResponse
    {
        $record = $this->owned($request, $listing);
        $changes = ListingPriceChange::query()->where('listing_id', $record->id)->orderBy('changed_at')->get();

        return ApiResponse::success($request, ['items' => $changes->map(fn (ListingPriceChange $change): array => [
            'old' => $change->old_amount === null ? null : ['amount' => $change->old_amount, 'currency' => $change->old_currency],
            'new' => ['amount' => $change->new_amount, 'currency' => $change->new_currency],
            'changed_at' => $change->changed_at->toISOString(),
        ])->values()->all()]);
    }

    /**
     * The caller's listings, optionally narrowed to one publisher type as
     * eligibility counts it: the caller's owner listings, or the listings of
     * the office the caller owns.
     *
     * @return Builder<Listing>
     */
    private function publisherListings(User $user, ?string $publisherType): Builder
    {
        $query = Listing::query()->where('owner_user_id', $user->id);
        if ($publisherType === null) {
            return $query;
        }

        $query->where('publisher_type', $publisherType);
        if ($publisherType === Listing::PUBLISHER_OFFICE) {
            $organization = $this->publishing->ownedOrganization($user);
            if ($organization === null) {
                return $query->whereRaw('1 = 0');
            }
            $query->where('organization_id', $organization->id);
        }

        return $query;
    }

    private function owned(Request $request, string $listingId): Listing
    {
        $listing = Listing::query()->where('owner_user_id', $this->customer($request)->id)->find($listingId);
        abort_if($listing === null, 404);

        return $listing;
    }

    private function customer(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->status === 'active', 401);

        return $user;
    }
}
