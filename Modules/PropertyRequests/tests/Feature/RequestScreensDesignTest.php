<?php

namespace Modules\PropertyRequests\Tests\Feature;

use Carbon\CarbonImmutable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\PropertyRequests\Infrastructure\Persistence\Models\PropertyRequest;
use Tests\TestCase;

/**
 * What the approved request screens show beyond the basic flow: the
 * «REQ-0148» number, «حذف» on a rejected or closed request (1:10385), the
 * card title, the «عندك 3 طلبات مفتوحة» sheet (1:8361) and the seeker
 * notification texts (1:10441).
 */
class RequestScreensDesignTest extends TestCase
{
    use PropertyRequestTestHelpers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRequestFixtures();
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    public function test_references_are_sequential_with_at_least_four_digits(): void
    {
        $first = $this->submitRequest($this->seeker());
        $second = $this->submitRequest($this->seeker());

        $this->assertDatabaseHas('property_requests', ['id' => $first, 'reference' => 'REQ-0001', 'reference_number' => 1]);
        $this->assertDatabaseHas('property_requests', ['id' => $second, 'reference' => 'REQ-0002', 'reference_number' => 2]);

        PropertyRequest::query()->whereKey($second)->update(['reference_number' => 9999, 'reference' => 'REQ-9999']);
        $seeker = $this->seeker();
        $this->actingAsSeeker($seeker);
        $this->postJson('/api/v1/mobile/requests', $this->requestPayload())->assertCreated()
            ->assertJsonPath('data.request.reference', 'REQ-10000');
    }

    public function test_the_migration_renumbers_existing_requests_in_filing_order(): void
    {
        /** @var Migration $migration */
        $migration = require base_path('Modules/PropertyRequests/database/migrations/2026_12_28_175327_add_sequential_reference_to_property_requests_table.php');
        $migration->down();

        $seekerId = $this->seeker()->id;
        $filed = ['2026-12-03 10:00:00' => 'REQ-261203-ZZZZZZ', '2026-12-01 09:00:00' => 'REQ-261201-AAAAAA', '2026-12-02 08:00:00' => 'REQ-261202-MMMMMM'];
        $ids = [];
        foreach ($filed as $createdAt => $reference) {
            $ids[$createdAt] = (string) Str::uuid();
            DB::table('property_requests')->insert([
                'id' => $ids[$createdAt],
                'reference' => $reference,
                'seeker_user_id' => $seekerId,
                'purpose_id' => $this->purposeId(),
                'property_type_id' => $this->typeId(),
                'region_id' => $this->regionId(),
                'budget_min' => '0',
                'budget_max' => '100000',
                'budget_currency' => 'USD',
                'status' => PropertyRequest::STATUS_PENDING_REVIEW,
                'last_activity_at' => $createdAt,
                'created_at' => $createdAt,
                'updated_at' => $createdAt,
            ]);
        }

        $migration->up();

        $this->assertDatabaseHas('property_requests', ['id' => $ids['2026-12-01 09:00:00'], 'reference' => 'REQ-0001', 'reference_number' => 1]);
        $this->assertDatabaseHas('property_requests', ['id' => $ids['2026-12-02 08:00:00'], 'reference' => 'REQ-0002', 'reference_number' => 2]);
        $this->assertDatabaseHas('property_requests', ['id' => $ids['2026-12-03 10:00:00'], 'reference' => 'REQ-0003', 'reference_number' => 3]);

        // The next submission continues the sequence.
        $this->actingAsSeeker($this->seeker());
        $this->postJson('/api/v1/mobile/requests', $this->requestPayload())->assertCreated()
            ->assertJsonPath('data.request.reference', 'REQ-0004');
    }

