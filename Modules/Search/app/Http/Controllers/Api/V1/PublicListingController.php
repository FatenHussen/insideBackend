<?php

namespace Modules\Search\Http\Controllers\Api\V1;

use App\Shared\Http\ApiResponse;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Storage;
use Modules\Identity\Infrastructure\Persistence\Models\User;
use Modules\Listings\Application\Services\ListingViewCounter;
use Modules\Listings\Infrastructure\Persistence\Models\Listing;
use Modules\Listings\Infrastructure\Persistence\Models\ListingFavorite;
use Modules\Listings\Infrastructure\Persistence\Models\ListingImage;
use Modules\Search\Application\Services\ListingSearch;
use Modules\Search\Http\Requests\ListingSearchRequest;
use Modules\Search\Http\Resources\PublicListingResource;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * FR-SRCH-01/02/03 public search and listing detail.
 *
 * Every read goes through the publicly visible scope, so a hidden, archived or
 * unapproved listing is absent from the search, the detail page and the home
 * sections alike.
 */
final class PublicListingController extends Controller
{
    use MarksFavorites;

    public function __construct(private ListingSearch $search, private ListingViewCounter $views) {}

    public function index(ListingSearchRequest $request): JsonResponse
    {
        $filters = $request->validated();
        $page = $this->search->paginate($filters);

        $this->markFavorites($request, $page->getCollection()->all());

        return ApiResponse::success($request, [
            'items' => PublicListingResource::collection($page->getCollection())->resolve($request),
            'pagination' => [
                'current_page' => $page->currentPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
                'last_page' => $page->lastPage(),
            ],
        ]);
    }

    public function show(Request $request, string $listing): JsonResponse
    {
        return $this->detail($request, Listing::query()->publiclyVisible()->with(ListingSearch::DETAIL_RELATIONS)->find($listing));
    }

    /**
     * FR-SRCH-08: the listing number printed on a card or in a shared message
     * opens the same detail page. References are issued in upper case, so the
     * lookup is case-insensitive without defeating the unique index. A
     * reference from before numbering (LST-…) still opens its listing.
     */
    public function showByReference(Request $request, string $reference): JsonResponse
    {
        return $this->detail($request, Listing::query()->publiclyVisible()->with(ListingSearch::DETAIL_RELATIONS)
            ->withReference($reference)->first());
    }

