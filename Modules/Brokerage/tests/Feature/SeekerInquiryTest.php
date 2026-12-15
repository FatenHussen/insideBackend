<?php

namespace Modules\Brokerage\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\AccessControl\Database\Seeders\AccessControlDatabaseSeeder;
use Modules\Identity\Infrastructure\Persistence\Models\User;
use Modules\Listings\Infrastructure\Persistence\Models\Listing;
use Tests\TestCase;

/**
 * FR-SRCH-06 / UC-09: a signed-in seeker contacts the INSIDE team about an
 * owner listing. An inquiry is recorded, the INSIDE contact is returned, and
 * nothing about the owner is ever disclosed (BR-03, AC-4).
 */
class SeekerInquiryTest extends TestCase
{
    use InquiryTestHelpers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(AccessControlDatabaseSeeder::class);
        config(['inside.contact.phone' => '+963112223344', 'inside.contact.whatsapp' => '+963 955 111 222']);
    }

    public function test_seeker_inquiry_is_recorded_and_returns_inside_contact_without_owner_identity(): void
    {
        $listing = $this->ownerListing();
        $owner = User::query()->findOrFail($listing->owner_user_id);
        $seeker = User::factory()->create();
        $this->actingAsCustomer($seeker);

        $response = $this->postJson('/api/v1/mobile/inquiries', ['listing_id' => $listing->id, 'channel' => 'whatsapp'])
            ->assertCreated()
            ->assertJsonPath('data.recontact', false)
            ->assertJsonPath('data.inquiry.stage', 'new')
            ->assertJsonPath('data.inquiry.listing_reference', $listing->reference)
            ->assertJsonPath('data.contact.phone', '+963112223344')
            ->assertJsonPath('data.contact.whatsapp', '+963 955 111 222');

        $this->assertStringContainsString($listing->reference, (string) $response->json('data.contact.whatsapp_message'));
        $this->assertStringStartsWith('https://wa.me/963955111222?text=', (string) $response->json('data.contact.whatsapp_url'));

        // FR-SRCH-06 AC-4: the owner's name, number and identifier never appear.
        $content = (string) $response->getContent();
        $this->assertStringNotContainsString($owner->phone, $content);
        $this->assertStringNotContainsString(substr($owner->phone, 4), $content);
        $this->assertStringNotContainsString($owner->display_name, $content);
        $this->assertStringNotContainsString($owner->id, $content);

        // AC-2: seeker, listing, time and channel are recorded.
        $this->assertDatabaseHas('brokerage_inquiries', [
            'id' => $response->json('data.inquiry.id'),
            'seeker_user_id' => $seeker->id,
            'listing_id' => $listing->id,
            'channel' => 'whatsapp',
            'stage' => 'new',
            'assigned_staff_id' => null,
        ]);
        $this->assertDatabaseHas('brokerage_inquiry_activities', ['inquiry_id' => $response->json('data.inquiry.id'), 'type' => 'created', 'actor_id' => $seeker->id]);
        $this->assertDatabaseHas('notifications_inbox', ['recipient_type' => 'customer', 'recipient_id' => $seeker->id, 'type' => 'inquiry.received']);
        $this->assertSame(1, DB::table('analytics_events')->where('event_type', 'inquiry.created')->count());
    }

    public function test_unset_inside_contact_numbers_are_returned_as_null(): void
    {
        config(['inside.contact.phone' => null, 'inside.contact.whatsapp' => null]);
        $this->actingAsCustomer(User::factory()->create());

        $this->postJson('/api/v1/mobile/inquiries', ['listing_id' => $this->ownerListing()->id, 'channel' => 'call'])
            ->assertCreated()
            ->assertJsonPath('data.contact.phone', null)
            ->assertJsonPath('data.contact.whatsapp', null)
            ->assertJsonPath('data.contact.whatsapp_url', null);
    }

    public function test_office_listing_is_rejected_because_offices_are_contacted_directly(): void
    {
        $listing = $this->ownerListing(['publisher_type' => Listing::PUBLISHER_OFFICE]);
        $this->actingAsCustomer(User::factory()->create());

        $this->postJson('/api/v1/mobile/inquiries', ['listing_id' => $listing->id, 'channel' => 'call'])
            ->assertStatus(422)->assertJsonPath('error.code', 'INQUIRY_LISTING_NOT_BROKERED');
        $this->assertDatabaseCount('brokerage_inquiries', 0);
    }

    public function test_non_public_listings_are_not_found(): void
    {
        $this->actingAsCustomer(User::factory()->create());

        foreach ([
            $this->ownerListing(['status' => Listing::STATUS_DRAFT]),
            $this->ownerListing(['status' => Listing::STATUS_PENDING_REVIEW]),
            $this->ownerListing(['hidden_at' => now()->subDay()]),
            $this->ownerListing(['archived_at' => now()->subDay()]),
            $this->ownerListing(['expires_at' => now()->subHour()]),
        ] as $listing) {
            $this->postJson('/api/v1/mobile/inquiries', ['listing_id' => $listing->id, 'channel' => 'call'])->assertNotFound();
        }
        $this->assertDatabaseCount('brokerage_inquiries', 0);
    }

    public function test_owner_cannot_inquire_about_own_listing(): void
    {
        $listing = $this->ownerListing();
        $this->actingAsCustomer(User::query()->findOrFail($listing->owner_user_id));

        $this->postJson('/api/v1/mobile/inquiries', ['listing_id' => $listing->id, 'channel' => 'call'])
            ->assertStatus(422)->assertJsonPath('error.code', 'INQUIRY_OWN_LISTING');
    }

    public function test_unauthenticated_and_invalid_requests_are_rejected(): void
    {
        $listing = $this->ownerListing();

        $this->postJson('/api/v1/mobile/inquiries', ['listing_id' => $listing->id, 'channel' => 'call'])->assertUnauthorized();
        $this->getJson('/api/v1/mobile/inquiries')->assertUnauthorized();

        $this->actingAsCustomer(User::factory()->create());
        $this->postJson('/api/v1/mobile/inquiries', ['listing_id' => $listing->id, 'channel' => 'sms'])->assertUnprocessable();
        $this->postJson('/api/v1/mobile/inquiries', ['listing_id' => 'not-a-uuid', 'channel' => 'call'])->assertUnprocessable();
        $this->postJson('/api/v1/mobile/inquiries', ['listing_id' => $listing->id, 'channel' => 'call', 'seeker_user_id' => $listing->owner_user_id])->assertUnprocessable();
    }

    public function test_repeated_contact_on_an_open_inquiry_is_attached_as_a_recontact(): void
    {
        $listing = $this->ownerListing();
        $seeker = User::factory()->create();
        $firstId = $this->inquiryFor($seeker, $listing, 'call');

        $second = $this->postJson('/api/v1/mobile/inquiries', ['listing_id' => $listing->id, 'channel' => 'whatsapp'])
            ->assertOk()
            ->assertJsonPath('data.recontact', true)
            ->assertJsonPath('data.inquiry.id', $firstId)
            ->assertJsonPath('data.inquiry.contact_count', 2);
        $this->assertStringContainsString($listing->reference, (string) $second->json('data.contact.whatsapp_message'));

        $this->assertDatabaseCount('brokerage_inquiries', 1);
        $this->assertDatabaseHas('brokerage_inquiry_activities', ['inquiry_id' => $firstId, 'type' => 'recontact', 'channel' => 'whatsapp']);
        // The business fact "inquiry created" is counted once, and the seeker is notified once.
        $this->assertSame(1, DB::table('analytics_events')->where('event_type', 'inquiry.created')->count());
        $this->assertSame(1, DB::table('notifications_inbox')->where('type', 'inquiry.received')->count());

        // A different seeker on the same listing opens a separate inquiry.
        $this->inquiryFor(User::factory()->create(), $listing);
        $this->assertDatabaseCount('brokerage_inquiries', 2);

        // Once closed, a new contact opens a fresh inquiry.
        $this->signInAdmin();
        $this->postJson('/api/v1/admin/inquiries/'.$firstId.'/stage', ['stage' => 'closed_without_deal', 'reason' => 'Seeker no longer interested'])->assertOk();
        $thirdId = $this->inquiryFor($seeker, $listing);
        $this->assertNotSame($firstId, $thirdId);
        $this->assertSame(3, DB::table('analytics_events')->where('event_type', 'inquiry.created')->count());
    }

    public function test_seeker_lists_only_own_inquiries_without_internal_or_owner_data(): void
    {
        $listing = $this->ownerListing();
        $owner = User::query()->findOrFail($listing->owner_user_id);
        $seeker = User::factory()->create();
        $inquiryId = $this->inquiryFor($seeker, $listing);
        $otherId = $this->inquiryFor(User::factory()->create(), $this->ownerListing());

        $followUp = $this->staffWithRole('follow_up');
        $this->signInAdmin();
        $this->postJson('/api/v1/admin/inquiries/'.$inquiryId.'/assign', ['staff_id' => $followUp->id])->assertOk();
        $this->postJson('/api/v1/admin/inquiries/'.$inquiryId.'/notes', ['note' => 'Owner prefers evening calls'])->assertCreated();

        $this->actingAsCustomer($seeker);
        $response = $this->getJson('/api/v1/mobile/inquiries')->assertOk();

        $this->assertSame([$inquiryId], array_column($response->json('data.items'), 'id'));
        $this->assertSame(['current_page' => 1, 'per_page' => 25, 'total' => 1, 'last_page' => 1], $response->json('data.pagination'));
        $response->assertJsonPath('data.items.0.handled_by', $followUp->full_name);
        $content = (string) $response->getContent();
        $this->assertStringNotContainsString($otherId, $content);
        $this->assertStringNotContainsString('Owner prefers evening calls', $content);
        $this->assertStringNotContainsString($followUp->id, $content);
        $this->assertStringNotContainsString($owner->id, $content);
        $this->assertStringNotContainsString($owner->display_name, $content);
        $this->assertStringNotContainsString($owner->phone, $content);
        $response->assertJsonMissingPath('data.items.0.timeline');
        $response->assertJsonMissingPath('data.items.0.assigned_staff');
    }
}
