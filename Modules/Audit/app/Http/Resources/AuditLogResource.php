<?php

namespace Modules\Audit\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Audit\Application\Services\AuditSanitizer;
use Modules\Audit\Infrastructure\Persistence\Models\AuditLog;

/** @mixin AuditLog */
class AuditLogResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $sanitizer = app(AuditSanitizer::class);

        return [
            'id' => $this->id,
            'event_type' => $this->event_type,
            'actor_type' => $this->actor_type,
            'actor_id' => $this->actor_id,
            'target_type' => $this->target_type,
            'target_id' => $this->target_id,
            'request_id' => $this->request_id,
            'occurred_at' => $this->occurred_at->toISOString(),
            'metadata' => (object) $sanitizer->sanitize($this->metadata),
            'before_values' => (object) $sanitizer->sanitize($this->before_values),
            'after_values' => (object) $sanitizer->sanitize($this->after_values),
        ];
    }
}
