<?php

namespace Modules\Audit\Infrastructure\Persistence\Models;

use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Modules\Audit\Database\Factories\SensitiveAccessLogFactory;

#[UseFactory(SensitiveAccessLogFactory::class)]
class SensitiveAccessLog extends AppendOnlyAuditModel
{
    /** @use HasFactory<SensitiveAccessLogFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return ['metadata' => 'array', 'occurred_at' => 'immutable_datetime'];
    }
}
