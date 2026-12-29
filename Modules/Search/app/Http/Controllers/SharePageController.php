<?php

namespace Modules\Search\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;
use Modules\Investments\Http\Resources\ProjectResource;
use Modules\Investments\Infrastructure\Persistence\Models\Opportunity;
use Modules\Investments\Infrastructure\Persistence\Models\Project;
use Modules\Listings\Infrastructure\Persistence\Models\Listing;
use Modules\Organizations\Http\Resources\OrganizationResource;
use Modules\Organizations\Infrastructure\Persistence\Models\Organization;
use Modules\Organizations\Infrastructure\Persistence\Models\OrganizationCapability;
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

    /** The share link of an investment project (feature:investments). */
    public function project(Request $request, string $project): Response
    {
        $record = Project::query()->publiclyVisible()->whereKey($project)->first();
        if ($record === null) {
            return response()->view('search::unavailable', ['message' => 'هذا المشروع غير متاح حالياً.'], 404);
        }

        return response()->view('search::project', [
            'project' => ProjectResource::for($record, ProjectResource::AUDIENCE_PUBLIC)->resolve($request),
        ]);
    }

    /** The share link of a developer page (Figma 1:17748). */
    public function developer(Request $request, string $organization): Response
    {
        $record = $this->publisher($organization, OrganizationCapability::TYPE_DEVELOPER);
        if ($record === null) {
            return response()->view('search::unavailable', ['message' => 'هذا المطوّر غير متاح حالياً.'], 404);
        }

        return response()->view('search::publisher', [
            'publisher' => (new OrganizationResource($record))->resolve($request),
            'summary' => Project::query()->publiclyVisible()->where('developer_organization_id', $record->id)->count().' مشروع منشور',
        ]);
    }

    /** The share link of an investment company page. */
    public function company(Request $request, string $organization): Response
    {
        $record = $this->publisher($organization, OrganizationCapability::TYPE_INVESTMENT_COMPANY);
        if ($record === null) {
            return response()->view('search::unavailable', ['message' => 'هذه الشركة غير متاحة حالياً.'], 404);
        }

        return response()->view('search::publisher', [
            'publisher' => (new OrganizationResource($record))->resolve($request),
            'summary' => Opportunity::query()->publiclyVisible()->openForInterest()->where('company_organization_id', $record->id)->count().' فرصة منشورة',
        ]);
    }

    /** An active organization approved as the given publisher type, as the public pages require. */
    private function publisher(string $organizationId, string $type): ?Organization
    {
        return Organization::query()->where('account_status', 'active')->whereKey($organizationId)
            ->whereExists(fn ($capability) => $capability->selectRaw('1')->from('organization_capabilities')
                ->whereColumn('organization_capabilities.organization_id', 'organizations.id')
                ->where('organization_capabilities.type', $type)->where('organization_capabilities.status', OrganizationCapability::STATUS_ACTIVE))
            ->first();
    }
}
