<?php

namespace Modules\Organizations\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Organizations\Infrastructure\Persistence\Models\OrganizationDocument;

/**
 * Office verification document metadata, for the owner and for staff. The
 * storage path and disk never leave the server.
 *
 * @mixin OrganizationDocument
 */
final class OrganizationDocumentResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var OrganizationDocument $document */
        $document = $this->resource;

        return [
            'id' => $document->id,
            'document_type' => $document->document_type,
            'original_name' => $document->original_name,
            'mime_type' => $document->getAttribute('mime_type'),
            'size_bytes' => $document->getAttribute('size_bytes'),
            'version' => $document->version,
            'is_current' => $document->getAttribute('replaced_at') === null,
            'uploaded_at' => $document->getAttribute('created_at')?->toISOString(),
        ];
    }
}
