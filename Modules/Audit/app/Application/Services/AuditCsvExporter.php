<?php

namespace Modules\Audit\Application\Services;

use App\Shared\Contracts\AuditRecorder;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Streams a filtered log as CSV. The export is itself an audited action and is
 * recorded before any row leaves the server.
 */
final class AuditCsvExporter
{
    /** Upper bound on one export; narrow the filters to export more history. */
    public const ROW_LIMIT = 10000;

    public function __construct(private AuditRecorder $audit, private AuditSanitizer $sanitizer) {}

    /**
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @param  list<string>  $columns
     * @param  array<string, mixed>  $filters
     */
    public function export(Builder $query, array $columns, string $log, array $filters, Authenticatable $actor): StreamedResponse
    {
        $total = (clone $query)->toBase()->getCountForPagination();
        $rows = min($total, self::ROW_LIMIT);
        $truncated = $total > self::ROW_LIMIT;

        $this->audit->record('audit.exported', $actor, null, null, [
            'log' => $log, 'filters' => $filters, 'row_count' => $rows, 'truncated' => $truncated,
        ]);

        $filename = $log.'-'.now()->format('Ymd-His').'.csv';

        return new StreamedResponse(function () use ($query, $columns): void {
            $handle = fopen('php://output', 'wb');

            if ($handle === false) {
                return;
            }

            /** A byte order mark lets spreadsheet tools read Arabic text as UTF-8. */
            fwrite($handle, "\xEF\xBB\xBF");
            fputcsv($handle, $columns, escape: '');

            foreach ($query->limit(self::ROW_LIMIT)->cursor() as $record) {
                fputcsv($handle, array_map(fn (string $column): string => $this->cell($record->getAttribute($column)), $columns), escape: '');
            }

            fclose($handle);
        }, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
            'Cache-Control' => 'no-store',
            'X-Export-Row-Count' => (string) $rows,
            'X-Export-Truncated' => $truncated ? 'true' : 'false',
        ]);
    }

    /**
     * Neutralises spreadsheet formula injection: a cell starting with a
     * formula trigger is prefixed so it is read as text, never executed.
     */
    private function cell(mixed $value): string
    {
        if ($value instanceof \DateTimeInterface) {
            $text = $value->format(DATE_ATOM);
        } elseif (is_array($value)) {
            $text = json_encode($this->sanitizer->sanitize($value), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}';
        } elseif (is_scalar($value)) {
            $text = (string) $value;
        } else {
            $text = '';
        }

        return preg_match('/^[=+\-@\t\r]/', $text) === 1 ? "'".$text : $text;
    }
}
