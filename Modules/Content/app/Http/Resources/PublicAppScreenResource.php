<?php

namespace Modules\Content\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Content\Infrastructure\Persistence\Models\AppScreen;

/**
 * Splash or welcome as the app renders it before sign-in. Both languages
 * are returned so the client chooses. Staff identities are not exposed.
 *
 * @mixin AppScreen
 */
final class PublicAppScreenResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $payload = [
            'key' => $this->key,
            'image_url' => $this->image_path ? route('api.v1.public.app-screens.image', $this->key) : null,
            'updated_at' => $this->updated_at?->toISOString(),
        ];

        foreach ($this->editableFields() as $field) {
            $payload[$field] = $this->getAttribute($field);
        }

        return $payload;
    }
}
