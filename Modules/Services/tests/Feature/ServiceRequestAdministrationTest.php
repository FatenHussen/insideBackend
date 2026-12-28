<?php

namespace Modules\Services\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\AccessControl\Database\Seeders\AccessControlDatabaseSeeder;
use Modules\Catalog\Database\Seeders\GeographySeeder;
use Modules\Catalog\Database\Seeders\PropertyReferenceSeeder;
use Modules\Identity\Infrastructure\Persistence\Models\User;
use Modules\Services\Database\Seeders\ServicesDatabaseSeeder;
use Tests\TestCase;

/**
 * FR-ADM-08 / UC-44: the support queue, assignment scope, status transitions,
 * requester notifications (FR-NTF-04) and the logged phone reveal.
 */
class ServiceRequestAdministrationTest extends TestCase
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

    public function test_support_claims_an_unassigned_request_and_another_support_loses_access(): void
    {
        $id = $this->submitRequest(User::factory()->create());
        $first = $this->signInAs('support');

        $this->postJson('/api/v1/admin/service-requests/'.$id.'/claim')->assertOk()
            ->assertJsonPath('data.service_request.assigned_staff.id', $first->id);
        // Claiming again is idempotent for the assignee.
        $this->postJson('/api/v1/admin/service-requests/'.$id.'/claim')->assertOk();
        $this->assertDatabaseHas('audit_logs', ['event_type' => 'service_request.claimed', 'target_id' => $id, 'actor_id' => $first->id]);

        $this->signInAs('support');
        $this->getJson('/api/v1/admin/service-requests/'.$id)->assertNotFound();
        $this->postJson('/api/v1/admin/service-requests/'.$id.'/claim')->assertStatus(409)
            ->assertJsonPath('error.code', 'SERVICE_REQUEST_ALREADY_ASSIGNED');
        $this->postJson('/api/v1/admin/service-requests/'.$id.'/status', ['status' => 'contacted'])->assertNotFound();
        $this->postJson('/api/v1/admin/service-requests/'.$id.'/notes', ['body' => 'Not mine'])->assertNotFound();
        $this->postJson('/api/v1/admin/service-requests/'.$id.'/requester-phone/reveal', ['purpose' => 'call'])->assertNotFound();
        $this->getJson('/api/v1/admin/service-requests')->assertOk()->assertJsonCount(0, 'data.items');

        $this->assertDatabaseHas('service_requests', ['id' => $id, 'status' => 'new', 'assigned_staff_id' => $first->id]);
        $this->assertDatabaseCount('service_request_notes', 0);
    }

    public function test_roles_without_service_permissions_are_forbidden(): void
    {
        $id = $this->submitRequest(User::factory()->create());

        foreach (['reviewer', 'sales'] as $role) {
            $this->signInAs($role);
            $this->getJson('/api/v1/admin/service-requests')->assertForbidden();
            $this->getJson('/api/v1/admin/service-requests/'.$id)->assertForbidden();
            $this->postJson('/api/v1/admin/service-requests/'.$id.'/claim')->assertForbidden();
            $this->postJson('/api/v1/admin/service-requests/'.$id.'/status', ['status' => 'contacted'])->assertForbidden();
            $this->postJson('/api/v1/admin/service-requests/'.$id.'/requester-phone/reveal', ['purpose' => 'call'])->assertForbidden();
            $this->postJson('/api/v1/admin/service-types', ['code' => 'x_service', 'name_ar' => 'خدمة', 'name_en' => 'Service'])->assertForbidden();
        }

        $this->withoutToken();
        $this->getJson('/api/v1/admin/service-requests')->assertUnauthorized();
    }

    public function test_support_cannot_change_an_unclaimed_request_or_assign_others(): void
    {
        $id = $this->submitRequest(User::factory()->create());
        $colleague = $this->staffWithRole('support');
        $this->signInAs('support');

        $this->getJson('/api/v1/admin/service-requests/'.$id)->assertOk();
        $this->postJson('/api/v1/admin/service-requests/'.$id.'/status', ['status' => 'contacted'])->assertStatus(409)
            ->assertJsonPath('error.code', 'SERVICE_REQUEST_CLAIM_REQUIRED');
        $this->postJson('/api/v1/admin/service-requests/'.$id.'/assign', ['staff_id' => $colleague->id])->assertForbidden();
        $this->assertDatabaseHas('service_requests', ['id' => $id, 'status' => 'new', 'assigned_staff_id' => null]);
    }

    public function test_admin_assigns_to_eligible_staff_and_the_assignee_is_notified(): void
    {
        $id = $this->submitRequest(User::factory()->create());
        $support = $this->staffWithRole('support');
        $reviewer = $this->staffWithRole('reviewer');
        $admin = $this->signInAs('admin');

        $this->postJson('/api/v1/admin/service-requests/'.$id.'/assign', ['staff_id' => $reviewer->id])->assertStatus(422)
            ->assertJsonPath('error.code', 'SERVICE_REQUEST_INVALID_ASSIGNEE');
        $this->postJson('/api/v1/admin/service-requests/'.$id.'/assign', ['staff_id' => $support->id])->assertOk()
            ->assertJsonPath('data.service_request.assigned_staff.id', $support->id);
        // Re-assigning to the same person changes nothing and notifies nobody again.
        $this->postJson('/api/v1/admin/service-requests/'.$id.'/assign', ['staff_id' => $support->id])->assertOk();

        $this->assertDatabaseHas('notifications_inbox', ['recipient_type' => 'staff', 'recipient_id' => $support->id, 'type' => 'service_request.assigned']);
        $this->assertSame(1, \DB::table('notifications_inbox')->where('recipient_id', $support->id)->count());
        $this->assertDatabaseHas('audit_logs', ['event_type' => 'service_request.assigned', 'target_id' => $id, 'actor_id' => $admin->id]);

        // The assignee now works it; a status change by the admin (view_all) is also allowed.
        $this->signIn($support);
        $this->postJson('/api/v1/admin/service-requests/'.$id.'/status', ['status' => 'contacted'])->assertOk();
        $this->signIn($admin);
        $this->postJson('/api/v1/admin/service-requests/'.$id.'/status', ['status' => 'scheduled', 'scheduled_at' => now()->subHour()->toISOString()])
            ->assertUnprocessable()->assertJsonValidationErrors('scheduled_at', 'error.details');
        $this->postJson('/api/v1/admin/service-requests/'.$id.'/status', ['status' => 'scheduled', 'scheduled_at' => now()->addDays(2)->toISOString()])->assertOk();
    }

    public function test_status_moves_forward_and_notifies_the_requester_once_per_change(): void
    {
        $customer = User::factory()->create();
        $id = $this->submitRequest($customer);
        $this->signInAs('support');
        $this->postJson('/api/v1/admin/service-requests/'.$id.'/claim')->assertOk();

        // Skipping a step is not a valid transition.
        $this->postJson('/api/v1/admin/service-requests/'.$id.'/status', ['status' => 'executed'])->assertStatus(409)
            ->assertJsonPath('error.code', 'SERVICE_REQUEST_INVALID_TRANSITION');

        foreach (['contacted', 'scheduled', 'executed'] as $index => $status) {
            $schedule = $status === 'scheduled' ? ['scheduled_at' => now()->addDays(2)->toISOString()] : [];
            $this->postJson('/api/v1/admin/service-requests/'.$id.'/status', ['status' => $status, 'note' => 'Step '.$status] + $schedule)->assertOk()
                ->assertJsonPath('data.service_request.status', $status);
            $this->assertSame($index + 1, \DB::table('notifications_inbox')
                ->where('recipient_id', $customer->id)->where('type', 'service_request.status_changed')->count());
        }

        // Re-running the same transition is a conflict and sends nothing more.
        $this->postJson('/api/v1/admin/service-requests/'.$id.'/status', ['status' => 'executed'])->assertStatus(409)
            ->assertJsonPath('error.code', 'SERVICE_REQUEST_INVALID_TRANSITION');
        $this->postJson('/api/v1/admin/service-requests/'.$id.'/status', ['status' => 'cancelled', 'note' => 'Too late'])->assertStatus(409);
        $this->assertSame(3, \DB::table('notifications_inbox')->where('recipient_id', $customer->id)->count());

        $timeline = $this->getJson('/api/v1/admin/service-requests/'.$id)->assertOk()->json('data.service_request.timeline');
        $this->assertSame(['new', 'contacted', 'scheduled', 'executed'], array_column($timeline, 'to_status'));
        $this->assertSame('Step scheduled', $timeline[2]['note']);
        $this->assertSame(4, \DB::table('analytics_events')->whereIn('event_type', ['service_request.created', 'service_request.status_changed'])->count());

        $this->actingAsCustomer($customer);
        $notification = $this->getJson('/api/v1/mobile/notifications')->assertOk()->json('data.items.0');
        $this->assertStringContainsString('منفّذ', (string) json_encode($notification, JSON_UNESCAPED_UNICODE));
    }

    public function test_staff_cancellation_requires_a_reason_that_the_customer_sees(): void
    {
        $customer = User::factory()->create();
        $id = $this->submitRequest($customer);
        $this->signInAs('support');
        $this->postJson('/api/v1/admin/service-requests/'.$id.'/claim')->assertOk();

        $this->postJson('/api/v1/admin/service-requests/'.$id.'/status', ['status' => 'cancelled'])->assertUnprocessable()
            ->assertJsonValidationErrors(['note'], 'error.details');
        $this->postJson('/api/v1/admin/service-requests/'.$id.'/status', ['status' => 'new'])->assertUnprocessable();
        $this->postJson('/api/v1/admin/service-requests/'.$id.'/status', ['status' => 'cancelled', 'note' => 'Unreachable after three calls'])->assertOk()
            ->assertJsonPath('data.service_request.cancelled_by', 'staff');

        $this->actingAsCustomer($customer);
        $this->getJson('/api/v1/mobile/service-requests/'.$id)->assertOk()
            ->assertJsonPath('data.service_request.status', 'cancelled')
            ->assertJsonPath('data.service_request.cancellation_reason', 'Unreachable after three calls');
        $this->assertSame(1, \DB::table('notifications_inbox')->where('recipient_id', $customer->id)->count());
    }

    public function test_customer_cancellation_notifies_the_assigned_staff(): void
    {
        $customer = User::factory()->create();
        $id = $this->submitRequest($customer);
        $support = $this->signInAs('support');
        $this->postJson('/api/v1/admin/service-requests/'.$id.'/claim')->assertOk();

        $this->actingAsCustomer($customer);
        $this->postJson('/api/v1/mobile/service-requests/'.$id.'/cancel')->assertOk();

        $this->assertDatabaseHas('notifications_inbox', ['recipient_type' => 'staff', 'recipient_id' => $support->id, 'type' => 'service_request.cancelled_by_customer']);
        $this->signIn($support);
        $this->postJson('/api/v1/admin/service-requests/'.$id.'/status', ['status' => 'contacted'])->assertStatus(409);
    }

    public function test_assigned_support_reveals_the_requester_phone_with_an_access_record(): void
    {
        $customer = User::factory()->create();
        $id = $this->submitRequest($customer);
        $support = $this->signInAs('support');

        $listed = $this->getJson('/api/v1/admin/service-requests/'.$id)->assertOk();
        $this->assertStringNotContainsString($customer->phone, (string) $listed->getContent());
        $this->assertNotNull($listed->json('data.service_request.requester.phone_masked'));

        // The number is released only to the assignee.
        $this->postJson('/api/v1/admin/service-requests/'.$id.'/requester-phone/reveal', ['purpose' => 'Arrange the inspection'])->assertStatus(409)
            ->assertJsonPath('error.code', 'SERVICE_REQUEST_CLAIM_REQUIRED');
        $this->postJson('/api/v1/admin/service-requests/'.$id.'/claim')->assertOk();
        $this->postJson('/api/v1/admin/service-requests/'.$id.'/requester-phone/reveal', [])->assertUnprocessable()
            ->assertJsonValidationErrors(['purpose'], 'error.details');
        $this->assertDatabaseCount('sensitive_access_logs', 0);

        $this->postJson('/api/v1/admin/service-requests/'.$id.'/requester-phone/reveal', ['purpose' => 'Arrange the inspection'])->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('data.phone', $customer->phone);

        $this->assertDatabaseHas('sensitive_access_logs', [
            'actor_id' => $support->id, 'target_type' => 'customer', 'target_id' => $customer->id,
            'field' => 'phone', 'purpose' => 'Arrange the inspection',
        ]);
        $this->assertDatabaseHas('audit_logs', ['event_type' => 'service_request.requester_phone_revealed', 'actor_id' => $support->id, 'target_id' => $id]);
    }

    public function test_queue_scope_and_filters(): void
    {
        $mine = $this->submitRequest(User::factory()->create());
        $theirs = $this->submitRequest(User::factory()->create());
        $pool = $this->submitRequest(User::factory()->create());

        $other = $this->signInAs('support');
        $this->postJson('/api/v1/admin/service-requests/'.$theirs.'/claim')->assertOk();
        $support = $this->signInAs('support');
        $this->postJson('/api/v1/admin/service-requests/'.$mine.'/claim')->assertOk();
        $this->postJson('/api/v1/admin/service-requests/'.$mine.'/status', ['status' => 'contacted'])->assertOk();

        $visible = array_column($this->getJson('/api/v1/admin/service-requests')->assertOk()->json('data.items'), 'id');
        sort($visible);
        $expected = [$mine, $pool];
        sort($expected);
        $this->assertSame($expected, $visible);
        $this->getJson('/api/v1/admin/service-requests?assigned=me')->assertOk()
            ->assertJsonCount(1, 'data.items')->assertJsonPath('data.items.0.id', $mine);
        $this->getJson('/api/v1/admin/service-requests?assigned=unassigned')->assertOk()
            ->assertJsonCount(1, 'data.items')->assertJsonPath('data.items.0.id', $pool);
        $this->getJson('/api/v1/admin/service-requests?assigned='.$other->id)->assertOk()->assertJsonCount(0, 'data.items');
        $this->getJson('/api/v1/admin/service-requests?assigned=bogus')->assertUnprocessable();
        $this->getJson('/api/v1/admin/service-requests?status=contacted')->assertOk()
            ->assertJsonCount(1, 'data.items')->assertJsonPath('data.items.0.id', $mine);

        $counters = $this->getJson('/api/v1/admin/notifications/counters')->assertOk()->json('data.counters');
        $this->assertSame(1, $counters['service_requests_unassigned']);
        $this->assertSame(1, $counters['service_requests_assigned_open']);

        $this->signInAs('admin');
        $this->getJson('/api/v1/admin/service-requests')->assertOk()->assertJsonCount(3, 'data.items');
        $this->getJson('/api/v1/admin/service-requests?assigned='.$other->id)->assertOk()
            ->assertJsonCount(1, 'data.items')->assertJsonPath('data.items.0.id', $theirs);
        $this->assertNotSame($support->id, $other->id);
    }
}
