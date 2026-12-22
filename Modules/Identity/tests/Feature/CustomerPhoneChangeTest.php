<?php

namespace Modules\Identity\Tests\Feature;

use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Modules\Identity\Domain\Contracts\SmsProviderInterface;
use Modules\Identity\Infrastructure\Persistence\Models\User;
use Modules\Identity\Tests\Support\FakeSmsProvider;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

/**
 * FR-AUTH-05: a customer edits their profile, but the phone number changes
 * only after the new number is verified with a one-time code. The phone is
 * the account's identity, so every path that could move it to a number the
 * customer does not control is an account-takeover path.
 */
#[Group('customer-identity')]
class CustomerPhoneChangeTest extends TestCase
{
    use LazilyRefreshDatabase;

    private const NEW_PHONE = '+963955111222';

    private FakeSmsProvider $sms;

    protected function setUp(): void
    {
        parent::setUp();
        config(['identity.otp_secret' => str_repeat('s', 64)]);
        $this->sms = new FakeSmsProvider;
        $this->app->instance(SmsProviderInterface::class, $this->sms);
    }

    public function test_the_phone_changes_only_after_the_new_number_is_verified(): void
    {
        $customer = User::factory()->create(['phone' => '+963944000001']);
        $device = fake()->uuid();
        Sanctum::actingAs($customer, ['customer']);

        $challenge = $this->postJson('/api/v1/mobile/profile/phone/request-change', ['phone' => '0955 111 222', 'device_id' => $device])
            ->assertAccepted()->assertJsonMissing(['code'])->json('data.challenge_id');

        // The code went to the NEW number, and nothing has changed yet.
        $this->assertArrayHasKey(self::NEW_PHONE, $this->sms->codes);
        $this->assertDatabaseHas('identity_users', ['id' => $customer->id, 'phone' => '+963944000001']);

        $this->postJson('/api/v1/mobile/profile/phone/confirm-change', [
            'challenge_id' => $challenge, 'device_id' => $device, 'code' => $this->sms->codeFor(self::NEW_PHONE),
        ])->assertOk();

        $this->assertDatabaseHas('identity_users', ['id' => $customer->id, 'phone' => self::NEW_PHONE]);
        $this->assertNotNull($customer->refresh()->phone_verified_at);
        $this->assertDatabaseHas('audit_logs', ['event_type' => 'customer.phone_changed', 'target_id' => $customer->id]);
    }

    public function test_a_wrong_code_leaves_the_phone_unchanged(): void
    {
        $customer = User::factory()->create(['phone' => '+963944000001']);
        $device = fake()->uuid();
        Sanctum::actingAs($customer, ['customer']);
        $challenge = $this->postJson('/api/v1/mobile/profile/phone/request-change', ['phone' => self::NEW_PHONE, 'device_id' => $device])
            ->assertAccepted()->json('data.challenge_id');

        $wrong = $this->sms->codeFor(self::NEW_PHONE) === '000000' ? '111111' : '000000';
        $this->postJson('/api/v1/mobile/profile/phone/confirm-change', ['challenge_id' => $challenge, 'device_id' => $device, 'code' => $wrong])
            ->assertUnprocessable()->assertJsonValidationErrors(['code'], 'error.details');

        $this->assertDatabaseHas('identity_users', ['id' => $customer->id, 'phone' => '+963944000001']);
    }

    public function test_a_number_already_in_use_is_refused_without_revealing_whose_it_is(): void
    {
        User::factory()->create(['phone' => self::NEW_PHONE]);
        $customer = User::factory()->create(['phone' => '+963944000001']);
        Sanctum::actingAs($customer, ['customer']);

        $response = $this->postJson('/api/v1/mobile/profile/phone/request-change', ['phone' => self::NEW_PHONE, 'device_id' => fake()->uuid()])
            ->assertUnprocessable()->assertJsonValidationErrors(['phone'], 'error.details');

        // No code is sent to a number that belongs to someone else.
        $this->assertArrayNotHasKey(self::NEW_PHONE, $this->sms->codes);
        $this->assertStringNotContainsString('exist', strtolower((string) $response->json('error.details.phone.0')));
    }

