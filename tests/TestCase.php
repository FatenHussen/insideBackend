<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Modules\Identity\Application\Services\StaffTokens;
use Modules\Identity\Infrastructure\Persistence\Models\StaffUser;

abstract class TestCase extends BaseTestCase
{
    /** Sends the following requests with a real staff access token, as the dashboard does after MFA. */
    protected function actingAsStaff(StaffUser $staff): static
    {
        return $this->withToken(app(StaffTokens::class)->issueAccess($staff)->plainTextToken);
    }

    /** Sends the following requests with only the MFA challenge token of a completed password step. */
    protected function withStaffChallenge(StaffUser $staff): static
    {
        return $this->withToken(app(StaffTokens::class)->issueChallenge($staff)->plainTextToken);
    }
}
