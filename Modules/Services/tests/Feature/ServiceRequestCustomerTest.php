<?php

namespace Modules\Services\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\AccessControl\Database\Seeders\AccessControlDatabaseSeeder;
use Modules\Catalog\Database\Seeders\GeographySeeder;
use Modules\Catalog\Database\Seeders\PropertyReferenceSeeder;
use Modules\Identity\Infrastructure\Persistence\Models\User;
use Modules\Services\Database\Seeders\ServicesDatabaseSeeder;
use Modules\Services\Infrastructure\Persistence\Models\ServiceRequest;
use Tests\TestCase;

/**
 * FR-SRV-01/02, UC-16: requesting a value-added service and following it as
 * the requester.
 */
class ServiceRequestCustomerTest extends TestCase
{
    use RefreshDatabase;
    use ServiceTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(AccessControlDatabaseSeeder::class);
        $this->seed(GeographySeeder::class);
        $this->seed(PropertyReferenceSeeder::class);
        $this->seed(ServicesDatabaseSeeder::class);
    }

    public function test_seeder_provides_the_four_d1_services_and_is_idempotent(): void
    {
        $this->seed(ServicesDatabaseSeeder::class);

        $this->assertDatabaseCount('service_types', 4);
        // Figma 1:6440: two services show «25 USD», the other two «يحدد عند التواصل».
        foreach (['social_media_marketing' => null, 'inspection' => '25.0000', 'legal_consultation' => null, 'professional_photography' => '25.0000'] as $code => $price) {
            $this->assertDatabaseHas('service_types', ['code' => $code, 'is_active' => true, 'price_amount' => $price, 'price_currency' => $price === null ? null : 'USD']);
        }
        $this->assertDatabaseHas('service_types', ['code' => 'social_media_marketing', 'name_ar' => 'تسويق السوشال']);
    }

    public function test_customer_lists_active_services_and_a_price_only_when_one_is_set(): void
    {
        $this->serviceType('legal_consultation')->forceFill(['price_amount' => '50', 'price_currency' => 'USD'])->save();
        $this->serviceType('professional_photography')->forceFill(['is_active' => false])->save();
        $this->actingAsCustomer(User::factory()->create());

        $items = $this->getJson('/api/v1/mobile/service-types')->assertOk()->collect('data.items')->keyBy('code');

        $this->assertSame(['social_media_marketing', 'inspection', 'legal_consultation'], $items->keys()->all());
        $this->assertSame(['amount' => '50.0000', 'currency' => 'USD'], $items['legal_consultation']['price']);
        $this->assertSame(['amount' => '25.0000', 'currency' => 'USD'], $items['inspection']['price']);
        $this->assertNull($items['social_media_marketing']['price']);
        $this->assertSame('كشف ومعاينة', $items['inspection']['name_ar']);
    }

    public function test_service_catalog_requires_authentication(): void
    {
        $this->getJson('/api/v1/mobile/service-types')->assertUnauthorized();
        $this->postJson('/api/v1/mobile/service-requests', [])->assertUnauthorized();
    }

    public function test_customer_submits_a_request_and_receives_a_reference_and_new_status(): void
    {
        $customer = User::factory()->create();
        $listing = $this->listingOwnedBy($customer);
        $this->actingAsCustomer($customer);

        $response = $this->postJson('/api/v1/mobile/service-requests', [
            'service_type_id' => $this->serviceType()->id,
            'listing_id' => $listing->id,
            'region_id' => $this->region()->id,
            'note' => 'Viewing before purchase.',
            'preferred_contact_time' => 'Mornings',
        ])->assertCreated();

        $response->assertJsonPath('data.service_request.status', 'new')
            ->assertJsonPath('data.service_request.status_label_ar', 'جديد')
            ->assertJsonPath('data.service_request.listing_id', $listing->id)
            ->assertJsonPath('data.service_request.listing.id', $listing->id)
            ->assertJsonPath('data.service_request.listing.reference', $listing->reference)
            ->assertJsonPath('data.service_request.listing.title_ar', $listing->title_ar)
            ->assertJsonPath('data.service_request.service_type.code', 'inspection')
            ->assertJsonPath('data.service_request.timeline.0.to_status', 'new');
        $this->assertMatchesRegularExpression('/^SRV-\d{6}-[2-9A-Z]{6}$/', (string) $response->json('data.service_request.reference'));
        $id = (string) $response->json('data.service_request.id');
        $this->assertDatabaseHas('service_requests', ['id' => $id, 'requester_user_id' => $customer->id, 'status' => 'new', 'assigned_staff_id' => null]);
        $this->assertDatabaseHas('service_request_status_history', ['service_request_id' => $id, 'from_status' => null, 'to_status' => 'new', 'actor_type' => 'customer']);
        $this->assertDatabaseHas('analytics_events', ['event_type' => 'service_request.created', 'subject_id' => $id]);
        $this->assertArrayNotHasKey('phone', $response->json('data.service_request'));
        $this->getJson('/api/v1/mobile/service-requests')->assertOk()->assertJsonPath('data.items.0.listing.reference', $listing->reference);
    }

    public function test_a_request_without_a_listing_is_accepted(): void
    {
        $id = $this->submitRequest(User::factory()->create());

        $this->assertDatabaseHas('service_requests', ['id' => $id, 'listing_id' => null]);
    }

    public function test_validation_rejects_missing_fields_inactive_services_and_protected_fields(): void
    {
        $this->actingAsCustomer(User::factory()->create());
        $this->postJson('/api/v1/mobile/service-requests', [])->assertUnprocessable()
            ->assertJsonPath('error.code', 'VALIDATION_ERROR')
            ->assertJsonValidationErrors(['service_type_id', 'region_id'], 'error.details');

        $inactive = $this->serviceType('legal_consultation');
        $inactive->forceFill(['is_active' => false])->save();
        $this->postJson('/api/v1/mobile/service-requests', [
            'service_type_id' => $inactive->id, 'region_id' => $this->region()->id, 'status' => 'executed',
        ])->assertUnprocessable()->assertJsonValidationErrors(['service_type_id', 'status'], 'error.details');
        $this->assertDatabaseCount('service_requests', 0);
    }

    public function test_a_listing_the_caller_does_not_own_is_rejected(): void
    {
        $foreignListing = $this->listingOwnedBy(User::factory()->create());
        $this->actingAsCustomer(User::factory()->create());

        $this->postJson('/api/v1/mobile/service-requests', [
            'service_type_id' => $this->serviceType()->id,
            'listing_id' => $foreignListing->id,
            'region_id' => $this->region()->id,
        ])->assertUnprocessable()->assertJsonValidationErrors(['listing_id'], 'error.details');

        $this->postJson('/api/v1/mobile/service-requests', [
            'service_type_id' => $this->serviceType()->id,
            'listing_id' => '0198c2b4-0000-7000-8000-000000000000',
            'region_id' => $this->region()->id,
        ])->assertUnprocessable()->assertJsonValidationErrors(['listing_id'], 'error.details');
        $this->assertDatabaseCount('service_requests', 0);
    }

    public function test_an_office_owner_may_link_a_listing_published_by_their_office(): void
    {
        $officeOwner = User::factory()->create();
        $office = $this->officeOwnedBy($officeOwner);
        $officeListing = $this->listingOwnedBy(User::factory()->create(), $office);

        $id = $this->submitRequest($officeOwner, ['listing_id' => $officeListing->id]);

        $this->assertDatabaseHas('service_requests', ['id' => $id, 'listing_id' => $officeListing->id]);
    }

    public function test_customers_only_see_their_own_requests(): void
    {
        $owner = User::factory()->create();
        $id = $this->submitRequest($owner);
        $this->submitRequest(User::factory()->create());

        $this->actingAsCustomer($owner);
        $this->getJson('/api/v1/mobile/service-requests')->assertOk()
            ->assertJsonCount(1, 'data.items')->assertJsonPath('data.items.0.id', $id);
        $this->getJson('/api/v1/mobile/service-requests/'.$id)->assertOk()->assertJsonPath('data.service_request.id', $id);

        $this->actingAsCustomer(User::factory()->create());
        $this->getJson('/api/v1/mobile/service-requests/'.$id)->assertNotFound();
        $this->postJson('/api/v1/mobile/service-requests/'.$id.'/cancel')->assertNotFound();
        $this->assertDatabaseHas('service_requests', ['id' => $id, 'status' => 'new']);
    }

    public function test_customer_cancels_an_open_request_once_and_is_notified_once(): void
    {
        $customer = User::factory()->create();
        $id = $this->submitRequest($customer);

        $this->postJson('/api/v1/mobile/service-requests/'.$id.'/cancel', ['reason' => 'No longer needed'])->assertOk()
            ->assertJsonPath('data.service_request.status', 'cancelled')
            ->assertJsonPath('data.service_request.cancelled_by', 'customer')
            ->assertJsonPath('data.service_request.cancellation_reason', 'No longer needed')
            ->assertJsonPath('data.service_request.is_cancellable', false);

        $this->postJson('/api/v1/mobile/service-requests/'.$id.'/cancel')->assertStatus(409)
            ->assertJsonPath('error.code', 'SERVICE_REQUEST_NOT_CANCELLABLE');
        $this->assertDatabaseCount('notifications_inbox', 1);
        $this->assertDatabaseHas('notifications_inbox', ['recipient_id' => $customer->id, 'type' => 'service_request.status_changed']);
    }

    public function test_an_executed_request_cannot_be_cancelled_by_the_customer(): void
    {
        $customer = User::factory()->create();
        $id = $this->submitRequest($customer);
        ServiceRequest::query()->whereKey($id)->update(['status' => 'executed', 'executed_at' => now()]);

        $this->postJson('/api/v1/mobile/service-requests/'.$id.'/cancel')->assertStatus(409)
            ->assertJsonPath('error.code', 'SERVICE_REQUEST_NOT_CANCELLABLE');
        $this->assertDatabaseHas('service_requests', ['id' => $id, 'status' => 'executed']);
    }

    public function test_internal_notes_and_staff_identity_never_reach_the_customer(): void
    {
        $customer = User::factory()->create();
        $id = $this->submitRequest($customer);
        $support = $this->signInAs('support');
        $this->postJson('/api/v1/admin/service-requests/'.$id.'/claim')->assertOk();
        $this->postJson('/api/v1/admin/service-requests/'.$id.'/notes', ['body' => 'Customer sounded hesitant'])->assertCreated();
        $this->postJson('/api/v1/admin/service-requests/'.$id.'/status', ['status' => 'contacted', 'note' => 'Internal call summary'])->assertOk();

        $this->actingAsCustomer($customer);
        $response = $this->getJson('/api/v1/mobile/service-requests/'.$id)->assertOk()
            ->assertJsonPath('data.service_request.status', 'contacted');
        $body = (string) $response->getContent();

        $this->assertStringNotContainsString('Customer sounded hesitant', $body);
        $this->assertStringNotContainsString('Internal call summary', $body);
        $this->assertStringNotContainsString($support->id, $body);
        $this->assertArrayNotHasKey('notes', $response->json('data.service_request'));
    }
}
