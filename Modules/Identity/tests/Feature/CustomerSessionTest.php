<?php

namespace Modules\Identity\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Modules\Identity\Infrastructure\Persistence\Models\PersonalAccessToken;
use Modules\Identity\Infrastructure\Persistence\Models\User;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

/**
 * FR-AUTH-02 AC-6: the session stays active on the device until sign-out or
 * account deletion. Use restarts the device token's lifetime; only a device
 * left unused for the whole lifetime is signed out.
 */
class CustomerSessionTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_device_in_use_stays_signed_in_past_the_token_lifetime(): void
    {
        $this->freezeTime();
        $user = User::factory()->create();
        $token = $user->createToken('mobile-device', ['customer'], now()->addDays(90));

        $this->travel(60)->days();
        $this->me($token->plainTextToken)->assertOk();
        $this->assertSame(now()->addDays(90)->toDateTimeString(), $this->expiresAt($token->accessToken->id));

        // A second request the same day does not write again.
        $this->travel(2)->hours();
        $this->me($token->plainTextToken)->assertOk();
        $this->assertSame(now()->subHours(2)->addDays(90)->toDateTimeString(), $this->expiresAt($token->accessToken->id));

        $this->travel(80)->days();
        $this->me($token->plainTextToken)->assertOk();
    }

    public function test_a_device_left_unused_for_the_whole_lifetime_is_signed_out(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('mobile-device', ['customer'], now()->addDays(90));

        $this->travel(91)->days();
        $this->me($token->plainTextToken)->assertUnauthorized();
    }

    /** @return TestResponse<Response> */
    private function me(string $token): TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($token)->getJson('/api/v1/mobile/auth/me');
    }

    private function expiresAt(int|string $tokenId): string
    {
        return (string) PersonalAccessToken::query()->findOrFail($tokenId)->expires_at?->toDateTimeString();
    }
}
