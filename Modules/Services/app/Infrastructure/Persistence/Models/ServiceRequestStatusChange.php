<?php

namespace Modules\Services\Infrastructure\Persistence\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * One append-only row per status change (FR-SRV-02). The row id is the
 * deduplication identity of the requester notification and analytics event,
 * so a retried change can never notify twice.
 *
 * @property string $id
 * @property string $service_request_id
 * @property string|null $from_status
 * @property string $to_status
 * @property string $actor_type
 * @property string $actor_id
 * @property string|null $note
 * @property CarbonImmutable $occurred_at
 */
final class ServiceRequestStatusChange extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $table = 'service_request_status_history';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['occurred_at' => 'immutable_datetime'];
    }
}
