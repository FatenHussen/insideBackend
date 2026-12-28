<?php

namespace Modules\Brokerage\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class BrokerageTermsVersionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Version number, status and publication metadata are assigned by the
     * service, never by the client.
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $required = $this->isMethod('POST') ? 'required' : 'sometimes';

        return [
            'title_ar' => [$required, 'string', 'min:3', 'max:255'],
            'title_en' => [$required, 'string', 'min:3', 'max:255'],
            'body_ar' => [$required, 'string', 'min:20'],
            'body_en' => [$required, 'string', 'min:20'],
            // UC-47: optional on a draft; publishing fills it with the publication day.
            'effective_on' => ['sometimes', 'nullable', 'date_format:Y-m-d', 'after_or_equal:today'],
            'version_number' => ['prohibited'],
            'status' => ['prohibited'],
            'body_hash' => ['prohibited'],
            'published_at' => ['prohibited'],
            'retired_at' => ['prohibited'],
            'created_by' => ['prohibited'],
            'published_by' => ['prohibited'],
        ];
    }
}
