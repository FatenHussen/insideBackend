<?php

namespace Modules\Services\Infrastructure\Persistence\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * Internal staff note on a service request (FR-ADM-08 AC-1). Never part of
 * any customer-facing read.
 *
 * @property string $id
 * @property string $service_request_id
 * @property string $staff_id
 * @property string $body
 * @property CarbonImmutable $created_at
 */
final class ServiceRequestNote extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    protected $table = 'service_request_notes';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['created_at' => 'immutable_datetime'];
    }
}
