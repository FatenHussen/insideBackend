<?php

namespace Modules\PropertyRequests\Infrastructure\Persistence\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * One append-only timeline entry (FR-ADM-02 AC-4). Entries with
 * `visible_to_seeker = false` (internal notes, assignment, no-response marks)
 * are dashboard-only.
 *
 * @property string $id
 * @property string $request_id
 * @property string $event_type
 * @property string $actor_type
 * @property string|null $actor_id
 * @property string|null $from_status
 * @property string|null $to_status
 * @property array<string, mixed> $payload
 * @property bool $visible_to_seeker
 * @property CarbonImmutable $occurred_at
 */
final class PropertyRequestEvent extends Model
{
    use HasUuids;

    public const ACTOR_SEEKER = 'seeker';

    public const ACTOR_STAFF = 'staff';

    public const ACTOR_SYSTEM = 'system';

    public $timestamps = false;

    protected $table = 'property_request_events';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'visible_to_seeker' => 'boolean',
            'occurred_at' => 'immutable_datetime',
        ];
    }
}
