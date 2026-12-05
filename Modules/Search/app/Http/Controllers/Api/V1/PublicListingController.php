<?php

namespace Modules\Search\Http\Controllers\Api\V1;

use App\Shared\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Storage;
use Modules\Identity\Infrastructure\Persistence\Models\User;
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
    public function __construct(private ListingSearch $search) {}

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
        $record = Listing::query()->publiclyVisible()->with('images')->find($listing);
        // A non-public listing is indistinguishable from a missing one.
        abort_if($record === null, 404);

        $this->markFavorites($request, [$record]);

        return ApiResponse::success($request, ['listing' => (new PublicListingResource($record))->resolve($request)]);
    }

    /**
     * The home screen's sections: featured listings, then the newest for each
     * purpose. Each section reads the same public scope.
     */
    public function home(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'purpose_id' => ['sometimes', 'uuid'],
            'limit' => ['sometimes', 'integer', 'between:1,20'],
        ]);
        $limit = (int) ($validated['limit'] ?? 6);

        $featured = Listing::query()->publiclyVisible()->with('images')
            ->whereNotNull('featured_until')->where('featured_until', '>', now())
            ->orderByDesc('published_at')->orderBy('id')->limit($limit)->get();

        $recent = Listing::query()->publiclyVisible()->with('images')
            ->when(isset($validated['purpose_id']), fn ($query) => $query->where('purpose_id', $validated['purpose_id']))
            ->orderByDesc('published_at')->orderBy('id')->limit($limit)->get();

        $this->markFavorites($request, [...$featured->all(), ...$recent->all()]);

        return ApiResponse::success($request, [
            'featured' => PublicListingResource::collection($featured)->resolve($request),
            'recent' => PublicListingResource::collection($recent)->resolve($request),
        ]);
    }

    /** Streams a listing image; private disks are never exposed directly. */
    public function image(Request $request, string $listing, string $image): StreamedResponse
    {
        $record = Listing::query()->publiclyVisible()->find($listing);
        abort_if($record === null, 404);

        $file = ListingImage::query()->where('listing_id', $record->id)->whereKey($image)->first();
        abort_if($file === null, 404);

        $disk = Storage::disk($file->disk);
        abort_unless($disk->exists($file->path), 404);

        return $disk->response($file->path, null, ['Cache-Control' => 'public, max-age=86400']);
    }

    /** FR-SRCH-04: the seeker's saved listings. */
    public function favorites(Request $request): JsonResponse
    {
        $user = $this->customer($request);

        $listings = Listing::query()->publiclyVisible()->with('images')
            ->whereIn('id', ListingFavorite::query()->where('user_id', $user->id)->select('listing_id'))
            ->orderByDesc('published_at')->orderBy('id')->paginate(20);

        $listings->getCollection()->each(fn (Listing $listing) => $listing->setAttribute('is_favorited', true));

        return ApiResponse::success($request, [
            'items' => PublicListingResource::collection($listings->getCollection())->resolve($request),
            'pagination' => ['current_page' => $listings->currentPage(), 'per_page' => $listings->perPage(),
                'total' => $listings->total(), 'last_page' => $listings->lastPage()],
        ]);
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
     * Flags which of these listings the caller has saved, in one query. An
     * unauthenticated caller leaves the flag absent rather than false, so the
     * public payload does not imply a signed-out user has no favorites.
     *
     * @param  list<Listing>  $listings
     */
    private function markFavorites(Request $request, array $listings): void
    {
        $user = $request->user();

        if (! $user instanceof User || $listings === []) {
            return;
        }

        $favorited = ListingFavorite::query()->where('user_id', $user->id)
            ->whereIn('listing_id', array_map(fn (Listing $listing): string => $listing->id, $listings))
            ->pluck('listing_id')->all();

        foreach ($listings as $listing) {
            $listing->setAttribute('is_favorited', in_array($listing->id, $favorited, true));
        }
    }

    private function customer(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->status === 'active', 401);

        return $user;
    }
}
