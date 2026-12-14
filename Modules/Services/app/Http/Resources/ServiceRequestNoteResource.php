<?php

namespace Modules\Services\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Services\Infrastructure\Persistence\Models\ServiceRequestNote;

/** @mixin ServiceRequestNote */
final class ServiceRequestNoteResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'staff_id' => $this->staff_id,
            'body' => $this->body,
            'created_at' => $this->created_at->toISOString(),
        ];
    }
}
