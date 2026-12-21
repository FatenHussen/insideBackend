<?php

namespace Modules\Services\Http\Requests;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Moves the agreed appointment of a scheduled service request. A new
 * appointment must be in the future, and the reason is kept in the request's
 * status history.
 */
class ServiceRequestRescheduleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user('staff') !== null;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'scheduled_at' => ['required', 'date', 'after:now'],
            'reason' => ['required', 'string', 'min:3', 'max:2000'],
        ];
    }

    /** The appointment in the application timezone, whatever offset the dashboard sent. */
    public function scheduledAt(): CarbonImmutable
    {
        return CarbonImmutable::parse($this->string('scheduled_at')->toString())->setTimezone(date_default_timezone_get());
    }
}
