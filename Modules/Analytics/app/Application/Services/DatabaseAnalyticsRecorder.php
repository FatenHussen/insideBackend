<?php

namespace Modules\Analytics\Application\Services;

use App\Shared\Contracts\AnalyticsRecorder;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Idempotent business-event capture. `insertOrIgnore` against the unique
 * deduplication hash means a replayed fact is silently skipped rather than
 * counted twice or failing the caller's transaction.
 */
final class DatabaseAnalyticsRecorder implements AnalyticsRecorder
{
    public function record(string $eventType, string $dedupeKey, array $dimensions = [], ?string $subjectId = null, ?CarbonImmutable $occurredAt = null): void
    {
        if (! preg_match('/^[a-z][a-z0-9_.]{2,79}$/', $eventType)) {
            throw new InvalidArgumentException('Invalid analytics event type.');
        }

        DB::table('analytics_events')->insertOrIgnore([
            'id' => (string) Str::uuid(),
            'event_type' => $eventType,
            'dedupe_hash' => hash('sha256', $eventType.'|'.$dedupeKey),
            'subject_id' => $subjectId !== null && Str::isUuid($subjectId) ? $subjectId : null,
            // The contract already restricts dimensions to scalars and null,
            // so the values are encoded as given.
            'dimensions' => json_encode($dimensions, JSON_THROW_ON_ERROR),
            'occurred_at' => ($occurredAt ?? CarbonImmutable::now())->toDateTimeString(),
            'recorded_at' => CarbonImmutable::now()->toDateTimeString(),
        ]);
    }
}
