<?php

namespace Modules\PropertyRequests\Http\Requests;

use Illuminate\Validation\Validator;
use Modules\Identity\Infrastructure\Persistence\Models\User;
use Modules\PropertyRequests\Infrastructure\Persistence\Models\PropertyRequest;

/**
 * UC-13: a partial edit. Cross-field rules use the stored value of any field
 * that is not being changed. Another seeker's request resolves to nothing
 * here and to a 404 in the controller.
 */
class UpdatePropertyRequestRequest extends PropertyRequestCriteriaRequest
{
    private ?PropertyRequest $currentRequest = null;

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return $this->criteriaRules(true);
    }

    /** Without an owned request there is nothing to cross-check; the controller answers 404. */
    public function withValidator(Validator $validator): void
    {
        if ($this->current() instanceof PropertyRequest) {
            parent::withValidator($validator);
        }
    }

    protected function current(): ?PropertyRequest
    {
        if ($this->currentRequest === null) {
            $user = $this->user();
            $id = $this->route('propertyRequest');
            if ($user instanceof User && is_string($id)) {
                $this->currentRequest = PropertyRequest::query()->where('seeker_user_id', $user->id)->whereKey($id)->first();
            }
        }

        return $this->currentRequest;
    }
}
