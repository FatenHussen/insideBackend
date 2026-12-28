<?php

namespace Modules\Services\Http\Requests;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\Services\Domain\ServiceRequestStatus;

/**
 * UC-44 step 4 and A1: the target status, an optional note, a mandatory
 * reason when cancelling, and the agreed appointment (date and time) when
 * scheduling. Whether the move is allowed from the current status is a
 * business rule checked under lock, not a validation rule.
 */
class ServiceRequestStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user('staff') !== null;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'status' => ['required', 'string', Rule::in(array_values(array_diff(ServiceRequestStatus::values(), [ServiceRequestStatus::New->value])))],
            'note' => ['nullable', 'string', 'min:3', 'max:2000', 'required_if:status,'.ServiceRequestStatus::Cancelled->value],
            'scheduled_at' => ['nullable', 'date', 'after:now', 'required_if:status,'.ServiceRequestStatus::Scheduled->value,
                'prohibited_unless:status,'.ServiceRequestStatus::Scheduled->value],
        ];
    }

    public function targetStatus(): ServiceRequestStatus
    {
        return ServiceRequestStatus::from($this->string('status')->toString());
    }

    /** The appointment in the application timezone, whatever offset the dashboard sent. */
    public function scheduledAt(): ?CarbonImmutable
    {
        $value = $this->validated('scheduled_at');

        return is_string($value) ? CarbonImmutable::parse($value)->setTimezone(date_default_timezone_get()) : null;
    }
}
