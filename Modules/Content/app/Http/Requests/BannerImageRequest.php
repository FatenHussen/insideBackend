<?php

namespace Modules\Content\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Replaces a banner image with the same type and size limits as creation. */
class BannerImageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user('staff') !== null;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return ['image' => BannerRequest::imageRules()];
    }
}
