<?php

namespace Modules\Analytics\Http\Controllers\Api\V1;

use App\Shared\Contracts\AuditRecorder;
use App\Shared\Http\ApiResponse;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\Analytics\Application\Services\MetricsDashboard;
use Modules\Identity\Infrastructure\Persistence\Models\StaffUser;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** FR-ADM-10 metrics dashboard with period filter, comparison and audited export. */
final class MetricsController extends Controller
{
    public function __construct(private MetricsDashboard $dashboard, private AuditRecorder $audit) {}

    public function show(Request $request): JsonResponse
    {
        [$from, $to] = $this->period($request);

        return ApiResponse::success($request, $this->dashboard->report($from, $to));
    }

    /** CSV of the period's indicators, without any personal data. */
    public function export(Request $request): StreamedResponse
    {
        $staff = $request->user('staff');
        abort_unless($staff instanceof StaffUser, 401);
        [$from, $to] = $this->period($request);
        $report = $this->dashboard->report($from, $to);
        $this->audit->record('analytics.exported', $staff, null, null, ['from' => $report['period']['from'], 'to' => $report['period']['to']]);

        return response()->streamDownload(function () use ($report): void {
            $out = fopen('php://output', 'wb');
            if ($out === false) {
                return;
            }
            fputcsv($out, ['metric', 'current', 'previous']);
            foreach ($report['metrics'] as $metric => $value) {
                $previous = $report['previous_metrics'][$metric] ?? null;
                fputcsv($out, [$metric, is_array($value) ? json_encode($value) : $value, is_array($previous) ? json_encode($previous) : $previous]);
            }
            fclose($out);
        }, 'inside-metrics-'.$from->toDateString().'-'.$to->toDateString().'.csv', ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'no-store']);
    }

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable} */
    private function period(Request $request): array
    {
        $data = $request->validate([
            'from' => ['sometimes', 'date'],
            'to' => ['sometimes', 'date', 'after:from'],
        ]);
        $to = isset($data['to']) ? CarbonImmutable::parse($data['to'])->endOfDay() : CarbonImmutable::now();
        $from = isset($data['from']) ? CarbonImmutable::parse($data['from'])->startOfDay() : $to->subDays(30);
        abort_if($from->diffInDays($to) > 400, 422, 'The period may not exceed 400 days.');

        return [$from, $to];
    }
}