    public function test_a_number_taken_between_request_and_confirmation_is_refused(): void
    {
        $customer = User::factory()->create(['phone' => '+963944000001']);
        $device = fake()->uuid();
        Sanctum::actingAs($customer, ['customer']);
        $challenge = $this->postJson('/api/v1/mobile/profile/phone/request-change', ['phone' => self::NEW_PHONE, 'device_id' => $device])
            ->assertAccepted()->json('data.challenge_id');

        // Another account registers the number before the code is entered.
        User::factory()->create(['phone' => self::NEW_PHONE]);

        $this->postJson('/api/v1/mobile/profile/phone/confirm-change', [
            'challenge_id' => $challenge, 'device_id' => $device, 'code' => $this->sms->codeFor(self::NEW_PHONE),
        ])->assertUnprocessable()->assertJsonValidationErrors(['phone'], 'error.details');

        $this->assertDatabaseHas('identity_users', ['id' => $customer->id, 'phone' => '+963944000001']);
    }

    public function test_another_customer_cannot_confirm_someone_elses_change(): void
    {
        $owner = User::factory()->create(['phone' => '+963944000001']);
        $attacker = User::factory()->create(['phone' => '+963944000002']);
        $device = fake()->uuid();

        Sanctum::actingAs($owner, ['customer']);
        $challenge = $this->postJson('/api/v1/mobile/profile/phone/request-change', ['phone' => self::NEW_PHONE, 'device_id' => $device])
            ->assertAccepted()->json('data.challenge_id');

        // Even holding the challenge, code and device, the challenge is bound to its owner.
        Sanctum::actingAs($attacker, ['customer']);
        $this->postJson('/api/v1/mobile/profile/phone/confirm-change', [
            'challenge_id' => $challenge, 'device_id' => $device, 'code' => $this->sms->codeFor(self::NEW_PHONE),
        ])->assertUnprocessable();

        $this->assertDatabaseHas('identity_users', ['id' => $attacker->id, 'phone' => '+963944000002']);
        $this->assertDatabaseHas('identity_users', ['id' => $owner->id, 'phone' => '+963944000001']);
    }

    public function test_a_sign_in_challenge_cannot_be_used_to_change_the_phone(): void
    {
        $customer = User::factory()->create(['phone' => '+963944000001']);
        $device = fake()->uuid();

        // A sign-in code for the new number, requested without authentication.
        $loginChallenge = $this->postJson('/api/v1/mobile/auth/otp/request', ['phone' => self::NEW_PHONE, 'device_id' => $device])
            ->assertAccepted()->json('data.challenge_id');

        Sanctum::actingAs($customer, ['customer']);
        $this->postJson('/api/v1/mobile/profile/phone/confirm-change', [
            'challenge_id' => $loginChallenge, 'device_id' => $device, 'code' => $this->sms->codeFor(self::NEW_PHONE),
        ])->assertUnprocessable();

        $this->assertDatabaseHas('identity_users', ['id' => $customer->id, 'phone' => '+963944000001']);
    }

    public function test_the_code_must_be_entered_on_the_device_that_requested_it(): void
    {
        $customer = User::factory()->create(['phone' => '+963944000001']);
        Sanctum::actingAs($customer, ['customer']);
        $challenge = $this->postJson('/api/v1/mobile/profile/phone/request-change', ['phone' => self::NEW_PHONE, 'device_id' => fake()->uuid()])
            ->assertAccepted()->json('data.challenge_id');

        $this->postJson('/api/v1/mobile/profile/phone/confirm-change', [
            'challenge_id' => $challenge, 'device_id' => fake()->uuid(), 'code' => $this->sms->codeFor(self::NEW_PHONE),
        ])->assertUnprocessable();

        $this->assertDatabaseHas('identity_users', ['id' => $customer->id, 'phone' => '+963944000001']);
    }

    public function test_a_used_code_cannot_be_replayed(): void
    {
        $customer = User::factory()->create(['phone' => '+963944000001']);
        $device = fake()->uuid();
        Sanctum::actingAs($customer, ['customer']);
        $challenge = $this->postJson('/api/v1/mobile/profile/phone/request-change', ['phone' => self::NEW_PHONE, 'device_id' => $device])
            ->assertAccepted()->json('data.challenge_id');
        $payload = ['challenge_id' => $challenge, 'device_id' => $device, 'code' => $this->sms->codeFor(self::NEW_PHONE)];

        $this->postJson('/api/v1/mobile/profile/phone/confirm-change', $payload)->assertOk();
        $this->postJson('/api/v1/mobile/profile/phone/confirm-change', $payload)->assertUnprocessable();
    }

    public function test_phone_change_requires_an_authenticated_customer(): void
    {
        $this->postJson('/api/v1/mobile/profile/phone/request-change', ['phone' => self::NEW_PHONE, 'device_id' => fake()->uuid()])
            ->assertUnauthorized();
        $this->assertSame([], $this->sms->codes);
    }
}
