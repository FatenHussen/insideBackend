<?php

namespace Modules\PropertyRequests\Http\Controllers\Api\V1;

use App\Shared\Http\ApiResponse;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\Identity\Infrastructure\Persistence\Models\User;
use Modules\Listings\Infrastructure\Persistence\Models\Listing;
use Modules\PropertyRequests\Application\Services\CatalogLabels;
use Modules\PropertyRequests\Application\Services\RequestOffers;
use Modules\PropertyRequests\Application\Services\SeekerRequests;
use Modules\PropertyRequests\Http\Requests\CloseRequestRequest;
use Modules\PropertyRequests\Http\Requests\ContinuationAnswerRequest;
use Modules\PropertyRequests\Http\Requests\RespondToOfferRequest;
use Modules\PropertyRequests\Http\Requests\StorePropertyRequestRequest;
use Modules\PropertyRequests\Http\Requests\UpdatePropertyRequestRequest;
use Modules\PropertyRequests\Http\Resources\MatchResource;
use Modules\PropertyRequests\Http\Resources\OfferResource;
use Modules\PropertyRequests\Http\Resources\RequestEventResource;
use Modules\PropertyRequests\Http\Resources\SeekerRequestResource;
use Modules\PropertyRequests\Infrastructure\Persistence\Models\PropertyRequest;
use Modules\PropertyRequests\Infrastructure\Persistence\Models\PropertyRequestEvent;
use Modules\PropertyRequests\Infrastructure\Persistence\Models\PropertyRequestMatch;
use Modules\PropertyRequests\Infrastructure\Persistence\Models\PropertyRequestOffer;

/**
 * "My requests" for the authenticated seeker (FR-REQ-01–06, UC-12–15). Every
 * lookup is scoped to the caller, so another seeker's request is a 404.
 */
final class SeekerRequestController extends Controller
{
    public function __construct(private SeekerRequests $requests, private RequestOffers $offers, private CatalogLabels $labels) {}

    /**
     * UC-13 "My requests", with the FR-REQ-02 open-request allowance the app
     * shows as "3 من 3 مسموحة مفتوحة" and uses to enable "new request".
     */
    public function index(Request $request): JsonResponse
    {
        $seeker = $this->seeker($request);
        $page = $this->withCounters(PropertyRequest::query()->where('seeker_user_id', $seeker->id)->visibleToSeeker())
            ->with('mergedInto')
            ->orderByDesc('created_at')->orderBy('id')
            ->paginate(20);
        $this->labels->prime($page->getCollection());
        $openCount = PropertyRequest::query()->where('seeker_user_id', $seeker->id)->visibleToSeeker()->open()->count();

        return ApiResponse::success($request, [
            'items' => SeekerRequestResource::collection($page->getCollection())->resolve($request),
            'summary' => [
                'open_count' => $openCount,
                'open_limit' => PropertyRequest::MAX_OPEN_PER_SEEKER,
                'can_create' => $openCount < PropertyRequest::MAX_OPEN_PER_SEEKER,
            ],
            'pagination' => ['current_page' => $page->currentPage(), 'per_page' => $page->perPage(),
                'total' => $page->total(), 'last_page' => $page->lastPage()],
        ]);
    }

    public function store(StorePropertyRequestRequest $request): JsonResponse
    {
        $created = $this->requests->submit($this->seeker($request), $request->validated());

        return ApiResponse::success($request, ['request' => $this->present($request, $created->id)], 201);
    }

    public function show(Request $request, string $propertyRequest): JsonResponse
    {
        $seeker = $this->seeker($request);
        $model = $this->requests->findOwned($seeker, $propertyRequest);

        $timeline = PropertyRequestEvent::query()
            ->where('request_id', $model->id)->where('visible_to_seeker', true)
            ->orderBy('occurred_at')->orderBy('id')->limit(200)->get()
            ->map(fn (PropertyRequestEvent $event): array => (new RequestEventResource($event))->resolve($request))->all();

        return ApiResponse::success($request, [
            'request' => $this->present($request, $model->id),
            'timeline' => $timeline,
        ]);
    }

    public function update(UpdatePropertyRequestRequest $request, string $propertyRequest): JsonResponse
    {
        $updated = $this->requests->update($this->seeker($request), $propertyRequest, $request->validated());

        return ApiResponse::success($request, ['request' => $this->present($request, $updated->id)]);
    }

    public function close(CloseRequestRequest $request, string $propertyRequest): JsonResponse
    {
        $data = $request->validated();
        $closed = $this->requests->close($this->seeker($request), $propertyRequest, $data['reason'], $data['note'] ?? null);

        return ApiResponse::success($request, ['request' => $this->present($request, $closed->id)]);
    }

