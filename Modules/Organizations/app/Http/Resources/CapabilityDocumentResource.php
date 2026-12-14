<?php

namespace Modules\Organizations\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Organizations\Infrastructure\Persistence\Models\CapabilityDocument;

/**
 * Capability evidence metadata. The storage path and disk never leave the
 * server; staff open the file through the logged document route.
 *
 * @mixin CapabilityDocument
 */
final class CapabilityDocumentResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var CapabilityDocument $document */
        $document = $this->resource;

        return [
            'id' => $document->id,
            'capability_type' => $document->capability_type,
            'document_type' => $document->document_type,
            'original_name' => $document->original_name,
            'mime_type' => $document->mime_type,
            'size_bytes' => $document->size_bytes,
            'version' => $document->version,
            'is_current' => $document->replaced_at === null,
            'uploaded_at' => $document->created_at?->toISOString(),
        ];
    }
}
