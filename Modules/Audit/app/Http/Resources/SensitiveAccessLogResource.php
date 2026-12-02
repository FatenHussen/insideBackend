<?php

namespace Modules\Audit\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Audit\Infrastructure\Persistence\Models\SensitiveAccessLog;

/**
 * Who accessed which sensitive field of which record, why and when. The
 * accessed value itself is never stored, so it cannot be returned here.
 *
 * @mixin SensitiveAccessLog
 */
class SensitiveAccessLogResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->resource->getAttribute('id'),
            'actor_type' => $this->resource->getAttribute('actor_type'),
            'actor_id' => $this->resource->getAttribute('actor_id'),
            'target_type' => $this->resource->getAttribute('target_type'),
            'target_id' => $this->resource->getAttribute('target_id'),
            'field' => $this->resource->getAttribute('field'),
            'purpose' => $this->resource->getAttribute('purpose'),
            'request_id' => $this->resource->getAttribute('request_id'),
            'occurred_at' => $this->resource->getAttribute('occurred_at')?->toISOString(),
        ];
    }
}
