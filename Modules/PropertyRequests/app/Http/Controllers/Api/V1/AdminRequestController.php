<?php

namespace Modules\PropertyRequests\Http\Controllers\Api\V1;

use App\Shared\Http\ApiResponse;
use App\Shared\Http\PageSize;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Modules\Identity\Infrastructure\Persistence\Models\StaffUser;
use Modules\Listings\Infrastructure\Persistence\Models\Listing;
use Modules\PropertyRequests\Application\Services\CatalogLabels;
use Modules\PropertyRequests\Application\Services\RequestInbox;
use Modules\PropertyRequests\Application\Services\RequestOffers;
use Modules\PropertyRequests\Application\Services\StaffRequestScope;
use Modules\PropertyRequests\Domain\Exceptions\PropertyRequestException;
use Modules\PropertyRequests\Http\Requests\AddRequestNoteRequest;
use Modules\PropertyRequests\Http\Requests\AssignRequestRequest;
use Modules\PropertyRequests\Http\Requests\CloseRequestRequest;
use Modules\PropertyRequests\Http\Requests\MergeRequestRequest;
use Modules\PropertyRequests\Http\Requests\RejectRequestRequest;
use Modules\PropertyRequests\Http\Requests\RevealSeekerPhoneRequest;
use Modules\PropertyRequests\Http\Requests\SendOffersRequest;
use Modules\PropertyRequests\Http\Resources\AdminRequestResource;
use Modules\PropertyRequests\Http\Resources\MatchResource;
use Modules\PropertyRequests\Http\Resources\OfferResource;
use Modules\PropertyRequests\Http\Resources\RequestEventResource;
use Modules\PropertyRequests\Infrastructure\Persistence\Models\PropertyRequest;
use Modules\PropertyRequests\Infrastructure\Persistence\Models\PropertyRequestEvent;
use Modules\PropertyRequests\Infrastructure\Persistence\Models\PropertyRequestMatch;
use Modules\PropertyRequests\Infrastructure\Persistence\Models\PropertyRequestOffer;

/**
 * FR-ADM-02 requests inbox (UC-37/38). Route middleware enforces the
 * operation permission; {@see StaffRequestScope} enforces the record scope, so
 * a request outside it is a 404 for every action.
 */
