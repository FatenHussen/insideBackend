<?php

namespace Modules\Content\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Replaces a splash or welcome background with the same type and size limits. */
class AppScreenImageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user('staff') !== null;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return ['image' => AppScreenRequest::imageRules()];
    }
}
