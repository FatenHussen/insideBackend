<?php

namespace Modules\Audit\Application\Services;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One filter definition for the action log, the access log and the export,
 * so a filtered screen and its export always select the same records.
 */
final class AuditLogFilter
{
    /**
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @param  array<string, mixed>  $filters
     * @param  list<string>  $exactColumns
     * @return Builder<TModel>
     */
    public function apply(Builder $query, array $filters, array $exactColumns): Builder
    {
        foreach ($exactColumns as $column) {
            if (isset($filters[$column])) {
                $query->where($column, $filters[$column]);
            }
        }

        if (isset($filters['from'])) {
            $query->where('occurred_at', '>=', Carbon::parse((string) $filters['from'])->startOfDay());
        }

        if (isset($filters['to'])) {
            $query->where('occurred_at', '<', Carbon::parse((string) $filters['to'])->addDay()->startOfDay());
        }

        return $query->orderByDesc('occurred_at')->orderByDesc('id');
    }
}
