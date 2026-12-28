<?php

namespace Modules\Content\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Modules\Content\Infrastructure\Persistence\Models\AppScreen;

/** Updates the copy of one app screen. The image is replaced through its own endpoint. */
class AppScreenRequest extends FormRequest
{
    public const MAX_IMAGE_KILOBYTES = 8192;

    public function authorize(): bool
    {
        return $this->user('staff') !== null;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        $screen = $this->route('screen');
        $fields = $screen === AppScreen::SPLASH ? AppScreen::SPLASH_FIELDS : AppScreen::WELCOME_FIELDS;
        $rules = [
            'image' => ['prohibited'],
            'image_path' => ['prohibited'],
            'key' => ['prohibited'],
            'updated_by' => ['prohibited'],
        ];

        foreach ([...AppScreen::SPLASH_FIELDS, ...AppScreen::WELCOME_FIELDS] as $field) {
            $max = match (true) {
                str_contains($field, 'cta') => 60,
                str_starts_with($field, 'location_') => 120,
                str_starts_with($field, 'body_') => 300,
                default => 200,
            };
            $rules[$field] = in_array($field, $fields, true)
                ? ['sometimes', 'nullable', 'string', 'max:'.$max]
                : ['prohibited'];
        }

        return $rules;
    }

    /** @return list<string> */
    public static function imageRules(): array
    {
        return ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:'.self::MAX_IMAGE_KILOBYTES];
    }
}