final class AdminRequestController extends Controller
{
    public function __construct(
        private StaffRequestScope $scope,
        private RequestInbox $inbox,
        private RequestOffers $offers,
        private CatalogLabels $labels,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'status' => ['sometimes', 'string', Rule::in([...PropertyRequest::OPEN_STATUSES, PropertyRequest::STATUS_CLOSED, PropertyRequest::STATUS_REJECTED])],
            'assigned_staff_id' => ['sometimes', 'uuid'],
            'seeker_user_id' => ['sometimes', 'uuid'],
            'purpose_id' => ['sometimes', 'uuid'],
            'property_type_id' => ['sometimes', 'uuid'],
            'region_id' => ['sometimes', 'uuid'],
            'no_response' => ['sometimes', 'boolean'],
            'unassigned' => ['sometimes', 'boolean'],
            'reference' => ['sometimes', 'string', 'max:32'],
        ]);

        $query = $this->scope->visibleTo($this->staff($request))
            ->with(['seeker', 'assignedStaff', 'mergedInto'])
            ->withCount('offers');
        foreach (['status', 'assigned_staff_id', 'seeker_user_id', 'purpose_id', 'property_type_id', 'region_id', 'reference'] as $field) {
            if (isset($filters[$field])) {
                $query->where($field, $filters[$field]);
            }
        }
        if ($request->has('no_response')) {
            $request->boolean('no_response') ? $query->whereNotNull('no_response_flagged_at') : $query->whereNull('no_response_flagged_at');
        }
        if ($request->boolean('unassigned')) {
            $query->whereNull('assigned_staff_id');
        }

        $page = $query->orderByDesc('created_at')->orderBy('id')->paginate(PageSize::from($request, 25));

        return ApiResponse::success($request, [
            'items' => AdminRequestResource::collection($page->getCollection())->resolve($request),
            'pagination' => ['current_page' => $page->currentPage(), 'per_page' => $page->perPage(),
                'total' => $page->total(), 'last_page' => $page->lastPage()],
        ]);
    }

    /**
     * Details, the seeker's other requests (UC-37 step 2), offers, merged
     * duplicates and the full timeline including internal notes. Opening a
     * request assigned to the caller clears their new-response counter.
     */
    public function show(Request $request, string $propertyRequest): JsonResponse
    {
        $staff = $this->staff($request);
        $model = $this->scope->find($staff, $propertyRequest);
        $this->inbox->acknowledgeResponses($staff, $model);

        $otherRequests = $this->scope->visibleTo($staff)
            ->where('seeker_user_id', $model->seeker_user_id)->whereKeyNot($model->id)
            ->orderByDesc('created_at')->limit(20)->get(['id', 'reference', 'status', 'merged_into_id', 'created_at'])
            ->map(fn (PropertyRequest $other): array => [
                'id' => $other->id, 'reference' => $other->reference, 'status' => $other->status,
                'merged_into_id' => $other->merged_into_id, 'created_at' => $other->created_at->toISOString(),
            ])->all();

        $mergedSources = PropertyRequest::query()->where('merged_into_id', $model->id)
            ->orderBy('closed_at')->get(['id', 'reference', 'closed_at'])
            ->map(fn (PropertyRequest $source): array => [
                'id' => $source->id, 'reference' => $source->reference, 'merged_at' => $source->closed_at?->toISOString(),
            ])->all();

        $timeline = PropertyRequestEvent::query()->where('request_id', $model->id)
            ->orderBy('occurred_at')->orderBy('id')->limit(500)->get()
            ->map(fn (PropertyRequestEvent $event): array => RequestEventResource::forStaff($event)->resolve($request))->all();

        $offerRows = PropertyRequestOffer::query()->with(['listing', 'sender'])->where('request_id', $model->id)
            ->orderByDesc('sent_at')->orderBy('id')->limit(200)->get();
        $this->labels->prime($offerRows->map(fn (PropertyRequestOffer $offer): ?Listing => $offer->listing));
        $offers = $offerRows->map(fn (PropertyRequestOffer $offer): array => OfferResource::forStaff($offer)->resolve($request))->all();

        return ApiResponse::success($request, [
            'request' => $this->present($request, $model->id),
            'other_requests' => $otherRequests,
            'merged_requests' => $mergedSources,
            'offers' => $offers,
            'timeline' => $timeline,
        ]);
    }

    /** FR-ADM-02 AC-2 / UC-38 step 2: suggested matches ordered by score. */
    public function matches(Request $request, string $propertyRequest): JsonResponse
    {
        $model = $this->scope->find($this->staff($request), $propertyRequest);
        $now = CarbonImmutable::now();

        $page = PropertyRequestMatch::query()
            ->with('listing.images')
            ->select('property_request_matches.*')
            ->selectSub(
                DB::table('property_request_offers')->selectRaw('count(*)')
                    ->whereColumn('property_request_offers.request_id', 'property_request_matches.request_id')
                    ->whereColumn('property_request_offers.listing_id', 'property_request_matches.listing_id'),
                'already_offered'
            )
            ->where('request_id', $model->id)
            ->whereNull('removed_at')
            ->whereHas('listing', fn (Builder $listing) => $listing->publiclyVisible($now))
            ->orderByDesc('score')->orderByDesc('matched_at')->orderBy('id')
            ->paginate(PageSize::from($request, 25));
        $this->labels->prime($page->getCollection()->map(fn (PropertyRequestMatch $match): ?Listing => $match->listing));

        return ApiResponse::success($request, [
            'items' => $page->getCollection()->map(fn (PropertyRequestMatch $match): array => MatchResource::forStaff($match)->resolve($request))->all(),
            'pagination' => ['current_page' => $page->currentPage(), 'per_page' => $page->perPage(),
                'total' => $page->total(), 'last_page' => $page->lastPage()],
        ]);
    }

    public function accept(Request $request, string $propertyRequest): JsonResponse
    {
        $staff = $this->staff($request);
        // A reviewer without view_all who accepts a new unassigned request takes it,
        // so it stays in their inbox for the follow-up that acceptance starts.
        $accepted = $this->inbox->accept($staff, $this->scope->find($staff, $propertyRequest), claimIfUnassigned: ! $this->scope->seesAll($staff));

        return ApiResponse::success($request, ['request' => $this->present($request, $accepted->id)]);
    }

    public function reject(RejectRequestRequest $request, string $propertyRequest): JsonResponse
    {
        $staff = $this->staff($request);
        $data = $request->validated();
        $rejected = $this->inbox->reject($staff, $this->scope->find($staff, $propertyRequest), $data['reason_code'], $data['note'] ?? null);

        return ApiResponse::success($request, ['request' => $this->present($request, $rejected->id)]);
    }

    public function merge(MergeRequestRequest $request, string $propertyRequest): JsonResponse
    {
        $staff = $this->staff($request);
        $source = $this->scope->find($staff, $propertyRequest);
        $target = $this->scope->find($staff, (string) $request->validated('target_request_id'));
        $merged = $this->inbox->merge($staff, $source, $target);

        return ApiResponse::success($request, [
            'request' => $this->present($request, $merged->id),
            'merged_request' => $this->present($request, $source->id),
        ]);
    }

    public function assign(AssignRequestRequest $request, string $propertyRequest): JsonResponse
    {
        $staff = $this->staff($request);
        $model = $this->scope->find($staff, $propertyRequest);
        $assignee = StaffUser::query()->find((string) $request->validated('staff_id'));
        if (! $assignee instanceof StaffUser) {
            throw PropertyRequestException::assigneeNotEligible();
        }
        $assigned = $this->inbox->assign($staff, $model, $assignee);

        return ApiResponse::success($request, ['request' => $this->present($request, $assigned->id)]);
    }

    public function sendOffers(SendOffersRequest $request, string $propertyRequest): JsonResponse
    {
        $staff = $this->staff($request);
        $data = $request->validated();
        /** @var list<string> $listingIds */
        $listingIds = array_values($data['listing_ids']);
        $offers = $this->offers->send($staff, $this->scope->findAssigned($staff, $propertyRequest), $listingIds, $data['note'] ?? null)->load('sender');
        $this->labels->prime($offers->map(fn (PropertyRequestOffer $offer): ?Listing => $offer->listing));

        return ApiResponse::success($request, [
            'offers' => $offers->map(fn (PropertyRequestOffer $offer): array => OfferResource::forStaff($offer)->resolve($request))->all(),
            'request' => $this->present($request, $propertyRequest),
        ], 201);
    }

    public function addNote(AddRequestNoteRequest $request, string $propertyRequest): JsonResponse
    {
        $staff = $this->staff($request);
        $event = $this->inbox->addNote($staff, $this->scope->find($staff, $propertyRequest), (string) $request->validated('body'));

        return ApiResponse::success($request, ['event' => RequestEventResource::forStaff($event)->resolve($request)], 201);
    }

    public function close(CloseRequestRequest $request, string $propertyRequest): JsonResponse
    {
        $staff = $this->staff($request);
        $data = $request->validated();
        $closed = $this->inbox->close($staff, $this->scope->findAssigned($staff, $propertyRequest), $data['reason'], $data['note'] ?? null);

        return ApiResponse::success($request, ['request' => $this->present($request, $closed->id)]);
    }

    public function revealSeekerPhone(RevealSeekerPhoneRequest $request, string $propertyRequest): JsonResponse
    {
        $staff = $this->staff($request);
        $phone = $this->inbox->revealSeekerPhone($staff, $this->scope->findAssigned($staff, $propertyRequest), (string) $request->validated('purpose'));

        return ApiResponse::success($request, ['phone' => $phone]);
    }

    /** @return array<string, mixed> */
    private function present(Request $request, string $requestId): array
    {
        $model = PropertyRequest::query()->with(['seeker', 'assignedStaff', 'mergedInto'])->withCount('offers')->findOrFail($requestId);

        return (new AdminRequestResource($model))->resolve($request);
    }

    private function staff(Request $request): StaffUser
    {
        $staff = $request->user('staff');
        abort_unless($staff instanceof StaffUser, 401);

        return $staff;
    }
}
