<?php

namespace Modules\Content\Http\Requests;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use Modules\Content\Http\Rules\SafeExternalUrl;
use Modules\Content\Infrastructure\Persistence\Models\Banner;

/**
 * FR-ADM-15 AC-1: image, link, placement and display period, with an optional
 * subtitle and call-to-action label. Creation is a
 * multipart upload; an update edits the other fields as JSON and the image is
 * replaced through its own endpoint. A link change always restates
 * `link_type`, so the three link shapes can never be mixed.
 */
class BannerRequest extends FormRequest
{
    public const MAX_IMAGE_KILOBYTES = 4096;

    /**
     * Where the record behind a screen that takes a target lives, so a banner
     * never links to a listing or office that does not exist.
     */
    private const TARGET_TABLES = ['listing' => 'listings', 'organization' => 'organizations'];

    public function authorize(): bool
    {
        return $this->user('staff') !== null;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        $creating = $this->isMethod('POST');
        $required = $creating ? 'required' : 'sometimes';

        return [
            'title_ar' => [$required, 'string', 'min:2', 'max:200'],
            'title_en' => ['sometimes', 'nullable', 'string', 'max:200'],
            'subtitle_ar' => ['sometimes', 'nullable', 'string', 'max:300'],
            'subtitle_en' => ['sometimes', 'nullable', 'string', 'max:300'],
            'cta_label_ar' => ['sometimes', 'nullable', 'string', 'max:60'],
            'cta_label_en' => ['sometimes', 'nullable', 'string', 'max:60'],
            'image' => $creating ? self::imageRules() : ['prohibited'],
            'placement' => [$required, 'string', Rule::in(Banner::PLACEMENTS)],
            'link_type' => ['sometimes', 'string', Rule::in(Banner::LINK_TYPES)],
            'link_screen' => ['nullable', 'string', 'required_if:link_type,'.Banner::LINK_INTERNAL,
                'prohibited_unless:link_type,'.Banner::LINK_INTERNAL, Rule::in(Banner::SCREENS)],
            'link_target_id' => ['nullable', 'uuid', 'prohibited_unless:link_type,'.Banner::LINK_INTERNAL,
                Rule::requiredIf(fn (): bool => in_array($this->input('link_screen'), Banner::SCREENS_WITH_TARGET, true))],
            'link_url' => ['nullable', 'string', 'max:2048', 'required_if:link_type,'.Banner::LINK_EXTERNAL,
                'prohibited_unless:link_type,'.Banner::LINK_EXTERNAL, new SafeExternalUrl],
            'starts_at' => [$required, 'date'],
            'ends_at' => [$required, 'date'],
            'is_active' => ['sometimes', 'boolean'],
            'display_order' => ['sometimes', 'integer', 'between:0,100000'],
            'image_path' => ['prohibited'],
            'created_by' => ['prohibited'],
            'updated_by' => ['prohibited'],
        ];
    }

    /** @return list<string> */
    public static function imageRules(): array
    {
        return ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:'.self::MAX_IMAGE_KILOBYTES];
    }

    /**
     * A top-level screen takes no target, and the period must end after it
     * starts, compared against the stored value when only one side changes.
     *
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $screen = $this->input('link_screen');

                if (is_string($screen) && ! in_array($screen, Banner::SCREENS_WITH_TARGET, true) && $this->filled('link_target_id')) {
                    $validator->errors()->add('link_target_id', 'This screen does not take a target.');
                }

                $table = is_string($screen) ? (self::TARGET_TABLES[$screen] ?? null) : null;
                $target = $this->input('link_target_id');
                if ($table !== null && is_string($target) && ! $validator->errors()->has('link_target_id')
                    && ! DB::table($table)->where('id', $target)->exists()) {
                    $validator->errors()->add('link_target_id', 'The linked '.$screen.' does not exist.');
                }

                $banner = $this->route('banner');
                $startsAt = $this->dateInput('starts_at') ?? ($banner instanceof Banner ? $banner->starts_at : null);
                $endsAt = $this->dateInput('ends_at') ?? ($banner instanceof Banner ? $banner->ends_at : null);

                if ($startsAt !== null && $endsAt !== null && $endsAt->lte($startsAt)) {
                    $validator->errors()->add('ends_at', 'The display period must end after it starts.');
                }
            },
        ];
    }

    private function dateInput(string $key): ?CarbonImmutable
    {
        $value = $this->input($key);

        if (! is_string($value) || strtotime($value) === false) {
            return null;
        }

        return CarbonImmutable::parse($value);
    }
}
