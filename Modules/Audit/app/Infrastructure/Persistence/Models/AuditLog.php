<?php

namespace Modules\Audit\Infrastructure\Persistence\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Modules\Audit\Database\Factories\AuditLogFactory;

/**
 * @property string $id
 * @property string $event_type
 * @property string|null $actor_type
 * @property string|null $actor_id
 * @property string|null $target_type
 * @property string|null $target_id
 * @property string|null $request_id
 * @property array<string, mixed> $metadata
 * @property array<string, mixed> $before_values
 * @property array<string, mixed> $after_values
 * @property CarbonImmutable $occurred_at
 */
#[UseFactory(AuditLogFactory::class)]
class AuditLog extends AppendOnlyAuditModel
{
    /** @use HasFactory<AuditLogFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'metadata' => 'array',
            'before_values' => 'array',
            'after_values' => 'array',
            'occurred_at' => 'immutable_datetime',
        ];
    }
}
