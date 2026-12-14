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
        $record = Listing::query()->publiclyVisible()->with(['images', 'organization'])->find($listing);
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

        $featured = Listing::query()->publiclyVisible()->with(['images', 'organization'])
            ->whereNotNull('featured_until')->where('featured_until', '>', now())
            ->where(fn ($window) => $window->whereNull('featured_from')->orWhere('featured_from', '<=', now()))
            ->orderByDesc('published_at')->orderBy('id')->limit($limit)->get();

        $recent = Listing::query()->publiclyVisible()->with(['images', 'organization'])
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
     * FR-SRCH-04/07: the seeker's saved listings. A saved listing that was
     * later hidden or archived stays in the list with its state (FR-SRCH-07
     * AC-1) but without its content, so nothing non-public leaks through it.
     */
    public function favorites(Request $request): JsonResponse
    {
        $user = $this->customer($request);

        $page = ListingFavorite::query()->where('user_id', $user->id)
            ->orderByDesc('favorited_at')->orderBy('id')->paginate(20);
        $listings = Listing::query()->with(['images', 'organization'])->whereIn('id', $page->getCollection()->pluck('listing_id'))->get()->keyBy('id');

        $items = $page->getCollection()->map(function (ListingFavorite $favorite) use ($listings, $request): array {
            $listing = $listings->get($favorite->listing_id);
            if ($listing instanceof Listing && $listing->isPubliclyVisible()) {
                $listing->setAttribute('is_favorited', true);

                return ['availability' => 'available'] + (new PublicListingResource($listing))->resolve($request);
            }

            return [
                'id' => $favorite->listing_id,
                'reference' => $listing?->reference,
                'availability' => $listing?->archived_at !== null ? 'archived' : 'unavailable',
                'is_favorited' => true,
            ];
        })->values()->all();

        return ApiResponse::success($request, [
            'items' => $items,
            'pagination' => ['current_page' => $page->currentPage(), 'per_page' => $page->perPage(),
                'total' => $page->total(), 'last_page' => $page->lastPage()],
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
        // Public routes carry no auth middleware, so the default guard never
        // reads the bearer token; the Sanctum guard is asked explicitly.
        $user = $request->user('sanctum');

        if (! $user instanceof User || $user->status !== 'active' || $listings === []) {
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