    public function test_a_seeker_deletes_only_a_rejected_or_closed_request_and_the_team_keeps_it(): void
    {
        $seeker = $this->seeker();
        $open = $this->submitRequest($seeker);
        $rejected = $this->submitRequest($seeker);
        $closed = $this->submitRequest($seeker);
        $this->signInAs('admin');
        $this->postJson('/api/v1/admin/requests/'.$rejected.'/reject', ['reason_code' => 'unrealistic_budget'])->assertOk();

        $this->actingAsSeeker($seeker);
        $this->postJson('/api/v1/mobile/requests/'.$closed.'/close', ['reason' => 'found_elsewhere'])->assertOk();

        $this->deleteJson('/api/v1/mobile/requests/'.$open)->assertStatus(409)
            ->assertJsonPath('error.code', 'REQUEST_NOT_DELETABLE');
        $this->assertDatabaseHas('property_requests', ['id' => $open, 'seeker_hidden_at' => null]);

        // Another seeker cannot delete it.
        $this->actingAsSeeker($this->seeker());
        $this->deleteJson('/api/v1/mobile/requests/'.$rejected)->assertNotFound();

        $this->actingAsSeeker($seeker);
        $this->deleteJson('/api/v1/mobile/requests/'.$rejected)->assertOk()->assertJsonPath('data.deleted', true);
        $this->deleteJson('/api/v1/mobile/requests/'.$closed)->assertOk()->assertJsonPath('data.deleted', true);
        // A retry is safe.
        $this->deleteJson('/api/v1/mobile/requests/'.$rejected)->assertOk()->assertJsonPath('data.deleted', true);

        $this->getJson('/api/v1/mobile/requests')->assertOk()
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.id', $open)
            ->assertJsonPath('data.summary.open_count', 1)
            ->assertJsonPath('data.pagination.total', 1);
        $this->getJson('/api/v1/mobile/requests/'.$rejected)->assertNotFound();
        $this->getJson('/api/v1/mobile/requests/'.$rejected.'/offers')->assertNotFound();
        $this->getJson('/api/v1/mobile/requests/'.$closed.'/matches')->assertNotFound();

        // The row and its timeline stay for the team.
        $this->assertDatabaseCount('property_requests', 3);
        $this->assertDatabaseHas('property_request_events', [
            'request_id' => $rejected, 'event_type' => 'request.hidden_by_seeker', 'visible_to_seeker' => false,
        ]);
        $this->signInAs('admin');
        $response = $this->getJson('/api/v1/admin/requests/'.$rejected)->assertOk()
            ->assertJsonPath('data.request.status', PropertyRequest::STATUS_REJECTED);
        $this->assertNotNull($response->json('data.request.seeker_hidden_at'));
    }

    public function test_cards_carry_the_request_title(): void
    {
        $seeker = $this->seeker();
        $sale = $this->submitRequest($seeker);
        $rent = $this->submitRequest($seeker, ['purpose_id' => $this->purposeId('rent'), 'region_id' => $this->regionId('damascus-malki')]);

        $this->getJson('/api/v1/mobile/requests/'.$sale)->assertOk()
            ->assertJsonPath('data.request.title', ['ar' => 'شقة للشراء في المزة', 'en' => 'Apartment to buy in Mazzeh']);
        $items = collect($this->getJson('/api/v1/mobile/requests')->assertOk()->json('data.items'))->keyBy('id');
        $this->assertSame('شقة للإيجار في المالكي', $items[$rent]['title']['ar']);
        $this->assertSame('شقة للشراء في المزة', $items[$sale]['title']['ar']);
    }

