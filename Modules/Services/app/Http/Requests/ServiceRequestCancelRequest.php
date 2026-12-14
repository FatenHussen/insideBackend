<?php

namespace Modules\Services\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Modules\Identity\Infrastructure\Persistence\Models\User;

/** UC-16 A2: the requester may state why they cancel; the reason is optional. */
class ServiceRequestCancelRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() instanceof User;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'reason' => ['sometimes', 'nullable', 'string', 'min:3', 'max:1000'],
        ];
    }
}
