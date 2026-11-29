<?php

namespace App\Shared\Contracts;

use Illuminate\Contracts\Auth\Authenticatable;

interface AuditRecorder
{
    /**
     * @param  array<string, mixed>  $metadata
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     */
    public function record(string $event, ?Authenticatable $actor = null, ?string $targetType = null, ?string $targetId = null, array $metadata = [], array $before = [], array $after = []): void;
}