    /**
     * The home screen's sections: listings promoted on the home page
     * (FR-OFC-09), featured listings, the newest overall (or of one purpose),
     * and the newest for sale and for rent. Each section reads the same
     * public scope.
     */
    public function home(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'purpose_id' => ['sometimes', 'uuid'],
            'limit' => ['sometimes', 'integer', 'between:1,20'],
        ]);
        $limit = (int) ($validated['limit'] ?? 6);
        $newest = fn (): Builder => Listing::query()->publiclyVisible()->with(ListingSearch::CARD_RELATIONS)
            ->orderByDesc('published_at')->orderBy('id')->limit($limit);

        $featured = Listing::query()->publiclyVisible()->with(ListingSearch::CARD_RELATIONS)
            ->whereNotNull('featured_until')->where('featured_until', '>', now())
            ->where(fn ($window) => $window->whereNull('featured_from')->orWhere('featured_from', '<=', now()))
            ->orderByDesc('published_at')->orderBy('id')->limit($limit)->get();

        $promoted = Listing::query()->publiclyVisible()->with(ListingSearch::CARD_RELATIONS)
            ->whereIn('id', ListingSearch::promotedIn('home', CarbonImmutable::now()))
            ->orderByDesc('published_at')->orderBy('id')->limit($limit)->get();

        $recent = $newest()
            ->when(isset($validated['purpose_id']), fn ($query) => $query->where('purpose_id', $validated['purpose_id']))
            ->get();

        $sale = $newest()->whereHas('purpose', fn ($purpose) => $purpose->where('code', ListingSearch::PURPOSE_SALE))->get();
        $rent = $newest()->whereHas('purpose', fn ($purpose) => $purpose->where('code', ListingSearch::PURPOSE_RENT))->get();

        $this->markFavorites($request, [...$promoted->all(), ...$featured->all(), ...$recent->all(), ...$sale->all(), ...$rent->all()]);

        return ApiResponse::success($request, [
            'promoted' => PublicListingResource::collection($promoted)->resolve($request),
            'featured' => PublicListingResource::collection($featured)->resolve($request),
            'recent' => PublicListingResource::collection($recent)->resolve($request),
            'sale' => PublicListingResource::collection($sale)->resolve($request),
            'rent' => PublicListingResource::collection($rent)->resolve($request),
        ]);
    }

    /** Streams a listing image; private disks are never exposed directly. */
    public function image(Request $request, string $listing, string $image): StreamedResponse
    {
        $record = Listing::query()->publiclyVisible()->find($listing);
        abort_if($record === null, 404);

        // A pending edit's new images stay private until approved (FR-LST-05).
        $file = ListingImage::query()->where('listing_id', $record->id)->where('revision_id', $record->approved_revision_id)->whereKey($image)->first();
        abort_if($file === null, 404);

        // Only the served variant (watermarked for owner listings) is public;
        // the original stays on the private disk for the team.
        $public = $file->publicFile();
        $disk = Storage::disk($public['disk']);
        abort_unless($disk->exists($public['path']), 404);

        return $disk->response($public['path'], null, ['Cache-Control' => 'public, max-age=86400', 'X-Content-Type-Options' => 'nosniff']);
    }

    /**
     * UC-07 alt. 1: a listing that is no longer available (its detail returns
     * 404) is shown as «غير متاح» without contact buttons, with similar
     * listings: same purpose and type, the same region first, then the
     * closest price in the same currency, then the newest. Works for any
     * listing that was published once. Beyond its reference and state, only
     * a listing sold or rented shows its title and labels (the greyed card);
     * its price stays off this public route.
     */
    public function similar(Request $request, string $listing): JsonResponse
    {
        return $this->similarTo($request, Listing::query()->whereNotNull('published_at')->with(ListingSearch::CARD_RELATIONS)->find($listing));
    }

    /** A shared link carries only the reference. */
    public function similarByReference(Request $request, string $reference): JsonResponse
    {
        return $this->similarTo($request, Listing::query()->whereNotNull('published_at')->with(ListingSearch::CARD_RELATIONS)
            ->withReference($reference)->first());
    }

    private function similarTo(Request $request, ?Listing $record): JsonResponse
    {
        abort_if($record === null, 404);

        $items = Listing::query()->publiclyVisible()->with(ListingSearch::CARD_RELATIONS)
            ->whereKeyNot($record->id)
            ->where('purpose_id', $record->purpose_id)
            ->where('property_type_id', $record->property_type_id)
            ->orderByRaw('CASE WHEN region_id = ? THEN 0 ELSE 1 END', [$record->region_id])
            ->orderByRaw('CASE WHEN price_currency = ? THEN 0 ELSE 1 END', [$record->price_currency])
            ->orderByRaw('ABS(price_amount - ?)', [$record->price_amount ?? 0])
            ->orderByDesc('published_at')->orderBy('id')
            ->limit(10)->get();
        $this->markFavorites($request, $items->all());

        $state = $this->state($record);
        $stub = ['id' => $record->id, 'reference' => $record->reference, ...$state];
        if ($state['archive_reason'] !== null) {
            $labels = PublicListingResource::catalogLabels($record);
            $stub += [
                'title' => $record->title_ar,
                'title_en' => $record->title_en,
                'property_type' => $labels['property_type'],
                'purpose' => $labels['purpose'],
                'location' => $labels['location'],
            ];
            $user = $request->user('sanctum');
            if ($user instanceof User && $user->status === 'active'
                && ListingFavorite::query()->where('user_id', $user->id)->where('listing_id', $record->id)->exists()) {
                $stub['last_price'] = [
                    'amount' => $record->price_amount,
                    'currency' => $record->price_currency,
                    'period' => $record->purpose?->code === ListingSearch::PURPOSE_RENT ? 'monthly' : null,
                ];
            }
        }

        return ApiResponse::success($request, [
            'listing' => $stub,
            'items' => PublicListingResource::collection($items)->resolve($request),
        ]);
    }

    /**
     * FR-SRCH-04/07: the seeker's saved listings. A saved listing that was
     * later hidden or archived stays in the list with its state (FR-SRCH-07
     * AC-1), its title and catalog labels, but without its images or
     * description. A listing that was sold or rented keeps its cover (screen
     * 11 shows it), served to the customer who saved it by favoriteCover(),
     * and its last asking price as `last_price`; a listing hidden or removed
     * for any other reason shows neither.
     */
    public function favorites(Request $request): JsonResponse
    {
        $user = $this->customer($request);

        $page = ListingFavorite::query()->where('user_id', $user->id)
            ->orderByDesc('favorited_at')->orderBy('id')->paginate(20);
        $listings = Listing::query()->with(ListingSearch::CARD_RELATIONS)->whereIn('id', $page->getCollection()->pluck('listing_id'))->get()->keyBy('id');

        $items = $page->getCollection()->map(function (ListingFavorite $favorite) use ($listings, $request): array {
            $listing = $listings->get($favorite->listing_id);
            if ($listing instanceof Listing && $listing->isPubliclyVisible()) {
                $listing->setAttribute('is_favorited', true);

                return ['availability' => 'available'] + (new PublicListingResource($listing))->resolve($request);
            }

            $labels = $listing instanceof Listing ? PublicListingResource::catalogLabels($listing) : null;
            $state = $this->state($listing);

            return [
                'id' => $favorite->listing_id,
                'reference' => $listing?->reference,
                ...$state,
                'is_favorited' => true,
                'title' => $listing?->title_ar,
                'cover_image_url' => $listing instanceof Listing && $this->archivedCover($listing) instanceof ListingImage
                    ? route('api.v1.mobile.favorites.cover', $listing->id) : null,
                'location' => $labels['location'] ?? null,
                'property_type' => $labels['property_type'] ?? null,
                'purpose' => $labels['purpose'] ?? null,
                'last_price' => $listing instanceof Listing && $state['archive_reason'] !== null ? [
                    'amount' => $listing->price_amount,
                    'currency' => $listing->price_currency,
                    'period' => $listing->purpose?->code === ListingSearch::PURPOSE_RENT ? 'monthly' : null,
                ] : null,
            ];
        })->values()->all();

        return ApiResponse::success($request, [
            'items' => $items,
            'pagination' => ['current_page' => $page->currentPage(), 'per_page' => $page->perPage(),
                'total' => $page->total(), 'last_page' => $page->lastPage()],
        ]);
    }

    /**
     * The cover of a saved listing that has since been sold or rented, for the
     * favourites screen. Only the customer who saved it may read it, and only
     * the served (watermarked for owners) variant, never the original.
     */
    public function favoriteCover(Request $request, string $listing): StreamedResponse
    {
        $user = $this->customer($request);
        abort_unless(ListingFavorite::query()->where('user_id', $user->id)->where('listing_id', $listing)->exists(), 404);
        $record = Listing::query()->find($listing);
        $cover = $record instanceof Listing ? $this->archivedCover($record) : null;
        abort_if($cover === null, 404);

        $public = $cover->publicFile();
        $disk = Storage::disk($public['disk']);
        abort_unless($disk->exists($public['path']), 404);

        return $disk->response($public['path'], null, ['Cache-Control' => 'private, max-age=86400', 'X-Content-Type-Options' => 'nosniff']);
    }

    /** Saving twice is idempotent thanks to the unique seeker/listing pair. */
    public function addFavorite(Request $request, string $listing): JsonResponse
    {
        $user = $this->customer($request);
        $record = Listing::query()->publiclyVisible()->find($listing);
        abort_if($record === null, 404);

        ListingFavorite::query()->firstOrCreate(
            ['user_id' => $user->id, 'listing_id' => $record->id],
            ['favorited_at' => now()],
        );

        return ApiResponse::success($request, ['favorited' => true], 201);
    }

    public function removeFavorite(Request $request, string $listing): JsonResponse
    {
        $user = $this->customer($request);
        ListingFavorite::query()->where('user_id', $user->id)->where('listing_id', $listing)->delete();

        return ApiResponse::success($request, ['favorited' => false]);
    }

    /**
     * How the app shows a listing it can no longer open: «archived» with its
     * reason only when the publisher marked it sold or rented; anything else
     * (hidden, removed by staff, or its owner's account deleted) is simply
     * «unavailable».
     *
     * @return array{availability: string, archive_reason: string|null}
     */
    private function state(?Listing $listing): array
    {
        if ($listing instanceof Listing && $listing->isPubliclyVisible()) {
            return ['availability' => 'available', 'archive_reason' => null];
        }
        if ($listing instanceof Listing && $listing->archived_at !== null
            && in_array($listing->archive_reason, [Listing::ARCHIVE_SOLD, Listing::ARCHIVE_RENTED], true)) {
            return ['availability' => 'archived', 'archive_reason' => $listing->archive_reason];
        }

        return ['availability' => 'unavailable', 'archive_reason' => null];
    }

    /** The approved cover of a listing archived as sold or rented, if any. */
    private function archivedCover(Listing $listing): ?ListingImage
    {
        if ($listing->archived_at === null || ! in_array($listing->archive_reason, [Listing::ARCHIVE_SOLD, Listing::ARCHIVE_RENTED], true)) {
            return null;
        }
        $cover = $listing->images->first();

        return $cover instanceof ListingImage ? $cover : null;
    }

    private function detail(Request $request, ?Listing $record): JsonResponse
    {
        // A non-public listing is indistinguishable from a missing one.
        abort_if($record === null, 404);

        $this->markFavorites($request, [$record]);
        $this->views->record($record, $request);

        return ApiResponse::success($request, ['listing' => (new PublicListingResource($record))->resolve($request)]);
    }

    private function customer(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->status === 'active', 401);

        return $user;
    }
}
