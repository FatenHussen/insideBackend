<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\AccessControl\Database\Seeders\AccessControlDatabaseSeeder;
use Modules\Identity\Domain\Contracts\SmsProviderInterface;
use Modules\Identity\Infrastructure\Persistence\Models\StaffUser;
use Modules\Identity\Infrastructure\Persistence\Models\User;
use Modules\Identity\Tests\Support\FakeSmsProvider;
use Tests\TestCase;

/** Suspended and deleting accounts are refused before an SMS is sent. */
class SuspendedAccountAuthTest extends TestCase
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
        ]);
        $this->sms = new FakeSmsProvider;
        $this->app->instance(SmsProviderInterface::class, $this->sms);
        $this->seed(AccessControlDatabaseSeeder::class);
    }

    public function test_a_suspended_phone_is_refused_before_an_otp_is_sent_and_sees_only_the_public_reason(): void
    {
        $customer = User::factory()->create(['phone' => '+963944123456', 'status' => 'active']);
        $staff = StaffUser::factory()->create(['mfa_confirmed_at' => now()]);
        $staff->assignRole('admin');
        $this->actingAsStaff($staff);
        $this->postJson('/api/v1/admin/customers/'.$customer->id.'/suspend', [
            'reason' => 'Internal investigation note',
            'public_reason' => 'حسابك موقوف لمخالفة شروط الاستخدام',
        ])->assertOk()->assertJsonPath('data.customer.suspension_public_reason', 'حسابك موقوف لمخالفة شروط الاستخدام');

        $this->withoutToken();
        $this->app['auth']->forgetGuards();
        $this->postJson('/api/v1/mobile/auth/login/otp/request', ['phone' => '+963944123456', 'device_id' => fake()->uuid()])
            ->assertForbidden()
            ->assertJsonPath('error.code', 'ACCOUNT_SUSPENDED')
            ->assertJsonPath('error.details.reason', 'حسابك موقوف لمخالفة شروط الاستخدام')
            ->assertJsonStructure(['error' => ['details' => ['suspended_at', 'reason']]])
            ->assertJsonMissing(['reason' => 'Internal investigation note']);
        $this->postJson('/api/v1/mobile/auth/register/otp/request', ['phone' => '+963944123456', 'device_id' => fake()->uuid()])
            ->assertForbidden()
            ->assertJsonPath('error.code', 'ACCOUNT_SUSPENDED');
        $this->assertSame([], $this->sms->codes);
        $this->assertDatabaseCount('otp_challenges', 0);
        $this->assertDatabaseHas('identity_users', [
            'id' => $customer->id,
            'suspension_user_message' => 'حسابك موقوف لمخالفة شروط الاستخدام',
        ]);
        $this->assertDatabaseHas('audit_logs', ['event_type' => 'customer.suspended', 'target_id' => $customer->id]);
    }

    public function test_a_phone_pending_deletion_is_refused_before_an_otp_is_sent(): void
    {
        User::factory()->create(['phone' => '+963944123456', 'status' => 'deletion_pending']);

        $this->postJson('/api/v1/mobile/auth/login/otp/request', ['phone' => '+963944123456', 'device_id' => fake()->uuid()])
            ->assertForbidden()
            ->assertJsonPath('error.code', 'ACCOUNT_DELETION_PENDING');
        $this->assertSame([], $this->sms->codes);
        $this->assertDatabaseCount('otp_challenges', 0);
    }
}
