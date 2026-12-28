<?php

namespace Modules\PropertyRequests\Tests\Feature;

use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Catalog\Infrastructure\Persistence\Models\PropertyPurpose;
use Modules\Catalog\Infrastructure\Persistence\Models\PropertyType;
use Modules\Catalog\Infrastructure\Persistence\Models\Region;
use Modules\Identity\Infrastructure\Persistence\Models\StaffUser;
use Modules\Identity\Infrastructure\Persistence\Models\User;
use Modules\Listings\Domain\Events\ListingPublished;
use Modules\PropertyRequests\Infrastructure\Persistence\Models\PropertyRequest;
use Tests\TestCase;

/**
 * The mobile "my requests" and request-detail screens: the open-request
 * allowance, the optional minimum budget, display labels and stages, offer
 * reasons and sender, matched-listing labels and the digest deep link.
 */
class MobileRequestPresentationTest extends TestCase
{
    use PropertyRequestTestHelpers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRequestFixtures();
    }

    public function test_my_requests_summarises_the_open_request_allowance(): void
    {
        $seeker = $this->seeker();
        $this->actingAsSeeker($seeker);
        $this->getJson('/api/v1/mobile/requests')->assertOk()
            ->assertJsonPath('data.summary.open_count', 0)
            ->assertJsonPath('data.summary.open_limit', PropertyRequest::MAX_OPEN_PER_SEEKER)
            ->assertJsonPath('data.summary.can_create', true);

        $ids = [];
        for ($i = 0; $i < PropertyRequest::MAX_OPEN_PER_SEEKER; $i++) {
            $ids[] = $this->submitRequest($seeker);
        }
        // Another seeker's requests never count against this allowance.
        $this->submitRequest($this->seeker());

        $this->actingAsSeeker($seeker);
        $this->getJson('/api/v1/mobile/requests')->assertOk()
            ->assertJsonCount(3, 'data.items')
            ->assertJsonPath('data.summary.open_count', 3)
            ->assertJsonPath('data.summary.can_create', false);

        $this->postJson('/api/v1/mobile/requests/'.$ids[0].'/close', ['reason' => 'found_elsewhere'])->assertOk();
        $this->getJson('/api/v1/mobile/requests')->assertOk()
            ->assertJsonCount(3, 'data.items')
            ->assertJsonPath('data.summary.open_count', 2)
            ->assertJsonPath('data.summary.can_create', true);
    }

    public function test_the_minimum_budget_is_optional_and_defaults_to_zero(): void
    {
        $this->actingAsSeeker($this->seeker());
        $payload = $this->requestPayload();
        unset($payload['budget_min']);

        $id = $this->postJson('/api/v1/mobile/requests', $payload)->assertCreated()
            ->assertJsonPath('data.request.criteria.budget.min', '0.0000')
            ->assertJsonPath('data.request.criteria.budget.max', '120000.0000')
            ->json('data.request.id');
        $this->postJson('/api/v1/mobile/requests', ['budget_min' => null] + $payload)->assertCreated()
            ->assertJsonPath('data.request.criteria.budget.min', '0.0000');

        // An edit still sets, keeps or clears it, and the range must stay ordered.
        $this->patchJson('/api/v1/mobile/requests/'.$id, ['budget_min' => '50000'])->assertOk()
            ->assertJsonPath('data.request.criteria.budget.min', '50000.0000');
        $this->patchJson('/api/v1/mobile/requests/'.$id, ['description' => 'Near a school'])->assertOk()
            ->assertJsonPath('data.request.criteria.budget.min', '50000.0000');
        $this->patchJson('/api/v1/mobile/requests/'.$id, ['budget_min' => '130000'])->assertUnprocessable()
            ->assertJsonValidationErrors(['budget_max'], 'error.details');
        $this->patchJson('/api/v1/mobile/requests/'.$id, ['budget_min' => null])->assertOk()
            ->assertJsonPath('data.request.criteria.budget.min', '0.0000');
        $this->postJson('/api/v1/mobile/requests', ['budget_min' => 'abc'] + $payload)->assertUnprocessable()
            ->assertJsonValidationErrors(['budget_min'], 'error.details');
    }

    public function test_a_request_carries_labels_stage_activity_and_match_count(): void
    {
        $neighborhood = $this->neighborhoodIn();
        $seeker = $this->seeker();
        $id = $this->submitRequest($seeker, ['region_id' => $this->regionId(), 'neighborhood_id' => $neighborhood->id]);

        $this->actingAsSeeker($seeker);
        $request = $this->getJson('/api/v1/mobile/requests/'.$id)->assertOk()
            ->assertJsonPath('data.request.status', PropertyRequest::STATUS_PENDING_REVIEW)
            ->assertJsonPath('data.request.stage', 'under_review')
            ->assertJsonPath('data.request.labels.property_type', $this->typeLabel('apartment'))
            ->assertJsonPath('data.request.labels.purpose', $this->purposeLabel('sale'))
            ->assertJsonPath('data.request.labels.region', $this->regionLabel('damascus-mazzeh'))
            ->assertJsonPath('data.request.labels.neighborhood', [
                'id' => $neighborhood->id, 'name_ar' => 'حي mazzeh-villas', 'name_en' => 'Neighborhood mazzeh-villas',
            ])
            ->assertJsonPath('data.request.matches_count', 0)
            ->assertJsonPath('data.request.continuation_asked_at', null)
            ->json('data.request');
        $this->assertNotNull($request['last_activity_at']);

        $matching = $this->listing(['neighborhood_id' => $neighborhood->id]);
        $alsoMatching = $this->listing(['neighborhood_id' => $neighborhood->id, 'price_amount' => '110000.0000']);
        $this->acceptAsAdmin($id);
        $this->actingAsSeeker($seeker);
        $this->getJson('/api/v1/mobile/requests')->assertOk()
            ->assertJsonPath('data.items.0.stage', 'searching')
            ->assertJsonPath('data.items.0.matches_count', 2)
            ->assertJsonPath('data.items.0.new_matches_count', 2);

        // A listing that left the public scope no longer counts, as in the match list.
        $alsoMatching->forceFill(['hidden_at' => now()])->save();
        $this->getJson('/api/v1/mobile/requests/'.$id)->assertOk()->assertJsonPath('data.request.matches_count', 1);
        $this->getJson('/api/v1/mobile/requests/'.$id.'/matches')->assertOk()
            ->assertJsonPath('data.pagination.total', 1)
            ->assertJsonPath('data.items.0.listing.id', $matching->id);
    }

    public function test_a_rejected_request_shows_its_reason_label(): void
    {
        $seeker = $this->seeker();
        $id = $this->submitRequest($seeker);
        $this->signInAs('admin');
        $this->postJson('/api/v1/admin/requests/'.$id.'/reject', ['reason_code' => 'duplicate'])->assertOk();

        $this->actingAsSeeker($seeker);
        $this->getJson('/api/v1/mobile/requests/'.$id)->assertOk()
            ->assertJsonPath('data.request.stage', 'rejected')
            ->assertJsonPath('data.request.rejection.reason_code', 'duplicate')
            ->assertJsonPath('data.request.rejection.reason_label', ['ar' => 'طلب مكرر', 'en' => 'Duplicate request']);

        // The notification still uses the same wording.
        $data = json_decode((string) DB::table('notifications_inbox')->where('recipient_id', $seeker->id)
            ->where('type', 'request.rejected')->value('data'), true);
        $this->assertSame('طلب مكرر', $data['reason_ar']);
    }

    public function test_the_list_loads_catalog_labels_once_for_all_rows(): void
    {
        $seeker = $this->seeker();
        $this->submitRequest($seeker);
        $this->submitRequest($seeker, ['property_type_id' => $this->typeId('villa')]);
        $this->submitRequest($seeker, ['property_type_id' => $this->typeId('office'), 'region_id' => $this->regionId('damascus')]);
        $this->app->forgetScopedInstances();

        $typeQueries = 0;
        DB::listen(function (QueryExecuted $query) use (&$typeQueries): void {
            if (str_contains($query->sql, 'catalog_property_types')) {
                $typeQueries++;
            }
        });

        $this->actingAsSeeker($seeker);
        $items = $this->getJson('/api/v1/mobile/requests')->assertOk()->json('data.items');
        $this->assertEqualsCanonicalizing(['apartment', 'villa', 'office'], array_map(fn (array $item): string => $item['labels']['property_type']['code'], $items));
        $this->assertSame(1, $typeQueries);
    }

    public function test_not_suitable_accepts_an_optional_reason_code(): void
    {
        [$id, $seeker, $offerIds] = $this->requestWithOffers(2);
        $this->actingAsSeeker($seeker);
        $respond = fn (string $offerId, array $body) => $this->postJson('/api/v1/mobile/requests/'.$id.'/offers/'.$offerId.'/response', $body);

        $respond($offerIds[0], ['response' => 'want_viewing', 'reason_code' => 'price'])->assertUnprocessable()
            ->assertJsonValidationErrors(['reason_code'], 'error.details');
        $respond($offerIds[0], ['response' => 'not_suitable', 'reason_code' => 'weather'])->assertUnprocessable()
            ->assertJsonValidationErrors(['reason_code'], 'error.details');

        $respond($offerIds[0], ['response' => 'not_suitable', 'reason_code' => 'price', 'reason' => 'Above what I can pay'])->assertOk()
            ->assertJsonPath('data.offer.response', 'not_suitable')
            ->assertJsonPath('data.offer.response_reason_code', 'price')
            ->assertJsonPath('data.offer.response_reason', 'Above what I can pay');
        $this->assertDatabaseHas('property_request_offers', ['id' => $offerIds[0], 'response_reason_code' => 'price']);

        // The reasons are optional.
        $respond($offerIds[1], ['response' => 'not_suitable'])->assertOk()
            ->assertJsonPath('data.offer.response_reason_code', null);

        $timeline = $this->getJson('/api/v1/mobile/requests/'.$id)->assertOk()->json('data.timeline');
        $responded = array_values(array_filter($timeline, fn (array $event): bool => $event['event_type'] === 'offer.responded'));
        $this->assertSame('price', $responded[0]['payload']['reason_code']);
    }

    public function test_an_offer_names_its_sender_by_first_name_only(): void
    {
        [$id, $seeker, $offerIds, $sender] = $this->requestWithOffers(1, 'سارة محمد الأحمد');

        $this->actingAsSeeker($seeker);
        $response = $this->getJson('/api/v1/mobile/requests/'.$id.'/offers')->assertOk()
            ->assertJsonPath('data.items.0.id', $offerIds[0])
            ->assertJsonPath('data.items.0.sender', ['first_name' => 'سارة'])
            ->assertJsonPath('data.items.0.note', 'Close to your work');
        $content = (string) $response->getContent();
        $this->assertStringNotContainsString('الأحمد', $content);
        $this->assertStringNotContainsString($sender->id, $content);

        $this->signIn($sender);
        $this->getJson('/api/v1/admin/requests/'.$id)->assertOk()
            ->assertJsonPath('data.offers.0.sender.first_name', 'سارة')
            ->assertJsonPath('data.offers.0.sent_by', $sender->id);
    }

    public function test_offered_and_matched_listings_carry_labels_and_the_rent_period(): void
    {
        $seeker = $this->seeker();
        $id = $this->submitRequest($seeker);
        $forSale = $this->listing();
        $forRent = $this->listing(['purpose_id' => $this->purposeId('rent'), 'price_amount' => '500.0000']);
        $admin = $this->acceptAsAdmin($id);
        $this->signIn($admin);
        $this->postJson('/api/v1/admin/requests/'.$id.'/offers', ['listing_ids' => [$forSale->id, $forRent->id]])->assertCreated()
            ->assertJsonPath('data.offers.0.listing.region', $this->regionLabel('damascus-mazzeh'));

        $this->actingAsSeeker($seeker);
        $items = $this->getJson('/api/v1/mobile/requests/'.$id.'/offers')->assertOk()->json('data.items');
        $offers = array_combine(array_column(array_column($items, 'listing'), 'id'), $items);
        $this->assertSame('monthly', $offers[$forRent->id]['listing']['price']['period']);
        $this->assertSame('rent', $offers[$forRent->id]['listing']['purpose']['code']);
        $this->assertNull($offers[$forSale->id]['listing']['price']['period']);
        $this->assertSame($this->typeLabel('apartment'), $offers[$forSale->id]['listing']['property_type']);
        $this->assertSame($this->purposeLabel('rent'), $offers[$forRent->id]['listing']['purpose']);
        $this->assertSame($this->regionLabel('damascus-mazzeh'), $offers[$forSale->id]['listing']['region']);
        $this->assertNull($offers[$forSale->id]['listing']['neighborhood']);

        $this->getJson('/api/v1/mobile/requests/'.$id.'/matches')->assertOk()
            ->assertJsonPath('data.items.0.listing.id', $forSale->id)
            ->assertJsonPath('data.items.0.listing.purpose.code', 'sale')
            ->assertJsonPath('data.items.0.listing.price.period', null)
            ->assertJsonPath('data.items.0.listing.property_type', $this->typeLabel('apartment'));
    }

    public function test_the_digest_links_to_its_single_request(): void
    {
        $seeker = $this->seeker();
        $id = $this->submitRequest($seeker);
        $this->acceptAsAdmin($id);
        $listing = $this->listing();
        event(new ListingPublished($listing->id, (string) $listing->id, true));

        $this->artisan('property-requests:send-match-digests')->assertSuccessful();

        $this->actingAsSeeker($seeker);
        $reference = PropertyRequest::query()->findOrFail($id)->reference;
        $this->getJson('/api/v1/mobile/notifications')->assertOk()
            ->assertJsonPath('data.items.0.type', 'request.matches_digest')
            ->assertJsonPath('data.items.0.data.count', 1)
            ->assertJsonPath('data.items.0.title.ar', 'عقار جديد يطابق طلبك')
            ->assertJsonPath('data.items.0.title.en', '1 new property matches your request')
            ->assertJsonPath('data.items.0.data.request_ids', [$id])
            ->assertJsonPath('data.items.0.data.request_id', $id)
            ->assertJsonPath('data.items.0.data.reference', $reference);
    }

    public function test_a_digest_over_several_requests_lists_them_all(): void
    {
        $seeker = $this->seeker();
        $first = $this->submitRequest($seeker);
        $second = $this->submitRequest($seeker, ['region_id' => $this->regionId('damascus')]);
        $this->acceptAsAdmin($first);
        $this->postJson('/api/v1/admin/requests/'.$second.'/accept')->assertOk();
        $listing = $this->listing();
        event(new ListingPublished($listing->id, (string) $listing->id, true));

        $this->artisan('property-requests:send-match-digests')->assertSuccessful();

        $this->actingAsSeeker($seeker);
        $data = $this->getJson('/api/v1/mobile/notifications')->assertOk()
            ->assertJsonPath('data.items.0.type', 'request.matches_digest')
            ->assertJsonPath('data.items.0.data.count', 2)
            // One property matching two requests is one new property.
            ->assertJsonPath('data.items.0.title.ar', 'عقار جديد يطابق طلباتك')
            ->json('data.items.0.data');
        $this->assertEqualsCanonicalizing([$first, $second], $data['request_ids']);
        $this->assertArrayNotHasKey('request_id', $data);
        $this->assertArrayNotHasKey('reference', $data);
    }

    /** @return array{id: string, code: string, name_ar: string, name_en: string} */
    private function typeLabel(string $code): array
    {
        $type = PropertyType::query()->where('code', $code)->firstOrFail();

        return ['id' => $type->id, 'code' => $code, 'name_ar' => $type->name_ar, 'name_en' => $type->name_en];
    }

    /** @return array{id: string, code: string, name_ar: string, name_en: string} */
    private function purposeLabel(string $code): array
    {
        $purpose = PropertyPurpose::query()->where('code', $code)->firstOrFail();

        return ['id' => $purpose->id, 'code' => $code, 'name_ar' => $purpose->name_ar, 'name_en' => $purpose->name_en];
    }

    /** @return array{id: string, name_ar: string, name_en: string} */
    private function regionLabel(string $code): array
    {
        $region = Region::query()->where('code', $code)->firstOrFail();

        return ['id' => $region->id, 'name_ar' => $region->name_ar, 'name_en' => $region->name_en];
    }

    /**
     * An accepted request with offers sent by a named admin.
     *
     * @return array{0: string, 1: User, 2: list<string>, 3: StaffUser}
     */
    private function requestWithOffers(int $count, string $senderName = 'Sara Haddad'): array
    {
        $seeker = $this->seeker();
        $id = $this->submitRequest($seeker);
        $listingIds = [];
        for ($i = 0; $i < $count; $i++) {
            $listingIds[] = $this->listing()->id;
        }
        $this->acceptAsAdmin($id);

        $sender = $this->staffWithRole('admin');
        $sender->forceFill(['full_name' => $senderName])->save();
        $this->signIn($sender);
        $offerIds = array_column($this->postJson('/api/v1/admin/requests/'.$id.'/offers', [
            'listing_ids' => $listingIds, 'note' => 'Close to your work',
        ])->assertCreated()->json('data.offers'), 'id');

        return [$id, $seeker, $offerIds, $sender];
    }
}
