<?php

namespace Modules\Search\Http\Controllers\Api\V1;

use App\Shared\Contracts\AnalyticsRecorder;
use App\Shared\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Modules\Listings\Infrastructure\Persistence\Models\Listing;
use Modules\Organizations\Http\Resources\OrganizationResource;
use Modules\Organizations\Infrastructure\Persistence\Models\Organization;
use Modules\Search\Http\Resources\PublicListingResource;

/**
 * FR-SRCH-10 public office page and FR-SRCH-05 direct office contact.
 */
final class PublicOfficeController extends Controller
{
    public function __construct(private AnalyticsRecorder $analytics) {}

    /**
     * A stable, shareable page per active office with its visible listings
     * only: listings hidden for an expired package or unconfirmed
     * availability are excluded (AC-2).
     */
    public function show(Request $request, string $slug): JsonResponse
    {
        $request->validate(['page' => ['sometimes', 'integer', 'min:1']]);
        $organization = Organization::query()->where('slug', $slug)
            ->where('account_status', 'active')->where('verification_status', 'verified')->first();
        abort_if($organization === null, 404);

        $page = Listing::query()->publiclyVisible()->with(['images', 'organization'])
            ->where('organization_id', $organization->id)->where('publisher_type', Listing::PUBLISHER_OFFICE)
            ->orderByRaw('case when featured_until is not null and featured_until > ? then 0 else 1 end', [now()])
            ->orderByDesc('published_at')->orderBy('id')->paginate(20);

        return ApiResponse::success($request, [
            'office' => (new OrganizationResource($organization))->resolve($request)
                + ['share_url' => rtrim((string) config('inside.share_base_url'), '/').'/offices/'.$organization->slug],
            'listings' => PublicListingResource::collection($page->getCollection())->resolve($request),
            'pagination' => ['current_page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'last_page' => $page->lastPage()],
        ]);
    }

    /**
     * FR-SRCH-05: call or WhatsApp an office directly from its listing. The
     * click is counted for metrics (AC-3) without recording any call content
     * or caller identity. Owner listings are contacted through an inquiry.
     */
    public function contact(Request $request, string $listing): JsonResponse
    {
        $data = $request->validate(['channel' => ['required', Rule::in(['call', 'whatsapp'])]]);
        $record = Listing::query()->publiclyVisible()->find($listing);
        abort_if($record === null || ! $record->isOfficeListing(), 404);

        $organization = Organization::query()->findOrFail($record->organization_id);
        $numbers = is_array($organization->contact_numbers) ? array_values($organization->contact_numbers) : [];
        $phone = $numbers[0] ?? null;
        $shareUrl = rtrim((string) config('inside.share_base_url'), '/').'/listings/'.$record->reference;

        $this->analytics->record('listing.contact_clicked', 'contact:'.Str::uuid(), [
            'channel' => $data['channel'],
            'organization_id' => $organization->id,
            'listing_id' => $record->id,
        ], $record->id);

        return ApiResponse::success($request, ['contact' => [
            'channel' => $data['channel'],
            'phone' => $phone,
            // AC-2: the WhatsApp message carries the listing number and link.
            'whatsapp_message' => $data['channel'] === 'whatsapp'
                ? 'مرحبًا، أستفسر عن العقار رقم '.$record->reference.' '.$shareUrl
                : null,
        ]]);
    }
}
