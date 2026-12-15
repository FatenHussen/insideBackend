<?php

namespace Modules\PropertyRequests\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\PropertyRequests\Infrastructure\Persistence\Models\PropertyRequest;
use Tests\TestCase;

/**
 * FR-REQ-01/02/03, UC-12/13: submission, validation, the open-request limit,
 * editing and closing, and the seeker-only record scope.
 */
class SeekerRequestTest extends TestCase
{
    use PropertyRequestTestHelpers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRequestFixtures();
    }

    public function test_seeker_submits_a_request_that_gets_a_reference_and_pending_review(): void
    {
        $seeker = $this->seeker();
        $this->actingAsSeeker($seeker);

        $response = $this->postJson('/api/v1/mobile/requests', $this->requestPayload([
            'area_sqm' => 120, 'floor' => 3, 'finishing' => 'deluxe', 'furnishing' => 'semi_furnished',
            'legal_status' => 'Green title deed',
        ]))->assertCreated()
            ->assertJsonPath('data.request.status', PropertyRequest::STATUS_PENDING_REVIEW)
            ->assertJsonPath('data.request.criteria.budget.min', '80000.0000')
            ->assertJsonPath('data.request.criteria.budget.currency', 'USD')
            ->assertJsonPath('data.request.criteria.finishing', 'deluxe')
            ->assertJsonPath('data.request.criteria.rent_duration_months', null);

        $this->assertMatchesRegularExpression('/^REQ-\d{6}-[2-9A-Z]{6}$/', (string) $response->json('data.request.reference'));
        $id = (string) $response->json('data.request.id');
        $this->assertDatabaseHas('property_requests', ['id' => $id, 'seeker_user_id' => $seeker->id, 'status' => 'pending_review']);
        $this->assertDatabaseHas('property_request_events', ['request_id' => $id, 'event_type' => 'request.submitted']);
        $this->assertSame(1, $this->analyticsCount('request.submitted', $id));

        $this->getJson('/api/v1/mobile/requests')->assertOk()
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.id', $id)
            ->assertJsonPath('data.items.0.offers_count', 0);
    }

    public function test_mandatory_fields_and_illogical_values_are_rejected(): void
    {
        $this->actingAsSeeker($this->seeker());

        // The minimum budget is optional: the request form asks only for a ceiling.
        $this->postJson('/api/v1/mobile/requests', [])->assertUnprocessable()
            ->assertJsonValidationErrors(['purpose_id', 'property_type_id', 'region_id', 'neighborhood_id', 'budget_max', 'budget_currency'], 'error.details')
            ->assertJsonMissingValidationErrors(['budget_min'], 'error.details');

        $invalid = [
            'region_id' => ['region_id' => null],
            'area_sqm' => ['area_sqm' => -20],
            'budget_max' => ['budget_min' => '200000', 'budget_max' => '100000'],
            'budget_currency' => ['budget_currency' => 'EUR'],
            'furnishing' => ['furnishing' => 'luxury'],
            'rent_duration_months' => ['rent_duration_months' => 12],
            'status' => ['status' => 'searching'],
        ];
        foreach ($invalid as $field => $overrides) {
            $this->postJson('/api/v1/mobile/requests', array_merge($this->requestPayload(), $overrides))
                ->assertUnprocessable()->assertJsonValidationErrors([$field], 'error.details');
        }

        // FR-REQ-01 AC-2: the rent duration belongs to a rent request.
        $this->postJson('/api/v1/mobile/requests', $this->requestPayload(['purpose_id' => $this->purposeId('rent'), 'rent_duration_months' => 12]))
            ->assertCreated()->assertJsonPath('data.request.criteria.rent_duration_months', 12);
    }

    public function test_a_neighborhood_alone_is_enough_and_must_lie_inside_a_chosen_region(): void
    {
        $neighborhood = $this->neighborhoodIn();
        $this->actingAsSeeker($this->seeker());

        $payload = $this->requestPayload(['neighborhood_id' => $neighborhood->id]);
        unset($payload['region_id']);
        $this->postJson('/api/v1/mobile/requests', $payload)->assertCreated()
            ->assertJsonPath('data.request.criteria.neighborhood_id', $neighborhood->id)
            ->assertJsonPath('data.request.criteria.region_id', $this->regionId());

        $this->postJson('/api/v1/mobile/requests', $this->requestPayload([
            'neighborhood_id' => $neighborhood->id, 'region_id' => $this->regionId('aleppo-city'),
        ]))->assertUnprocessable()->assertJsonValidationErrors(['neighborhood_id'], 'error.details');
    }

    public function test_three_open_requests_is_the_limit_and_rejected_closed_and_merged_do_not_count(): void
    {
        $seeker = $this->seeker();
        $first = $this->submitRequest($seeker);
        $second = $this->submitRequest($seeker);
        $this->submitRequest($seeker);

        $this->postJson('/api/v1/mobile/requests', $this->requestPayload())->assertStatus(409)
            ->assertJsonPath('error.code', 'OPEN_REQUEST_LIMIT_REACHED');
        $this->assertSame(3, PropertyRequest::query()->where('seeker_user_id', $seeker->id)->count());

        // A rejected request frees a slot.
        $this->signInAs('admin');
        $this->postJson('/api/v1/admin/requests/'.$first.'/reject', ['reason_code' => 'incomplete_data'])->assertOk();
        $fourth = $this->submitRequest($seeker);
        $this->postJson('/api/v1/mobile/requests', $this->requestPayload())->assertStatus(409);

        // A closed request frees a slot.
        $this->postJson('/api/v1/mobile/requests/'.$second.'/close', ['reason' => 'found_elsewhere'])->assertOk();
        $fifth = $this->submitRequest($seeker);
        $this->postJson('/api/v1/mobile/requests', $this->requestPayload())->assertStatus(409);

        // GAP-003: a merged duplicate is closed and frees a slot too.
        $this->signInAs('admin');
        $this->postJson('/api/v1/admin/requests/'.$fifth.'/merge', ['target_request_id' => $fourth])->assertOk();
        $this->assertDatabaseHas('property_requests', [
            'id' => $fifth, 'status' => 'closed', 'closure_reason' => 'merged', 'merged_into_id' => $fourth,
        ]);
        $this->submitRequest($seeker);
        $this->postJson('/api/v1/mobile/requests', $this->requestPayload())->assertStatus(409)
            ->assertJsonPath('error.code', 'OPEN_REQUEST_LIMIT_REACHED');

        $this->assertSame(3, PropertyRequest::query()->where('seeker_user_id', $seeker->id)->open()->count());
    }

    public function test_another_seeker_cannot_read_or_change_a_request(): void
    {
        $owner = $this->seeker();
        $id = $this->submitRequest($owner);

        $this->actingAsSeeker($this->seeker());
        $this->getJson('/api/v1/mobile/requests/'.$id)->assertNotFound();
        $this->patchJson('/api/v1/mobile/requests/'.$id, ['rooms' => 5])->assertNotFound();
        $this->postJson('/api/v1/mobile/requests/'.$id.'/close', ['reason' => 'found_elsewhere'])->assertNotFound();
        $this->getJson('/api/v1/mobile/requests/'.$id.'/matches')->assertNotFound();
        $this->getJson('/api/v1/mobile/requests/'.$id.'/offers')->assertNotFound();
        $this->postJson('/api/v1/mobile/requests/'.$id.'/continuation', ['still_searching' => true])->assertNotFound();
        $this->getJson('/api/v1/mobile/requests')->assertOk()->assertJsonCount(0, 'data.items');

        $this->assertDatabaseHas('property_requests', ['id' => $id, 'status' => 'pending_review', 'rooms' => 3]);
    }

    public function test_guests_and_staff_sessions_cannot_use_the_seeker_routes(): void
    {
        $this->postJson('/api/v1/mobile/requests', $this->requestPayload())->assertUnauthorized();
        $this->getJson('/api/v1/mobile/requests')->assertUnauthorized();
    }

    public function test_editing_basic_criteria_of_an_accepted_request_returns_it_to_review_and_keeps_the_timeline(): void
    {
        $seeker = $this->seeker();
        $id = $this->submitRequest($seeker);
        $this->acceptAsAdmin($id);
        $followUp = $this->staffWithRole('follow_up');
        $this->postJson('/api/v1/admin/requests/'.$id.'/assign', ['staff_id' => $followUp->id])->assertOk();

        // An optional criterion keeps the accepted status.
        $this->actingAsSeeker($seeker);
        $this->patchJson('/api/v1/mobile/requests/'.$id, ['rooms' => 4, 'description' => 'Needs a balcony'])->assertOk()
            ->assertJsonPath('data.request.status', PropertyRequest::STATUS_SEARCHING)
            ->assertJsonPath('data.request.criteria.rooms', 4);

        // An unchanged value is not an edit.
        $this->patchJson('/api/v1/mobile/requests/'.$id, ['budget_max' => '120000.0000'])->assertOk()
            ->assertJsonPath('data.request.status', PropertyRequest::STATUS_SEARCHING);

        // A basic criterion sends it back to review.
        $this->patchJson('/api/v1/mobile/requests/'.$id, ['budget_max' => '150000'])->assertOk()
            ->assertJsonPath('data.request.status', PropertyRequest::STATUS_PENDING_REVIEW)
            ->assertJsonPath('data.request.criteria.budget.max', '150000.0000');

        $types = array_column($this->getJson('/api/v1/mobile/requests/'.$id)->assertOk()->json('data.timeline'), 'event_type');
        $this->assertSame(['request.submitted', 'request.accepted', 'request.updated', 'request.updated', 'request.returned_to_review'], $types);
        $this->assertSame(2, $this->notificationCount($followUp->id, 'request.updated_by_seeker'));

        // Cross-field checks use stored values for fields not being changed.
        $this->patchJson('/api/v1/mobile/requests/'.$id, ['budget_min' => '900000'])->assertUnprocessable()
            ->assertJsonValidationErrors(['budget_max'], 'error.details');
        $this->patchJson('/api/v1/mobile/requests/'.$id, ['rent_duration_months' => 6])->assertUnprocessable()
            ->assertJsonValidationErrors(['rent_duration_months'], 'error.details');
    }

    public function test_closing_requires_one_of_the_three_reasons_and_a_closed_request_is_read_only(): void
    {
        $seeker = $this->seeker();
        $id = $this->submitRequest($seeker);

        $this->postJson('/api/v1/mobile/requests/'.$id.'/close', [])->assertUnprocessable()
            ->assertJsonValidationErrors(['reason'], 'error.details');
        $this->postJson('/api/v1/mobile/requests/'.$id.'/close', ['reason' => 'merged'])->assertUnprocessable();

        $this->postJson('/api/v1/mobile/requests/'.$id.'/close', ['reason' => 'found_via_inside'])->assertOk()
            ->assertJsonPath('data.request.status', PropertyRequest::STATUS_CLOSED)
            ->assertJsonPath('data.request.closure.reason', 'found_via_inside');

        // A retried close is harmless; an edit is refused.
        $this->postJson('/api/v1/mobile/requests/'.$id.'/close', ['reason' => 'found_via_inside'])->assertOk();
        $this->assertSame(1, \DB::table('property_request_events')->where('request_id', $id)->where('event_type', 'request.closed')->count());
        $this->patchJson('/api/v1/mobile/requests/'.$id, ['rooms' => 2])->assertStatus(409)
            ->assertJsonPath('error.code', 'REQUEST_NOT_EDITABLE');
    }

    public function test_a_rejected_request_shows_its_reason_and_cannot_be_closed(): void
    {
        $seeker = $this->seeker();
        $id = $this->submitRequest($seeker);
        $this->signInAs('admin');
        $this->postJson('/api/v1/admin/requests/'.$id.'/reject', ['reason_code' => 'out_of_coverage'])->assertOk();

        $this->actingAsSeeker($seeker);
        $this->getJson('/api/v1/mobile/requests/'.$id)->assertOk()
            ->assertJsonPath('data.request.status', PropertyRequest::STATUS_REJECTED)
            ->assertJsonPath('data.request.rejection.reason_code', 'out_of_coverage');
        $this->postJson('/api/v1/mobile/requests/'.$id.'/close', ['reason' => 'found_elsewhere'])->assertStatus(409)
            ->assertJsonPath('error.code', 'INVALID_REQUEST_TRANSITION');
        $this->assertSame(1, $this->notificationCount($seeker->id, 'request.rejected'));
    }
}
