<?php

namespace Modules\Brokerage\Http\Controllers\Api\V1;

use App\Shared\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Brokerage\Http\Resources\BrokerageConsentResource;
use Modules\Brokerage\Infrastructure\Persistence\Models\BrokerageConsent;
use Modules\Identity\Http\Resources\StaffCustomerResource;
use Modules\Identity\Infrastructure\Persistence\Models\User;

/**
 * UC-47 A1: the consent register across every terms version, searched by
 * owner or by listing. Each submitted listing revision points at the consent
 * its owner gave, so a listing search shows the version(s) the listing was
 * published under and when the owner accepted them.
 */
final class BrokerageConsentRegisterController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'user_id' => ['sometimes', 'uuid'],
            'listing_id' => ['sometimes', 'uuid'],
            'listing_reference' => ['sometimes', 'string', 'max:32'],
            'terms_version_id' => ['sometimes', 'uuid'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ]);

        $query = BrokerageConsent::query()->orderByDesc('accepted_at')->orderByDesc('id');
        foreach (['user_id', 'terms_version_id'] as $column) {
            if (isset($filters[$column])) {
                $query->where($column, $filters[$column]);
            }
        }
        if (isset($filters['listing_id']) || isset($filters['listing_reference'])) {
            $query->whereIn('id', DB::table('listing_revisions')
                ->join('listings', 'listings.id', '=', 'listing_revisions.listing_id')
                ->whereNotNull('listing_revisions.brokerage_consent_id')
                ->when(isset($filters['listing_id']), fn ($revisions) => $revisions->where('listings.id', $filters['listing_id']))
                ->when(isset($filters['listing_reference']), fn ($revisions) => $revisions->where('listings.reference', $filters['listing_reference']))
                ->select('listing_revisions.brokerage_consent_id'));
        }

        $page = $query->paginate((int) ($filters['per_page'] ?? 25));
        /** @var Collection<int, BrokerageConsent> $consents */
        $consents = collect($page->items());
        $owners = User::query()->whereIn('id', $consents->pluck('user_id')->unique())->get()->keyBy('id');
        $listings = $this->listingsByConsent($consents->pluck('id')->all());

        return ApiResponse::success($request, [
            'items' => $consents->map(fn (BrokerageConsent $consent): array => [
                ...(new BrokerageConsentResource($consent))->withStaffEvidence()->resolve($request),
                'owner' => $this->owner($owners->get($consent->user_id)),
                'listings' => $listings[$consent->id] ?? [],
            ])->values()->all(),
            'pagination' => ['current_page' => $page->currentPage(), 'per_page' => $page->perPage(),
                'total' => $page->total(), 'last_page' => $page->lastPage()],
        ]);
    }

    /**
     * The listings whose submitted revisions cite each consent.
     *
     * @param  list<string>  $consentIds
     * @return array<string, list<array{id: string, reference: string}>>
     */
    private function listingsByConsent(array $consentIds): array
    {
        if ($consentIds === []) {
            return [];
        }

        $grouped = [];
        DB::table('listing_revisions')
            ->join('listings', 'listings.id', '=', 'listing_revisions.listing_id')
            ->whereIn('listing_revisions.brokerage_consent_id', $consentIds)
            ->select('listing_revisions.brokerage_consent_id', 'listings.id', 'listings.reference')
            ->distinct()->orderBy('listings.reference')->get()
            ->each(function (object $row) use (&$grouped): void {
                $grouped[$row->brokerage_consent_id][] = ['id' => $row->id, 'reference' => $row->reference];
            });

        return $grouped;
    }

    /** @return array{id: string, display_name: string|null, phone_masked: string}|null */
    private function owner(?User $user): ?array
    {
        if ($user === null) {
            return null;
        }

        return ['id' => $user->id, 'display_name' => $user->display_name, 'phone_masked' => StaffCustomerResource::mask($user->phone)];
    }
}
