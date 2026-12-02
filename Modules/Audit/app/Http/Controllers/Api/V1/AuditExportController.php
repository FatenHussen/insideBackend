<?php

namespace Modules\Audit\Http\Controllers\Api\V1;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Arr;
use Modules\Audit\Application\Services\AuditCsvExporter;
use Modules\Audit\Application\Services\AuditLogFilter;
use Modules\Audit\Http\Requests\ListAuditLogsRequest;
use Modules\Audit\Http\Requests\ListSensitiveAccessLogsRequest;
use Modules\Audit\Infrastructure\Persistence\Models\AuditLog;
use Modules\Audit\Infrastructure\Persistence\Models\SensitiveAccessLog;
use Modules\Identity\Infrastructure\Persistence\Models\StaffUser;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * audit.export: CSV export of the action log and the access log, using the
 * same filters as their screens. Each export is recorded in the action log.
 */
class AuditExportController extends Controller
{
    private const AUDIT_COLUMNS = ['occurred_at', 'event_type', 'actor_type', 'actor_id', 'target_type', 'target_id', 'request_id', 'metadata', 'before_values', 'after_values'];

    private const ACCESS_COLUMNS = ['occurred_at', 'actor_type', 'actor_id', 'target_type', 'target_id', 'field', 'purpose', 'request_id'];

    public function __construct(private AuditLogFilter $filter, private AuditCsvExporter $exporter) {}

    public function auditLogs(ListAuditLogsRequest $request): StreamedResponse
    {
        $filters = Arr::except($request->validated(), ['page', 'per_page']);
        $query = $this->filter->apply(AuditLog::query(), $filters, ListAuditLogsRequest::EXACT_FILTERS);

        return $this->exporter->export($query, self::AUDIT_COLUMNS, 'audit-logs', $filters, $this->actor($request));
    }

    public function accessLogs(ListSensitiveAccessLogsRequest $request): StreamedResponse
    {
        $filters = Arr::except($request->validated(), ['page', 'per_page']);
        $query = $this->filter->apply(SensitiveAccessLog::query(), $filters, ListSensitiveAccessLogsRequest::EXACT_FILTERS);

        return $this->exporter->export($query, self::ACCESS_COLUMNS, 'sensitive-access-logs', $filters, $this->actor($request));
    }

    private function actor(Request $request): StaffUser
    {
        $actor = $request->user('staff');
        abort_unless($actor instanceof StaffUser, 401);

        return $actor;
    }
}
