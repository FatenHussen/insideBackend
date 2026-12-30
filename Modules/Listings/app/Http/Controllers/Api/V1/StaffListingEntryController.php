<?php

namespace Modules\Listings\Http\Controllers\Api\V1;

use App\Shared\Contracts\AuditRecorder;
use App\Shared\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;
use Modules\Identity\Infrastructure\Persistence\Models\StaffUser;
use Modules\Listings\Application\Services\ListingPublishing;
use Modules\Listings\Application\Services\StaffListingEntry;
use Modules\Listings\Http\Requests\ListingDraftRequest;
use Modules\Listings\Http\Resources\StaffListingResource;
use Modules\Listings\Infrastructure\Persistence\Models\Listing;

/**
 * Dashboard «إضافة عقار»: the team enters a listing for an existing owner
 * account or office and publishes it directly ({@see StaffListingEntry}).
 * The steps mirror the app wizard. Only listings the team entered accept
 * these steps; a customer's own listing is indistinguishable from a missing
 * one here.
 */
final class StaffListingEntryController extends Controller
{
    public function __construct(
        private StaffListingEntry $entry,
        private ListingPublishing $publishing,
        private AuditRecorder $audit,
    ) {}

    /** Step 1: who publishes, the property type and the purpose. */
    public function store(Request $request): JsonResponse
    {
        $staff = $this->staff($request);
        $data = $request->validate([
            'publisher_type' => ['required', Rule::in([Listing::PUBLISHER_OWNER, Listing::PUBLISHER_OFFICE])],
            'owner_user_id' => ['required_if:publisher_type,'.Listing::PUBLISHER_OWNER, 'prohibited_if:publisher_type,'.Listing::PUBLISHER_OFFICE, 'uuid', Rule::exists('identity_users', 'id')->where('status', 'active')],
            'organization_id' => ['required_if:publisher_type,'.Listing::PUBLISHER_OFFICE, 'prohibited_if:publisher_type,'.Listing::PUBLISHER_OWNER, 'uuid', Rule::exists('organizations', 'id')],
            'property_type_id' => ['required', 'uuid', Rule::exists('catalog_property_types', 'id')->where('is_active', true)],
            'purpose_id' => ['required', 'uuid', Rule::exists('catalog_property_purposes', 'id')->where('is_active', true)],
        ]);

        $listing = $this->entry->create(
            $staff, $data['publisher_type'], $data['owner_user_id'] ?? null, $data['organization_id'] ?? null,
            $data['property_type_id'], $data['purpose_id'],
        );

        return $this->detail($request, $listing, 201);
    }

    /** Step 2 and later corrections: the same fields as the app wizard. */
    public function updateDraft(ListingDraftRequest $request, Listing $listing): JsonResponse
    {
        $staff = $this->staff($request);
        $this->entered($listing);
        $this->publishing->updateDraft($listing, $this->entry->publisherOf($listing), $request->validated());
        $this->audit->record('listing.draft_updated_by_staff', $staff, 'listing', $listing->id, ['fields' => array_keys($request->validated())]);

        return $this->detail($request, $listing);
    }

    /** Step 3: one image per call, 3 to 20 in all (FR-LST-02). */
    public function addImage(Request $request, Listing $listing): JsonResponse
    {
        $staff = $this->staff($request);
        $this->entered($listing);
        $request->validate(['image' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:8192', 'dimensions:min_width=320,min_height=240']]);

        $image = $this->publishing->addImage($listing, $this->entry->publisherOf($listing), $request->file('image'));
        $this->audit->record('listing.image_added_by_staff', $staff, 'listing', $listing->id, ['image_id' => $image->id]);

        return ApiResponse::success($request, ['image' => [
            'id' => $image->id,
            'display_order' => $image->display_order,
            'original_url' => route('api.v1.admin.listings.images.original', ['listing' => $listing->id, 'image' => $image->id]),
        ]], 201);
    }

    public function removeImage(Request $request, Listing $listing, string $image): JsonResponse
    {
        $staff = $this->staff($request);
        $this->entered($listing);
        $this->publishing->removeImage($listing, $this->entry->publisherOf($listing), $image);
        $this->audit->record('listing.image_removed_by_staff', $staff, 'listing', $listing->id, ['image_id' => $image]);

        return ApiResponse::success($request, ['removed' => true]);
    }

    /** The draft's image ids, cover first. */
    public function reorderImages(Request $request, Listing $listing): JsonResponse
    {
        $this->staff($request);
        $this->entered($listing);
        $data = $request->validate(['image_ids' => ['required', 'array', 'min:1', 'max:20'], 'image_ids.*' => ['uuid', 'distinct']]);
        $this->publishing->reorderImages($listing, $this->entry->publisherOf($listing), array_values($data['image_ids']));

        return $this->detail($request, $listing);
    }

    /**
     * Step 4: publishes at once, without the review queue. An owner listing
     * needs `terms_confirmed`: the team read the brokerage terms in force to
     * the owner by phone and the owner accepted them (FR-LST-01 AC-3).
     */
    public function publish(Request $request, Listing $listing): JsonResponse
    {
        $staff = $this->staff($request);
        $this->entered($listing);
        $data = $request->validate([
            'terms_confirmed' => $listing->publisher_type === Listing::PUBLISHER_OWNER ? ['required', 'accepted'] : ['prohibited'],
            'note' => ['required', 'string', 'min:3', 'max:1000'],
        ]);

        $published = $this->entry->publish($listing, $staff, $data['note']);

        return $this->detail($request, $published);
    }

    private function detail(Request $request, Listing $listing, int $status = 200): JsonResponse
    {
        return ApiResponse::success($request, ['listing' => (new StaffListingResource($listing->refresh()))->withDetail()->resolve($request)], $status);
    }

    /** Only listings the team entered accept the staff wizard. */
    private function entered(Listing $listing): void
    {
        abort_if($listing->created_by_staff_id === null, 404);
    }

    private function staff(Request $request): StaffUser
    {
        $staff = $request->user('staff');
        abort_unless($staff instanceof StaffUser, 401);

        return $staff;
    }
}