    public function test_the_limit_refusal_lists_the_open_requests_for_the_sheet(): void
    {
        $seeker = $this->seeker();
        $first = $this->submitRequest($seeker);
        $this->submitRequest($seeker, ['property_type_id' => $this->typeId('office'), 'region_id' => $this->regionId('damascus-abu-rummaneh')]);
        $this->submitRequest($seeker, ['purpose_id' => $this->purposeId('rent')]);
        $this->acceptAsAdmin($first);

        $this->actingAsSeeker($seeker);
        $response = $this->postJson('/api/v1/mobile/requests', $this->requestPayload())->assertStatus(409)
            ->assertJsonPath('error.code', 'OPEN_REQUEST_LIMIT_REACHED')
            ->assertJsonPath('error.details.open_count', 3)
            ->assertJsonPath('error.details.open_limit', PropertyRequest::MAX_OPEN_PER_SEEKER)
            ->assertJsonCount(3, 'error.details.open_requests');

        $rows = collect($response->json('error.details.open_requests'))->keyBy('id');
        $this->assertSame(['ar' => 'شقة للشراء في المزة', 'en' => 'Apartment to buy in Mazzeh'], $rows[$first]['title']);
        $this->assertSame('searching', $rows[$first]['stage']);
        $this->assertSame(PropertyRequest::query()->findOrFail($first)->reference, $rows[$first]['reference']);
        $this->assertContains('under_review', $rows->pluck('stage')->all());
    }

    public function test_the_rejection_notification_names_the_request_like_the_design(): void
    {
        $seeker = $this->seeker();
        $id = $this->submitRequest($seeker, ['purpose_id' => $this->purposeId('rent'), 'region_id' => $this->regionId('damascus-malki')]);
        $this->signInAs('admin');
        $this->postJson('/api/v1/admin/requests/'.$id.'/reject', ['reason_code' => 'unrealistic_budget', 'note' => 'At least 450 USD'])->assertOk();

        $notice = DB::table('notifications_inbox')->where('recipient_id', $seeker->id)->where('type', 'request.rejected')->first();
        $this->assertNotNull($notice);
        $this->assertSame('انرفض طلبك «شقة للإيجار في المالكي»', $notice->title_ar);
        $this->assertSame('شوف السبب وعدّل الطلب', $notice->body_ar);
        $this->assertSame('Your request “Apartment to rent in Malki” was rejected', $notice->title_en);

        $data = json_decode((string) $notice->data, true);
        $this->assertSame('شقة للإيجار في المالكي', $data['summary_ar']);
        $this->assertSame('Apartment to rent in Malki', $data['summary_en']);
        $this->assertSame($id, $data['request_id']);
        $this->assertSame(PropertyRequest::query()->findOrFail($id)->reference, $data['reference']);
        $this->assertSame('unrealistic_budget', $data['reason_code']);
        $this->assertSame('الميزانية أقل بكثير من أسعار المنطقة — At least 450 USD', $data['reason_ar']);
        $this->assertSame('Budget far below prices in the area — At least 450 USD', $data['reason_en']);
    }

    public function test_the_still_searching_notification_names_the_request_like_the_design(): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-05T09:00:00Z'));
        $seeker = $this->seeker();
        $id = $this->submitRequest($seeker);
        $this->acceptAsAdmin($id);

        CarbonImmutable::setTestNow(CarbonImmutable::parse('2027-01-05T09:00:00Z'));
        $this->artisan('property-requests:ask-continuation')->assertSuccessful();

        $notice = DB::table('notifications_inbox')->where('recipient_id', $seeker->id)->where('type', 'request.continuation_question')->first();
        $this->assertNotNull($notice);
        $this->assertSame('ما زلت تبحث عن «شقة للشراء في المزة»؟', $notice->title_ar);
        $this->assertSame('جاوب حتى نضل نبعتلك عروض', $notice->body_ar);
        $this->assertSame('Still searching for “Apartment to buy in Mazzeh”?', $notice->title_en);

        $data = json_decode((string) $notice->data, true);
        $this->assertSame($id, $data['request_id']);
        $this->assertSame(PropertyRequest::query()->findOrFail($id)->reference, $data['reference']);
        $this->assertSame('شقة للشراء في المزة', $data['summary_ar']);
        $this->assertSame('Apartment to buy in Mazzeh', $data['summary_en']);
        $this->assertSame(30, $data['inactive_days']);
    }
}
