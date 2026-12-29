<?php

namespace Modules\Search\Http\Controllers\Api\V1;

use App\Shared\Contracts\AnalyticsRecorder;
use App\Shared\Http\ApiResponse;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Modules\Catalog\Infrastructure\Persistence\Models\Region;
use Modules\Listings\Infrastructure\Persistence\Models\Listing;
use Modules\Organizations\Http\Resources\OrganizationResource;
use Modules\Organizations\Infrastructure\Persistence\Models\Organization;
use Modules\Search\Application\Services\ListingSearch;
use Modules\Search\Http\Resources\PublicListingResource;
use Modules\Search\Http\Resources\PublicOfficeResource;

/**
 * FR-SRCH-10 public office directory and page, and FR-SRCH-05 direct office
 * contact.
 */
final class PublicOfficeController extends Controller
{
    use MarksFavorites;

    public function __construct(private AnalyticsRecorder $analytics) {}

    /**
     * The office directory: every office the public page would show, badge
     * holders first, then the offices with the most visible listings. A
     * governorate filter includes the offices of the regions beneath it.
     */
    public function index(Request $request): JsonResponse
    {
        $activeRegion = Rule::exists('catalog_regions', 'id')->where('is_active', true);
        $filters = $request->validate([
            'region_id' => ['sometimes', 'uuid', $activeRegion],
            'governorate_id' => ['sometimes', 'uuid', $activeRegion],
            'q' => ['sometimes', 'string', 'min:2', 'max:100'],
            'per_page' => ['sometimes', 'integer', 'between:1,50'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ]);
        $at = CarbonImmutable::now();

        $query = $this->publicOffices()
            ->select(['organizations.id', 'organizations.slug', 'organizations.commercial_name', 'organizations.logo_path', 'organizations.cover_path', 'organizations.region_id', 'organizations.created_at'])
            ->addSelect(['listings_count' => Listing::query()->selectRaw('count(*)')->publiclyVisible($at)
                ->whereColumn('listings.organization_id', 'organizations.id')->where('listings.publisher_type', Listing::PUBLISHER_OFFICE)])
            /**
             * Ordering only; the card's badge comes from the entitlement
             * contract. This mirrors it in SQL so the page can be sorted:
             * the newest active subscription, inside its window, with the badge.
             */
            ->selectRaw(
                'case when exists (select 1 from subscriptions as badge where badge.id = (select latest.id from subscriptions as latest where latest.organization_id = organizations.id and latest.status = ? order by latest.created_at desc limit 1) and badge.includes_verified_badge = ? and (badge.starts_at is null or badge.starts_at <= ?) and (badge.ends_at is null or badge.ends_at > ?)) then 1 else 0 end as badge_rank',
                ['active', true, $at, $at],
            );

        if (isset($filters['region_id'])) {
            $query->where('organizations.region_id', $filters['region_id']);
        } elseif (isset($filters['governorate_id'])) {
            $governorateId = (string) $filters['governorate_id'];
            $query->whereIn('organizations.region_id', [$governorateId, ...Region::query()->where('parent_id', $governorateId)->pluck('id')->all()]);
        }
        if (isset($filters['q'])) {
            $query->where('organizations.commercial_name', 'like', '%'.addcslashes(trim((string) $filters['q']), '%_\\').'%');
        }

        $page = $query->orderByDesc('badge_rank')->orderByDesc('listings_count')
            ->orderBy('organizations.commercial_name')->orderBy('organizations.id')
            ->paginate((int) ($filters['per_page'] ?? 20))->withQueryString();

        $regionIds = $page->getCollection()->pluck('region_id')->filter()->unique()->values()->all();
        $regions = $regionIds === [] ? collect() : Region::query()->with('parent')->whereIn('id', $regionIds)->get()->keyBy('id');
        $page->getCollection()->each(fn (Organization $office) => $office->setRelation('region', $regions->get((string) $office->getAttribute('region_id'))));

        return ApiResponse::success($request, [
            'items' => PublicOfficeResource::collection($page->getCollection())->resolve($request),
            'pagination' => ['current_page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'last_page' => $page->lastPage()],
        ]);
    }

    /**
     * A stable, shareable page per active office with its visible listings
     * only: listings hidden for an expired package or unconfirmed
     * availability are excluded (AC-2).
     */
    public function show(Request $request, string $slug): JsonResponse
    {
        $request->validate(['page' => ['sometimes', 'integer', 'min:1']]);
        $organization = $this->publicOffices()->where('slug', $slug)->first();
        abort_if($organization === null, 404);

        $page = Listing::query()->publiclyVisible()->with(ListingSearch::CARD_RELATIONS)
            ->where('organization_id', $organization->id)->where('publisher_type', Listing::PUBLISHER_OFFICE)
            ->orderByRaw('case when featured_until is not null and featured_until > ? then 0 else 1 end', [now()])
            ->orderByDesc('published_at')->orderBy('id')->paginate(20);

        $this->markFavorites($request, $page->getCollection()->all());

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
        $shareUrl = rtrim((string) config('inside.share_base_url'), '/').'/p/'.$record->reference;
        // AC-2: the WhatsApp message carries the listing number and link.
        $message = 'مرحبًا، أستفسر عن العقار رقم '.$record->reference.' '.$shareUrl;

        return ApiResponse::success($request, ['contact' => $this->contactFor($organization, $data['channel'], $message, $record->id)]);
    }

    /**
     * FR-SRCH-05 / FR-SRCH-10: the call and WhatsApp buttons on the office page
     * itself. The click is counted with the same metric as a listing's buttons,
     * without a listing, and the WhatsApp message carries the office page link.
     */
    public function officeContact(Request $request, string $slug): JsonResponse
    {
        $data = $request->validate(['channel' => ['required', Rule::in(['call', 'whatsapp'])]]);
        $organization = $this->publicOffices()->where('slug', $slug)->first();
        abort_if($organization === null, 404);

        $shareUrl = rtrim((string) config('inside.share_base_url'), '/').'/offices/'.$organization->slug;
        $message = 'مرحبًا، أتواصل معكم عبر Inside '.$shareUrl;

        return ApiResponse::success($request, ['contact' => $this->contactFor($organization, $data['channel'], $message, null)]);
    }

    /**
     * The number to dial or message, counted as one contact click. WhatsApp
     * goes to the office's WhatsApp line when it has one.
     *
     * @return array{channel: string, phone: string|null, whatsapp_message: string|null, whatsapp_url: string|null}
     */
    private function contactFor(Organization $organization, string $channel, string $whatsappMessage, ?string $listingId): array
    {
        $numbers = is_array($organization->contact_numbers) ? array_values($organization->contact_numbers) : [];
        $whatsappNumber = $organization->getAttribute('whatsapp_number');
        $phone = $channel === 'whatsapp' && is_string($whatsappNumber) && $whatsappNumber !== ''
            ? $whatsappNumber
            : ($numbers[0] ?? null);
        $message = $channel === 'whatsapp' ? $whatsappMessage : null;
        $digits = $phone !== null ? (string) preg_replace('/\D+/', '', $phone) : '';

        $this->analytics->record('listing.contact_clicked', 'contact:'.Str::uuid(), [
            'channel' => $channel,
            'organization_id' => $organization->id,
            'listing_id' => $listingId,
            'source' => $listingId === null ? 'office_page' : 'listing',
        ], $listingId ?? $organization->id);

        return [
            'channel' => $channel,
            'phone' => $phone,
            'whatsapp_message' => $message,
            'whatsapp_url' => $message !== null && $digits !== '' ? 'https://wa.me/'.$digits.'?text='.rawurlencode($message) : null,
        ];
    }

    /**
     * The one rule for which offices the public may see: active and verified.
     * The directory and the office page both start from it.
     *
     * @return Builder<Organization>
     */
    private function publicOffices(): Builder
    {
        return Organization::query()->where('organizations.account_status', 'active')->where('organizations.verification_status', 'verified');
    }
}
