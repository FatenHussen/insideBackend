<?php

namespace Modules\Brokerage\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\AccessControl\Database\Seeders\AccessControlDatabaseSeeder;
use Modules\Identity\Infrastructure\Persistence\Models\StaffUser;
use Modules\Identity\Infrastructure\Persistence\Models\User;
use Tests\TestCase;

/**
 * FR-ADM-03 AC-3: the monthly report per employee covers inquiries assigned,
 * deals, and commissions due and collected, summed per currency and never
 * across currencies; the CSV export is audited.
 */
class BrokerageReportTest extends TestCase
{
    use InquiryTestHelpers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(AccessControlDatabaseSeeder::class);
    }

    public function test_monthly_report_totals_per_employee_and_per_currency(): void
    {
        $this->travelTo(now()->setDate(2026, 11, 20)->setTime(10, 0));
        $first = $this->staffWithRole('follow_up');
        $second = $this->staffWithRole('follow_up');

        // First employee: a USD deal with a collected SYP commission, a SYP
        // deal with a due USD commission, and an inquiry still open.
        $this->dealFor($first, ['deal_value' => '150000.5000', 'currency' => 'USD', 'deal_date' => '2026-11-05'], ['amount' => '3000.2500', 'currency' => 'SYP'], '2026-11-18');
        $this->dealFor($first, ['deal_value' => '250000000', 'currency' => 'SYP', 'deal_date' => '2026-11-19'], ['amount' => '1500.7500', 'currency' => 'USD']);
        $this->assignedInquiry($first);
        // Second employee: one USD deal with a due USD commission.
        $this->dealFor($second, ['deal_value' => '99999.9999', 'currency' => 'USD', 'deal_date' => '2026-11-20'], ['amount' => '0.0001', 'currency' => 'USD']);
        // A deal dated in the previous month is excluded from November.
        $this->dealFor($second, ['deal_value' => '1.0000', 'currency' => 'USD', 'deal_date' => '2026-10-31']);

        $this->signInAdmin();
        $report = $this->getJson('/api/v1/admin/brokerage-reports/monthly?month=2026-11')->assertOk()->json('data.report');

        $this->assertSame('2026-11', $report['month']);
        $rows = array_column($report['employees'], null, 'staff_id');

        $this->assertSame($first->full_name, $rows[$first->id]['staff_name']);
        $this->assertSame(3, $rows[$first->id]['inquiries_assigned']);
        $this->assertSame(2, $rows[$first->id]['deals_count']);
        $this->assertSame(['SYP' => '250000000.0000', 'USD' => '150000.5000'], $rows[$first->id]['deal_value']);
        $this->assertSame(['SYP' => '0.0000', 'USD' => '1500.7500'], $rows[$first->id]['commissions_due']);
        $this->assertSame(['SYP' => '3000.2500', 'USD' => '0.0000'], $rows[$first->id]['commissions_collected']);

        $this->assertSame(2, $rows[$second->id]['inquiries_assigned']);
        $this->assertSame(1, $rows[$second->id]['deals_count']);
        $this->assertSame(['SYP' => '0.0000', 'USD' => '99999.9999'], $rows[$second->id]['deal_value']);
        $this->assertSame(['SYP' => '0.0000', 'USD' => '0.0001'], $rows[$second->id]['commissions_due']);

        $this->assertSame(5, $report['totals']['inquiries_assigned']);
        $this->assertSame(3, $report['totals']['deals_count']);
        $this->assertSame(['SYP' => '250000000.0000', 'USD' => '250000.4999'], $report['totals']['deal_value']);
        $this->assertSame(['SYP' => '0.0000', 'USD' => '1500.7501'], $report['totals']['commissions_due']);

        // October only holds the back-dated deal.
        $october = $this->getJson('/api/v1/admin/brokerage-reports/monthly?month=2026-10')->assertOk()->json('data.report');
        $this->assertSame(1, $october['totals']['deals_count']);
        $this->assertSame('1.0000', $october['totals']['deal_value']['USD']);
        $this->assertSame(0, $october['totals']['inquiries_assigned']);
    }

    public function test_csv_export_is_audited_and_report_requires_permission(): void
    {
        $this->travelTo(now()->setDate(2026, 11, 20)->setTime(10, 0));
        $employee = $this->staffWithRole('follow_up');
        $this->dealFor($employee, ['deal_value' => '1200.5000', 'currency' => 'USD', 'deal_date' => '2026-11-10']);

        $this->signIn($employee);
        $this->getJson('/api/v1/admin/brokerage-reports/monthly?month=2026-11')->assertForbidden();
        $this->get('/api/v1/admin/brokerage-reports/monthly/export?month=2026-11')->assertForbidden();

        // Viewing the report does not include exporting it.
        $viewer = $this->staffWithRole('follow_up');
        $viewer->givePermissionTo('brokerage_reports.view');
        $this->signIn($viewer);
        $this->getJson('/api/v1/admin/brokerage-reports/monthly?month=2026-11')->assertOk();
        $this->get('/api/v1/admin/brokerage-reports/monthly/export?month=2026-11')->assertForbidden();

        $this->signInAdmin();
        $this->getJson('/api/v1/admin/brokerage-reports/monthly?month=2026-13')->assertUnprocessable();
        $this->getJson('/api/v1/admin/brokerage-reports/monthly')->assertUnprocessable();

        $response = $this->get('/api/v1/admin/brokerage-reports/monthly/export?month=2026-11')->assertOk();
        $this->assertStringContainsString('text/csv', (string) $response->headers->get('Content-Type'));
        $csv = $response->streamedContent();
        $this->assertStringContainsString('deal_value_SYP,deal_value_USD', $csv);
        $this->assertStringContainsString($employee->id, $csv);
        $this->assertStringContainsString('1200.5000', $csv);
        $this->assertDatabaseHas('audit_logs', ['event_type' => 'brokerage_report.exported']);
    }

    /**
     * Drive one inquiry assigned to the employee through to a recorded deal,
     * optionally with a commission and its collection date.
     *
     * @param  array<string, string>  $deal
     * @param  array<string, string>|null  $commission
     */
    private function dealFor(StaffUser $employee, array $deal, ?array $commission = null, ?string $collectedOn = null): void
    {
        $inquiryId = $this->assignedInquiry($employee);
        $this->signIn($employee);
        $this->advanceToNegotiation($inquiryId);
        $this->recordDeal($inquiryId, $deal);

        if ($commission !== null) {
            $this->postJson('/api/v1/admin/inquiries/'.$inquiryId.'/commission', $commission)->assertCreated();
        }
        if ($collectedOn !== null) {
            $this->postJson('/api/v1/admin/inquiries/'.$inquiryId.'/commission/collect', ['collected_at' => $collectedOn, 'method_note' => 'Cash'])->assertOk();
        }
    }

    private function assignedInquiry(StaffUser $employee): string
    {
        $inquiryId = $this->inquiryFor(User::factory()->create(), $this->ownerListing());
        $this->signInAdmin();
        $this->postJson('/api/v1/admin/inquiries/'.$inquiryId.'/assign', ['staff_id' => $employee->id])->assertOk();
        $this->assertSame(1, DB::table('brokerage_inquiry_activities')->where('inquiry_id', $inquiryId)->where('type', 'assigned')->count());

        return $inquiryId;
    }
}
