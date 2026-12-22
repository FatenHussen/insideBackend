<?php

namespace Modules\Brokerage\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\AccessControl\Database\Seeders\AccessControlDatabaseSeeder;
use Modules\Brokerage\Infrastructure\Persistence\Models\BrokerageInquiry;
use Modules\Identity\Infrastructure\Persistence\Models\User;
use Tests\TestCase;

/**
 * FR-ADM-03: optional automatic distribution of new inquiries to the
 * follow-up staff member with the fewest open inquiries.
 */
class InquiryAutoAssignmentTest extends TestCase
{
    use InquiryTestHelpers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(AccessControlDatabaseSeeder::class);
    }

    public function test_new_inquiries_stay_unassigned_while_the_switch_is_off(): void
    {
        $this->staffWithRole('follow_up');

        $inquiryId = $this->newInquiry();

        $this->assertNull(BrokerageInquiry::query()->findOrFail($inquiryId)->assigned_staff_id);
    }

    public function test_new_inquiry_goes_to_the_follow_up_member_with_the_fewest_open_inquiries(): void
    {
        config(['brokerage.auto_assign_inquiries' => true]);
        $this->staffWithRole('admin');
        $busy = $this->staffWithRole('follow_up');
        $free = $this->staffWithRole('follow_up');
        $suspended = $this->staffWithRole('follow_up');
        $suspended->forceFill(['status' => 'suspended'])->save();

        $first = $this->newInquiry();
        $firstAssignee = BrokerageInquiry::query()->findOrFail($first)->assigned_staff_id;
        $this->assertContains($firstAssignee, [$busy->id, $free->id]);
        $other = $firstAssignee === $busy->id ? $free : $busy;

        $second = $this->newInquiry();
        $this->assertSame($other->id, BrokerageInquiry::query()->findOrFail($second)->assigned_staff_id);

        $this->assertDatabaseHas('brokerage_inquiry_activities', [
            'inquiry_id' => $second, 'type' => 'assigned', 'actor_type' => 'system', 'actor_id' => null, 'assigned_staff_id' => $other->id,
        ]);
        $this->assertDatabaseHas('audit_logs', ['event_type' => 'inquiry.auto_assigned', 'target_id' => $second]);
        $this->assertDatabaseHas('notifications_inbox', ['recipient_type' => 'staff', 'recipient_id' => $other->id, 'type' => 'inquiry.assigned']);

        // Closing one of $other's inquiries frees capacity, so the next goes back to them.
        BrokerageInquiry::query()->whereKey($second)->update(['stage' => BrokerageInquiry::STAGE_CLOSED_WITHOUT_DEAL, 'open_key' => null]);
        $third = $this->newInquiry();
        $this->assertSame($other->id, BrokerageInquiry::query()->findOrFail($third)->assigned_staff_id);
    }

    public function test_recontact_keeps_the_assignee_and_an_empty_pool_leaves_the_inquiry_unassigned(): void
    {
        config(['brokerage.auto_assign_inquiries' => true]);
        $this->staffWithRole('admin');

        $seeker = User::factory()->create();
        $listing = $this->ownerListing();
        $inquiryId = $this->inquiryFor($seeker, $listing);
        $this->assertNull(BrokerageInquiry::query()->findOrFail($inquiryId)->assigned_staff_id);

        $followUp = $this->staffWithRole('follow_up');
        $this->actingAsCustomer($seeker);
        $this->postJson('/api/v1/mobile/inquiries', ['listing_id' => $listing->id, 'channel' => 'call'])
            ->assertOk()
            ->assertJsonPath('data.recontact', true)
            ->assertJsonPath('data.inquiry.id', $inquiryId);
        $this->assertNull(BrokerageInquiry::query()->findOrFail($inquiryId)->assigned_staff_id);
        $this->assertDatabaseMissing('notifications_inbox', ['recipient_id' => $followUp->id, 'type' => 'inquiry.assigned']);
    }
}
