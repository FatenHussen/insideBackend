<?php

namespace Modules\Brokerage\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\AccessControl\Database\Seeders\AccessControlDatabaseSeeder;
use Tests\TestCase;

/**
 * Commission ledger (business decision 2026-12-22): collection in
 * instalments, reversal of a collection and correction of the amount, each
 * kept with its reason, and reports built from the ledger.
 */
class CommissionLedgerTest extends TestCase
{
    use InquiryTestHelpers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(AccessControlDatabaseSeeder::class);
    }

    public function test_a_commission_is_collected_in_instalments_up_to_its_amount(): void
    {
        $inquiryId = $this->inquiryWithCommission('1000');
        $url = '/api/v1/admin/inquiries/'.$inquiryId.'/commission/collect';
        $day = now()->subDay()->toDateString();

        $this->postJson($url, ['collected_at' => $day, 'method_note' => 'First instalment', 'amount' => '400'])->assertOk()
            ->assertJsonPath('data.commission.status', 'partially_collected')
            ->assertJsonPath('data.commission.collected_amount', '400.0000')
            ->assertJsonPath('data.commission.remaining_amount', '600.0000')
            ->assertJsonPath('data.commission.collected_at', null)
            ->assertJsonCount(1, 'data.commission.collections');

        // A double submit of the same instalment is a retry, not a second payment.
        $this->postJson($url, ['collected_at' => $day, 'method_note' => 'First instalment', 'amount' => '400'])->assertOk()
            ->assertJsonCount(1, 'data.commission.collections');

        $this->postJson($url, ['collected_at' => $day, 'method_note' => 'Too much', 'amount' => '700'])
            ->assertUnprocessable()->assertJsonPath('error.code', 'COLLECTION_EXCEEDS_BALANCE')
            ->assertJsonPath('error.details.remaining_amount', '600.0000');
        $this->postJson($url, ['collected_at' => $day, 'method_note' => 'Bad amount', 'amount' => '1.23456'])->assertUnprocessable();

        // Without an amount the remaining balance is collected.
        $this->postJson($url, ['collected_at' => $day, 'method_note' => 'Balance'])->assertOk()
            ->assertJsonPath('data.commission.status', 'collected')
            ->assertJsonPath('data.commission.collected_amount', '1000.0000')
            ->assertJsonPath('data.commission.remaining_amount', '0.0000')
            ->assertJsonPath('data.commission.collected_at', $day);
        $this->postJson($url, ['collected_at' => $day, 'method_note' => 'Again'])
            ->assertConflict()->assertJsonPath('error.code', 'COMMISSION_ALREADY_COLLECTED');

        $this->assertSame(1, \DB::table('analytics_events')->where('event_type', 'commission.collected')->count());
    }

    public function test_a_collection_can_be_reversed_once_with_a_reason(): void
    {
        $inquiryId = $this->inquiryWithCommission('500');
        $day = now()->subDay()->toDateString();
        $collectionId = $this->postJson('/api/v1/admin/inquiries/'.$inquiryId.'/commission/collect', ['collected_at' => $day, 'method_note' => 'Recorded in error'])
            ->assertOk()->assertJsonPath('data.commission.status', 'collected')->json('data.commission.collections.0.id');

        $reverse = '/api/v1/admin/inquiries/'.$inquiryId.'/commission/collections/'.$collectionId.'/reverse';
        $this->postJson($reverse, [])->assertUnprocessable();
        $this->postJson($reverse, ['reason' => 'Cheque bounced'])->assertOk()
            ->assertJsonPath('data.commission.status', 'due')
            ->assertJsonPath('data.commission.collected_amount', '0.0000')
            ->assertJsonPath('data.commission.collected_at', null)
            ->assertJsonPath('data.commission.collections.0.reversal_reason', 'Cheque bounced');
        $this->postJson($reverse, ['reason' => 'Again'])->assertConflict()->assertJsonPath('error.code', 'COLLECTION_ALREADY_REVERSED');

        $this->assertDatabaseHas('audit_logs', ['event_type' => 'commission.collection_reversed']);
        // The reversed amount no longer counts in the monthly report.
        $this->getJson('/api/v1/admin/brokerage-reports/monthly?month='.now()->subDay()->format('Y-m'))->assertOk()
            ->assertJsonPath('data.report.totals.commissions_collected.USD', '0.0000');
    }

    public function test_the_amount_is_corrected_with_a_reason_but_not_below_what_was_collected(): void
    {
        $inquiryId = $this->inquiryWithCommission('1000');
        $day = now()->subDay()->toDateString();
        $this->postJson('/api/v1/admin/inquiries/'.$inquiryId.'/commission/collect', ['collected_at' => $day, 'method_note' => 'Part', 'amount' => '300'])->assertOk();

        $adjust = '/api/v1/admin/inquiries/'.$inquiryId.'/commission/adjust';
        $this->postJson($adjust, ['amount' => '200', 'reason' => 'Agreed discount'])
            ->assertUnprocessable()->assertJsonPath('error.code', 'COMMISSION_BELOW_COLLECTED');
        $this->postJson($adjust, ['amount' => '300', 'reason' => 'Owner paid less than agreed'])->assertOk()
            ->assertJsonPath('data.commission.amount', '300.0000')
            ->assertJsonPath('data.commission.status', 'collected')
            ->assertJsonPath('data.commission.adjustments.0.old_amount', '1000.0000')
            ->assertJsonPath('data.commission.adjustments.0.new_amount', '300.0000')
            ->assertJsonPath('data.commission.adjustments.0.reason', 'Owner paid less than agreed');
        $this->assertDatabaseHas('audit_logs', ['event_type' => 'commission.adjusted']);
    }

    public function test_only_holders_of_commissions_adjust_may_correct_or_reverse(): void
    {
        $inquiryId = $this->inquiryWithCommission('1000');
        $collectionId = $this->postJson('/api/v1/admin/inquiries/'.$inquiryId.'/commission/collect', ['collected_at' => now()->toDateString(), 'method_note' => 'Cash'])
            ->assertOk()->json('data.commission.collections.0.id');

        // Follow-up records and collects commissions but cannot correct or reverse them.
        $followUp = $this->staffWithRole('follow_up');
        $this->signIn($followUp);
        $this->postJson('/api/v1/admin/inquiries/'.$inquiryId.'/commission/adjust', ['amount' => '900', 'reason' => 'Try'])->assertForbidden();
        $this->postJson('/api/v1/admin/inquiries/'.$inquiryId.'/commission/collections/'.$collectionId.'/reverse', ['reason' => 'Try'])->assertForbidden();
    }

    /** An inquiry in the deal stage with a recorded USD commission, signed in as admin. */
    private function inquiryWithCommission(string $amount): string
    {
        $inquiryId = $this->newInquiry();
        $this->signInAdmin();
        $this->advanceToNegotiation($inquiryId);
        $this->recordDeal($inquiryId);
        $this->postJson('/api/v1/admin/inquiries/'.$inquiryId.'/commission', ['amount' => $amount, 'currency' => 'USD'])->assertCreated();

        return $inquiryId;
    }
}
