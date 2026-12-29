<?php

namespace Modules\Search\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;
use Modules\Listings\Infrastructure\Persistence\Models\Listing;
use Modules\Organizations\Http\Resources\OrganizationResource;
use Modules\Organizations\Infrastructure\Persistence\Models\Organization;
use Modules\Search\Application\Services\ListingSearch;
use Modules\Search\Http\Resources\PublicListingResource;

/**
 * The pages behind a shared link (FR-SRCH-08) when the app is not installed:
 * a short summary with the store buttons. With the app installed, the
 * /.well-known files hand the same link to the app instead.
 */
final class SharePageController extends Controller
{
    public function listing(Request $request, string $reference): Response
    {
        $record = Listing::query()->publiclyVisible()->with(ListingSearch::CARD_RELATIONS)->withReference($reference)->first();
        if ($record === null) {
            return response()->view('search::unavailable', ['message' => 'هذا العقار لم يعد متاحاً.'], 404);
        }

        return response()->view('search::listing', [
            'listing' => (new PublicListingResource($record))->resolve($request),
        ]);
    }

    public function office(Request $request, string $slug): Response
    {
        $organization = Organization::query()->where('account_status', 'active')->where('verification_status', 'verified')
            ->where('slug', $slug)->first();
        if ($organization === null) {
            return response()->view('search::unavailable', ['message' => 'هذا المكتب غير متاح حالياً.'], 404);
        }

        return response()->view('search::office', [
            'office' => (new OrganizationResource($organization))->resolve($request),
            'listingsCount' => Listing::query()->publiclyVisible()->where('organization_id', $organization->id)
                ->where('publisher_type', Listing::PUBLISHER_OFFICE)->count(),
        ]);
    }
}
