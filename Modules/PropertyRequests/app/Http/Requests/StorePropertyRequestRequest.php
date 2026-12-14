<?php

namespace Modules\PropertyRequests\Http\Requests;

use Modules\PropertyRequests\Infrastructure\Persistence\Models\PropertyRequest;

/** FR-REQ-01 / UC-12: a new request. */
class StorePropertyRequestRequest extends PropertyRequestCriteriaRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return $this->criteriaRules(false);
    }

    protected function current(): ?PropertyRequest
    {
        return null;
    }
}
