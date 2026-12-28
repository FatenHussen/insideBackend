<?php

namespace Modules\Services\Tests\Feature;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\AccessControl\Database\Seeders\AccessControlDatabaseSeeder;
use Modules\Catalog\Database\Seeders\GeographySeeder;
use Modules\Catalog\Database\Seeders\PropertyReferenceSeeder;
use Modules\Identity\Infrastructure\Persistence\Models\User;
use Modules\Services\Database\Seeders\ServicesDatabaseSeeder;
use Modules\Services\Infrastructure\Persistence\Models\ServiceRequest;
use Tests\TestCase;

/**
 * The "added services" screen: the catalog before sign-in, when support
 * contacted the requester, and the appointment of a scheduled request.
 */
class ServiceScheduleTest extends TestCase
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
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-11-27T09:30:00Z'));
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    public function test_visitors_read_the_active_service_catalog_without_a_token(): void
    {
        $this->serviceType('inspection')->forceFill(['price_amount' => '25.0000', 'price_currency' => 'USD'])->save();
        $this->serviceType('professional_photography')->forceFill(['is_active' => false])->save();

        $public = $this->getJson('/api/v1/public/service-types')->assertOk()
            ->assertJsonCount(3, 'data.items')
            ->json('data.items');
        $byCode = array_column($public, null, 'code');
        $this->assertArrayNotHasKey('professional_photography', $byCode);
        $this->assertSame(['amount' => '25.0000', 'currency' => 'USD'], $byCode['inspection']['price']);
        // No price means "determined on contact" in the app.
        $this->assertNull($byCode['legal_consultation']['price']);

        // The same items as the signed-in list.
        $this->actingAsCustomer(User::factory()->create());
        $this->assertSame($public, $this->getJson('/api/v1/mobile/service-types')->assertOk()->json('data.items'));
    }

    public function test_scheduling_requires_an_appointment_that_both_sides_see(): void
    {
        $customer = User::factory()->create();
        $id = $this->submitRequest($customer);
        $this->signInAs('support');
        $this->postJson('/api/v1/admin/service-requests/'.$id.'/claim')->assertOk();

        // An appointment belongs only to the move to scheduled.
        $this->postJson('/api/v1/admin/service-requests/'.$id.'/status', ['status' => 'contacted', 'scheduled_at' => '2026-12-04T11:00:00Z'])
            ->assertUnprocessable()->assertJsonValidationErrors(['scheduled_at'], 'error.details');

        $this->postJson('/api/v1/admin/service-requests/'.$id.'/status', ['status' => 'contacted'])->assertOk()
            ->assertJsonPath('data.service_request.contacted_at', '2026-11-27T09:30:00.000000Z')
            ->assertJsonPath('data.service_request.scheduled_at', null);

        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-11-27T09:32:00Z'));
        $this->postJson('/api/v1/admin/service-requests/'.$id.'/status', ['status' => 'scheduled'])
            ->assertUnprocessable()->assertJsonValidationErrors(['scheduled_at'], 'error.details');
        $this->postJson('/api/v1/admin/service-requests/'.$id.'/status', ['status' => 'scheduled', 'scheduled_at' => 'next thursday-ish'])
            ->assertUnprocessable()->assertJsonValidationErrors(['scheduled_at'], 'error.details');
        $this->assertSame('contacted', ServiceRequest::query()->findOrFail($id)->status->value);

        // The appointment is kept as the same instant whatever offset was sent.
        $this->postJson('/api/v1/admin/service-requests/'.$id.'/status', ['status' => 'scheduled', 'scheduled_at' => '2026-12-04T11:00:00+03:00'])->assertOk()
            ->assertJsonPath('data.service_request.status', 'scheduled')
            ->assertJsonPath('data.service_request.scheduled_at', '2026-12-04T08:00:00.000000Z')
            ->assertJsonPath('data.service_request.contacted_at', '2026-11-27T09:30:00.000000Z');

        $notification = DB::table('notifications_inbox')->where('recipient_id', $customer->id)
            ->where('type', 'service_request.status_changed')->orderByDesc('created_at')->orderByDesc('id')->get()
            ->map(fn (object $row): array => json_decode((string) $row->data, true))
            ->firstWhere('status', 'scheduled');
        $this->assertSame('inspection', $notification['service_code']);
        $this->assertSame('2026-12-04T08:00:00.000000Z', $notification['scheduled_at']);

        $this->actingAsCustomer($customer);
        $this->getJson('/api/v1/mobile/service-requests/'.$id)->assertOk()
            ->assertJsonPath('data.service_request.status', 'scheduled')
            ->assertJsonPath('data.service_request.scheduled_at', '2026-12-04T08:00:00.000000Z')
            ->assertJsonPath('data.service_request.contacted_at', '2026-11-27T09:30:00.000000Z');
        $this->getJson('/api/v1/mobile/service-requests')->assertOk()
            ->assertJsonPath('data.items.0.scheduled_at', '2026-12-04T08:00:00.000000Z');
    }

    public function test_every_status_notification_names_the_service(): void
    {
        $customer = User::factory()->create();
        $id = $this->submitRequest($customer);
        $this->signInAs('support');
        $this->postJson('/api/v1/admin/service-requests/'.$id.'/claim')->assertOk();
        $this->postJson('/api/v1/admin/service-requests/'.$id.'/status', ['status' => 'contacted'])->assertOk();

        $this->actingAsCustomer($customer);
        $this->getJson('/api/v1/mobile/notifications')->assertOk()
            ->assertJsonPath('data.items.0.type', 'service_request.status_changed')
            ->assertJsonPath('data.items.0.data.service_code', 'inspection')
            ->assertJsonPath('data.items.0.data.status', 'contacted')
            ->assertJsonPath('data.items.0.data.scheduled_at', null)
            ->assertJsonPath('data.items.0.title.ar', 'طلب كشف ومعاينة قيد التنسيق')
            ->assertJsonPath('data.items.0.title.en', 'Your Inspection and viewing request is being arranged');
    }
}
