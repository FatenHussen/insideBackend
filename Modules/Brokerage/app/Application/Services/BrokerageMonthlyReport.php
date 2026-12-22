<?php

namespace Modules\Brokerage\Application\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Modules\Brokerage\Infrastructure\Persistence\Models\BrokerageCommission;
use Modules\Brokerage\Infrastructure\Persistence\Models\BrokerageDeal;
use Modules\Brokerage\Infrastructure\Persistence\Models\BrokerageInquiryActivity;
use Modules\Identity\Infrastructure\Persistence\Models\StaffUser;

/**
 * FR-ADM-03 AC-3: the monthly report per employee.
 *
 * - `inquiries_assigned`: distinct inquiries assigned to the employee during
 *   the month.
 * - `deals_count` / `deal_value`: deals whose deal date falls in the month,
 *   attributed to the employee responsible for the inquiry.
 * - `commissions_due`: the uncollected balance of commissions recorded in the
 *   month that are not yet fully collected.
 * - `commissions_collected`: collected instalments (not reversed) whose
 *   offline collection date falls in the month.
 *
 * Money is summed per currency with exact decimal arithmetic and is never
 * converted or added across currencies.
 *
 * @phpstan-type MoneyTotals array<string, string>
 * @phpstan-type EmployeeRow array{staff_id: string, staff_name: string|null, inquiries_assigned: int, deals_count: int, deal_value: MoneyTotals, commissions_due: MoneyTotals, commissions_collected: MoneyTotals}
 * @phpstan-type Report array{month: string, currencies: list<string>, employees: list<EmployeeRow>, totals: array{inquiries_assigned: int, deals_count: int, deal_value: MoneyTotals, commissions_due: MoneyTotals, commissions_collected: MoneyTotals}}
 */
final class BrokerageMonthlyReport
{
    private const SCALE = 4;

    /** @return Report */
    public function forMonth(CarbonImmutable $monthStart): array
    {
        $start = $monthStart->startOfMonth();
        $end = $start->addMonth();

        /** @var array<string, EmployeeRow> $rows */
        $rows = [];

        $assignments = BrokerageInquiryActivity::query()
            ->where('type', BrokerageInquiryActivity::TYPE_ASSIGNED)
            ->whereNotNull('assigned_staff_id')
            ->where('occurred_at', '>=', $start)
            ->where('occurred_at', '<', $end)
            ->get(['assigned_staff_id', 'inquiry_id']);
        $assignedInquiries = [];
        foreach ($assignments as $assignment) {
            $assignedInquiries[(string) $assignment->assigned_staff_id][$assignment->inquiry_id] = true;
        }
        foreach ($assignedInquiries as $staffId => $inquiries) {
            $this->ensureRow($rows, $staffId);
            $rows[$staffId]['inquiries_assigned'] = count($inquiries);
        }

        $deals = BrokerageDeal::query()
            ->where('deal_date', '>=', $start->toDateString())
            ->where('deal_date', '<', $end->toDateString())
            ->get(['responsible_staff_id', 'deal_value', 'currency']);
        foreach ($deals as $deal) {
            $staffId = $deal->responsible_staff_id;
            $this->ensureRow($rows, $staffId);
            $rows[$staffId]['deals_count']++;
            $rows[$staffId]['deal_value'] = $this->add($rows[$staffId]['deal_value'], $deal->currency, $deal->deal_value);
        }

        // Still due: the uncollected balance of commissions recorded in the month.
        $due = BrokerageCommission::query()
            ->whereIn('status', [BrokerageCommission::STATUS_DUE, BrokerageCommission::STATUS_PARTIALLY_COLLECTED])
            ->where('recorded_at', '>=', $start)
            ->where('recorded_at', '<', $end)
            ->get(['responsible_staff_id', 'amount', 'collected_amount', 'currency']);
        foreach ($due as $commission) {
            $staffId = $commission->responsible_staff_id;
            $this->ensureRow($rows, $staffId);
            $rows[$staffId]['commissions_due'] = $this->add($rows[$staffId]['commissions_due'], $commission->currency, $commission->remainingAmount());
        }

        // Collected: every instalment not reversed, by its offline collection date.
        $collected = DB::table('brokerage_commission_collections as collection')
            ->join('brokerage_commissions as commission', 'commission.id', '=', 'collection.commission_id')
            ->whereNull('collection.reversed_at')
            ->where('collection.collected_on', '>=', $start->toDateString())
            ->where('collection.collected_on', '<', $end->toDateString())
            ->get(['commission.responsible_staff_id', 'commission.currency', 'collection.amount']);
        foreach ($collected as $collection) {
            $staffId = (string) $collection->responsible_staff_id;
            $this->ensureRow($rows, $staffId);
            $rows[$staffId]['commissions_collected'] = $this->add($rows[$staffId]['commissions_collected'], (string) $collection->currency, (string) $collection->amount);
        }

        $names = StaffUser::query()->whereIn('id', array_keys($rows))->pluck('full_name', 'id');
        $totals = [
            'inquiries_assigned' => 0,
            'deals_count' => 0,
            'deal_value' => $this->zero(),
            'commissions_due' => $this->zero(),
            'commissions_collected' => $this->zero(),
        ];
        foreach ($rows as $staffId => $row) {
            $rows[$staffId]['staff_name'] = isset($names[$staffId]) ? (string) $names[$staffId] : null;
            $totals['inquiries_assigned'] += $row['inquiries_assigned'];
            $totals['deals_count'] += $row['deals_count'];
            foreach (['deal_value', 'commissions_due', 'commissions_collected'] as $field) {
                foreach ($row[$field] as $currency => $amount) {
                    $totals[$field] = $this->add($totals[$field], $currency, $amount);
                }
            }
        }

        $employees = array_values($rows);
        usort($employees, fn (array $a, array $b): int => strcmp((string) $a['staff_name'], (string) $b['staff_name']) ?: strcmp($a['staff_id'], $b['staff_id']));

        return [
            'month' => $start->format('Y-m'),
            'currencies' => BrokerageDeal::CURRENCIES,
            'employees' => $employees,
            'totals' => $totals,
        ];
    }

    /**
     * @param  array<string, EmployeeRow>  $rows
     */
    private function ensureRow(array &$rows, string $staffId): void
    {
        if (! isset($rows[$staffId])) {
            $rows[$staffId] = [
                'staff_id' => $staffId,
                'staff_name' => null,
                'inquiries_assigned' => 0,
                'deals_count' => 0,
                'deal_value' => $this->zero(),
                'commissions_due' => $this->zero(),
                'commissions_collected' => $this->zero(),
            ];
        }
    }

    /**
     * @param  MoneyTotals  $totals
     * @return MoneyTotals
     */
    private function add(array $totals, string $currency, string $amount): array
    {
        $totals[$currency] = bcadd($totals[$currency] ?? '0', $amount, self::SCALE);

        return $totals;
    }

    /** @return MoneyTotals */
    private function zero(): array
    {
        return array_fill_keys(BrokerageDeal::CURRENCIES, bcadd('0', '0', self::SCALE));
    }
}
