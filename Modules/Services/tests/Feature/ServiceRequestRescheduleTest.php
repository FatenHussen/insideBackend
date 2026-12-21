<?php

namespace Modules\Services\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\AccessControl\Database\Seeders\AccessControlDatabaseSeeder;
use Modules\Catalog\Database\Seeders\GeographySeeder;
use Modules\Catalog\Database\Seeders\PropertyReferenceSeeder;
use Modules\Identity\Infrastructure\Persistence\Models\User;
use Modules\Services\Database\Seeders\ServicesDatabaseSeeder;
use Tests\TestCase;

/** Moving the appointment of a scheduled service request (business decision 2026-12-21). */
class ServiceRequestRescheduleTest extends TestCase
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

    public function test_the_assignee_moves_the_appointment_and_the_requester_is_notified_once(): void
    {
        $customer = User::factory()->create();
        $id = $this->submitRequest($customer);
        $support = $this->signInAs('support');
        $this->postJson('/api/v1/admin/service-requests/'.$id.'/claim')->assertOk();
        $this->postJson('/api/v1/admin/service-requests/'.$id.'/status', ['status' => 'contacted'])->assertOk();

        // Only a scheduled request can be rescheduled.
        $this->postJson('/api/v1/admin/service-requests/'.$id.'/reschedule', ['scheduled_at' => now()->addDays(3)->toIso8601String(), 'reason' => 'العميل طلب يوماً آخر'])
            ->assertConflict()->assertJsonPath('error.code', 'SERVICE_REQUEST_NOT_SCHEDULED');

        $this->postJson('/api/v1/admin/service-requests/'.$id.'/status', ['status' => 'scheduled', 'scheduled_at' => now()->addDays(2)->toIso8601String()])->assertOk();

        $newTime = now()->addDays(5)->setTime(11, 0);
        $this->postJson('/api/v1/admin/service-requests/'.$id.'/reschedule', ['scheduled_at' => $newTime->toIso8601String(), 'reason' => 'العميل طلب يوماً آخر'])
            ->assertOk()
            ->assertJsonPath('data.service_request.status', 'scheduled')
            ->assertJsonPath('data.service_request.scheduled_at', $newTime->utc()->toISOString());
        // Repeating the same appointment changes nothing and notifies nobody again.
        $this->postJson('/api/v1/admin/service-requests/'.$id.'/reschedule', ['scheduled_at' => $newTime->toIso8601String(), 'reason' => 'تكرار'])->assertOk();

        $this->assertSame(1, DB::table('notifications_inbox')->where('recipient_id', $customer->id)->where('type', 'service_request.rescheduled')->count());
        $this->assertDatabaseHas('service_request_status_history', ['service_request_id' => $id, 'from_status' => 'scheduled', 'to_status' => 'scheduled', 'note' => 'العميل طلب يوماً آخر']);
        $this->assertDatabaseHas('audit_logs', ['event_type' => 'service_request.rescheduled', 'target_id' => $id, 'actor_id' => $support->id]);

        // The requester sees the new appointment.
        $this->actingAsCustomer($customer);
        $this->getJson('/api/v1/mobile/service-requests/'.$id)->assertOk()
            ->assertJsonPath('data.service_request.scheduled_at', $newTime->utc()->toISOString());
    }

    public function test_reschedule_needs_a_future_time_a_reason_and_the_assignment(): void
    {
        $id = $this->submitRequest(User::factory()->create());
        $this->signInAs('support');
        $this->postJson('/api/v1/admin/service-requests/'.$id.'/claim')->assertOk();
        $this->postJson('/api/v1/admin/service-requests/'.$id.'/status', ['status' => 'contacted'])->assertOk();
        $this->postJson('/api/v1/admin/service-requests/'.$id.'/status', ['status' => 'scheduled', 'scheduled_at' => now()->addDay()->toIso8601String()])->assertOk();

        $this->postJson('/api/v1/admin/service-requests/'.$id.'/reschedule', ['scheduled_at' => now()->subDay()->toIso8601String(), 'reason' => 'سبب'])
            ->assertUnprocessable()->assertJsonValidationErrors(['scheduled_at'], 'error.details');
        $this->postJson('/api/v1/admin/service-requests/'.$id.'/reschedule', ['scheduled_at' => now()->addDays(2)->toIso8601String()])
            ->assertUnprocessable()->assertJsonValidationErrors(['reason'], 'error.details');

        // Another support member cannot touch a request claimed by someone else.
        $this->signInAs('support');
        $this->postJson('/api/v1/admin/service-requests/'.$id.'/reschedule', ['scheduled_at' => now()->addDays(2)->toIso8601String(), 'reason' => 'سبب كافٍ'])
            ->assertNotFound();

        $this->signInAs('sales');
        $this->postJson('/api/v1/admin/service-requests/'.$id.'/reschedule', ['scheduled_at' => now()->addDays(2)->toIso8601String(), 'reason' => 'سبب كافٍ'])
            ->assertForbidden();
    }
}