    public function answerContinuation(ContinuationAnswerRequest $request, string $propertyRequest): JsonResponse
    {
        $answered = $this->requests->answerContinuation($this->seeker($request), $propertyRequest, $request->boolean('still_searching'));

        return ApiResponse::success($request, ['request' => $this->present($request, $answered->id)]);
    }

    /**
     * Screen 1:10385 «حذف»: removes a rejected or closed request from «طلباتي».
     * Any other status is a 409 REQUEST_NOT_DELETABLE; the team keeps the row.
     */
    public function destroy(Request $request, string $propertyRequest): JsonResponse
    {
        $this->requests->hide($this->seeker($request), $propertyRequest);

        return ApiResponse::success($request, ['deleted' => true]);
    }

    /**
     * FR-REQ-04 / UC-14 step 2: the automatically maintained match list of an
     * accepted request. Opening it clears the "new" mark of the returned page.
     */
    public function matches(Request $request, string $propertyRequest): JsonResponse
    {
        $model = $this->requests->findOwned($this->seeker($request), $propertyRequest);
        if (! $model->isAccepted()) {
            return ApiResponse::success($request, ['items' => [], 'pagination' => ['current_page' => 1, 'per_page' => 20, 'total' => 0, 'last_page' => 1]]);
        }

        $now = CarbonImmutable::now();
        $page = PropertyRequestMatch::query()
            ->with('listing.images')
            ->where('request_id', $model->id)
            ->whereNull('removed_at')
            ->whereHas('listing', fn (Builder $listing) => $listing->publiclyVisible($now))
            ->orderByDesc('score')->orderByDesc('matched_at')->orderBy('id')
            ->paginate(20);

        $this->labels->prime($page->getCollection()->map(fn (PropertyRequestMatch $match): ?Listing => $match->listing));
        $items = MatchResource::collection($page->getCollection())->resolve($request);
        $unseen = $page->getCollection()->filter(fn (PropertyRequestMatch $match): bool => $match->seen_at === null)->modelKeys();
        if ($unseen !== []) {
            PropertyRequestMatch::query()->whereKey($unseen)->update(['seen_at' => $now]);
        }

        return ApiResponse::success($request, [
            'items' => $items,
            'pagination' => ['current_page' => $page->currentPage(), 'per_page' => $page->perPage(),
                'total' => $page->total(), 'last_page' => $page->lastPage()],
        ]);
    }

    /** UC-14: "Offers from INSIDE" with their response state. */
    public function offers(Request $request, string $propertyRequest): JsonResponse
    {
        $model = $this->requests->findOwned($this->seeker($request), $propertyRequest);
        $offers = PropertyRequestOffer::query()->with(['listing.images', 'sender'])
            ->where('request_id', $model->id)
            ->orderByDesc('sent_at')->orderBy('id')->limit(200)->get();
        $this->labels->prime($offers->map(fn (PropertyRequestOffer $offer): ?Listing => $offer->listing));

        return ApiResponse::success($request, [
            'items' => $offers->map(fn (PropertyRequestOffer $offer): array => OfferResource::forSeeker($offer, $model->isAccepted())->resolve($request))->all(),
        ]);
    }

    public function respond(RespondToOfferRequest $request, string $propertyRequest, string $offer): JsonResponse
    {
        $data = $request->validated();
        $answered = $this->offers->respond($this->seeker($request), $propertyRequest, $offer, $data['response'],
            $data['reason'] ?? null, $data['reason_code'] ?? null);
        $model = PropertyRequest::query()->findOrFail($answered->request_id);

        return ApiResponse::success($request, [
            'offer' => OfferResource::forSeeker($answered->load(['listing.images', 'sender']), $model->isAccepted())->resolve($request),
            'request' => $this->present($request, $model->id),
        ]);
    }

    /** @return array<string, mixed> */
    private function present(Request $request, string $requestId): array
    {
        $model = $this->withCounters(PropertyRequest::query())->with('mergedInto')->findOrFail($requestId);

        return (new SeekerRequestResource($model))->resolve($request);
    }

    /**
     * UC-13 step 2: each request with its offers and what is still new.
     * `matches_count` counts what the match list shows: active matches whose
     * listing is still public.
     *
     * @param  Builder<PropertyRequest>  $query
     * @return Builder<PropertyRequest>
     */
    private function withCounters(Builder $query): Builder
    {
        $now = CarbonImmutable::now();

        return $query->withCount([
            'offers',
            'offers as unanswered_offers_count' => fn (Builder $offers) => $offers->whereNull('response'),
            'matches as new_matches_count' => fn (Builder $matches) => $matches->whereNull('removed_at')->whereNull('seen_at'),
            'matches as matches_count' => fn (Builder $matches) => $matches->whereNull('removed_at')
                ->whereIn('listing_id', Listing::query()->publiclyVisible($now)->select('id')),
        ]);
    }

    private function seeker(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->status === 'active', 401);

        return $user;
    }
}
