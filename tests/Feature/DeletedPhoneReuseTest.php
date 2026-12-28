<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Identity\Domain\Contracts\SmsProviderInterface;
use Modules\Identity\Infrastructure\Persistence\Models\User;
use Modules\Identity\Tests\Support\FakeSmsProvider;
use Tests\TestCase;

/** A deleted account keeps its phone reserved, then the same number can register again. */
class DeletedPhoneReuseTest extends TestCase
{
    use RefreshDatabase;

    private FakeSmsProvider $sms;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'identity.otp_secret' => str_repeat('s', 64),
            'identity.privacy_policy_version' => 'privacy-v1',
            'identity.privacy_policy_url' => 'https://inside.test/privacy',
            'identity.terms_version' => 'terms-v1',
            'identity.terms_url' => 'https://inside.test/terms',
            'identity.deleted_phone_reuse_days' => 30,
        ]);
        $this->sms = new FakeSmsProvider;
        $this->app->instance(SmsProviderInterface::class, $this->sms);
    }

    public function test_a_deleted_phone_stays_reserved_until_the_cooling_period_ends(): void
    {
        $user = User::factory()->create(['phone' => '+963944123456', 'status' => 'deletion_pending']);
        DB::table('account_deletion_requests')->insert([
            'id' => (string) Str::uuid(),
            'user_id' => $user->id,
            'status' => 'awaiting_integrations',
            'pending_integrations' => json_encode(['privacy_policy.retention'], JSON_THROW_ON_ERROR),
            'confirmed_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->postJson('/api/v1/mobile/auth/register/otp/request', ['phone' => '+963944123456', 'device_id' => fake()->uuid()])
            ->assertForbidden()
            ->assertJsonPath('error.code', 'ACCOUNT_DELETION_PENDING');

        Artisan::call('identity:release-deleted-phones');
        $this->assertSame('+963944123456', $user->fresh()->phone);

        $this->travel(30)->days();
        Artisan::call('identity:release-deleted-phones');
        $this->assertNotSame('+963944123456', $user->fresh()->phone);
        $this->assertNotNull($user->fresh()->phone_released_at);

        $this->postJson('/api/v1/mobile/auth/register/otp/request', ['phone' => '+963944123456', 'device_id' => fake()->uuid()])
            ->assertAccepted();
        $this->assertNotSame([], $this->sms->codes);
    }
}
