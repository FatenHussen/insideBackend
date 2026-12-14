<?php

namespace Modules\Brokerage\Http\Controllers\Api\V1;

use App\Shared\Contracts\AuditRecorder;
use App\Shared\Http\ApiResponse;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\Brokerage\Application\Services\BrokerageMonthlyReport;
use Modules\Brokerage\Http\Requests\MonthlyReportRequest;
use Modules\Brokerage\Infrastructure\Persistence\Models\BrokerageDeal;
use Modules\Identity\Infrastructure\Persistence\Models\StaffUser;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * FR-ADM-03 AC-3: the monthly per-employee brokerage report, as JSON or as an
 * audited CSV export. Amounts are per currency and never combined.
 */
final class BrokerageReportController extends Controller
{
    public function __construct(private BrokerageMonthlyReport $reports, private AuditRecorder $audit) {}

    public function monthly(MonthlyReportRequest $request): JsonResponse
    {
        $this->staff($request);

        return ApiResponse::success($request, ['report' => $this->reports->forMonth($this->month($request))]);
    }

    public function export(MonthlyReportRequest $request): StreamedResponse
    {
        $staff = $this->staff($request);
        $report = $this->reports->forMonth($this->month($request));

        $this->audit->record('brokerage_report.exported', $staff, null, null, [
            'report' => 'brokerage_monthly',
            'month' => $report['month'],
            'row_count' => count($report['employees']),
        ]);

        $columns = ['staff_id', 'staff_name', 'inquiries_assigned', 'deals_count'];
        foreach (['deal_value', 'commissions_due', 'commissions_collected'] as $field) {
            foreach (BrokerageDeal::CURRENCIES as $currency) {
                $columns[] = $field.'_'.$currency;
            }
        }

        return new StreamedResponse(function () use ($report, $columns): void {
            $handle = fopen('php://output', 'wb');
            if ($handle === false) {
                return;
            }

            /** A byte order mark lets spreadsheet tools read Arabic names as UTF-8. */
            fwrite($handle, "\xEF\xBB\xBF");
            fputcsv($handle, $columns, escape: '');
            foreach ($report['employees'] as $employee) {
                $line = [$employee['staff_id'], $this->cell((string) $employee['staff_name']), (string) $employee['inquiries_assigned'], (string) $employee['deals_count']];
                foreach (['deal_value', 'commissions_due', 'commissions_collected'] as $field) {
                    foreach (BrokerageDeal::CURRENCIES as $currency) {
                        $line[] = $employee[$field][$currency] ?? '0.0000';
                    }
                }
                fputcsv($handle, $line, escape: '');
            }
            fclose($handle);
        }, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="brokerage-report-'.$report['month'].'.csv"',
            'Cache-Control' => 'no-store',
        ]);
    }

    /** Neutralises spreadsheet formula injection in free-text cells. */
    private function cell(string $text): string
    {
        return preg_match('/^[=+\-@\t\r]/', $text) === 1 ? "'".$text : $text;
    }

    private function month(MonthlyReportRequest $request): CarbonImmutable
    {
        $month = CarbonImmutable::createFromFormat('!Y-m', $request->string('month')->toString());
        abort_unless($month instanceof CarbonImmutable, 422);

        return $month;
    }

    private function staff(Request $request): StaffUser
    {
        $staff = $request->user('staff');
        abort_unless($staff instanceof StaffUser, 401);

        return $staff;
    }
}
