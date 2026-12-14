<?php

namespace Modules\Services\Http\Requests;

use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\Identity\Infrastructure\Persistence\Models\User;
use Modules\Listings\Infrastructure\Persistence\Models\Listing;
use Modules\Organizations\Infrastructure\Persistence\Models\Organization;

/**
 * FR-SRV-01 AC-1: service type, optional related property, region, note and
 * preferred contact time. A related property must belong to the caller, as
 * its owner or as owner of the office that publishes it; a foreign or unknown
 * listing reads the same, so the rule never confirms another user's listing.
 */
class ServiceRequestStoreRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() instanceof User;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'service_type_id' => ['required', 'uuid', Rule::exists('service_types', 'id')->where('is_active', true)],
            'listing_id' => ['sometimes', 'nullable', 'uuid', $this->ownListingRule()],
            'region_id' => ['required', 'uuid', Rule::exists('catalog_regions', 'id')->where('is_active', true)],
            'note' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'preferred_contact_time' => ['sometimes', 'nullable', 'string', 'max:120'],
            'status' => ['prohibited'],
            'reference' => ['prohibited'],
            'requester_user_id' => ['prohibited'],
            'assigned_staff_id' => ['prohibited'],
        ];
    }

    private function ownListingRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            $user = $this->user();

            if (! is_string($value) || ! $user instanceof User) {
                $fail('The selected property is not one of your listings.');

                return;
            }

            $owned = Listing::query()->whereKey($value)->where(function ($query) use ($user): void {
                $query->where('owner_user_id', $user->id)->orWhereIn('organization_id',
                    Organization::query()->select('id')->where('owner_user_id', $user->id));
            })->exists();

            if (! $owned) {
                $fail('The selected property is not one of your listings.');
            }
        };
    }
}
