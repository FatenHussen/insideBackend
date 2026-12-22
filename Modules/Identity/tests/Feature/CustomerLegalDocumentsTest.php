<?php

namespace Modules\Identity\Tests\Feature;

use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Modules\Identity\Domain\Contracts\SmsProviderInterface;
use Modules\Identity\Tests\Support\FakeSmsProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

/**
 * FR-AUTH-08: the privacy policy and terms are published on a public link
 * before anyone registers, and registration records acceptance of exactly the
 * published versions. Until an approved version and https link exist, the API
 * refuses rather than registering people against an unpublished document.
 */
#[Group('customer-identity')]
class CustomerLegalDocumentsTest extends TestCase
{
    use LazilyRefreshDatabase;

    private const PUBLISHED = [
        'identity.privacy_policy_version' => 'privacy-2026-12',
        'identity.privacy_policy_url' => 'https://inside.example/privacy',
        'identity.terms_version' => 'terms-2026-12',
        'identity.terms_url' => 'https://inside.example/terms',
    ];

    public function test_the_published_versions_and_links_are_public(): void
    {
        config(self::PUBLISHED);

        $this->getJson('/api/v1/public/legal-documents')->assertOk()
            ->assertJsonPath('data.privacy_policy_version', 'privacy-2026-12')
            ->assertJsonPath('data.privacy_policy_url', 'https://inside.example/privacy')
            ->assertJsonPath('data.terms_version', 'terms-2026-12')
            ->assertJsonPath('data.terms_url', 'https://inside.example/terms');
    }

    #[TestWith(['identity.privacy_policy_version', null])]
    #[TestWith(['identity.privacy_policy_url', ''])]
    #[TestWith(['identity.terms_version', ''])]
    #[TestWith(['identity.terms_url', null])]
    #[TestWith(['identity.terms_url', 'not a url'])]
    #[TestWith(['identity.privacy_policy_url', 'ftp://inside.example/privacy'])]
    public function test_a_missing_or_malformed_document_setting_is_refused(string $key, ?string $value): void
    {
        config(self::PUBLISHED);
        config([$key => $value]);

        $this->getJson('/api/v1/public/legal-documents')->assertStatus(503);
    }

    public function test_production_publishes_only_https_links(): void
    {
        config(self::PUBLISHED);
        $this->app->detectEnvironment(fn (): string => 'production');

        $this->getJson('/api/v1/public/legal-documents')->assertOk();

        config(['identity.terms_url' => 'http://inside.example/terms']);
        $this->getJson('/api/v1/public/legal-documents')->assertStatus(503);
    }

    public function test_registration_is_refused_until_the_documents_are_published(): void
    {
        // Clear any values the local .env supplies, so nothing is published.
        config(array_fill_keys(array_keys(self::PUBLISHED), null) + ['identity.otp_secret' => str_repeat('s', 64)]);
        $sms = new FakeSmsProvider;
        $this->app->instance(SmsProviderInterface::class, $sms);
        $device = fake()->uuid();

        $challenge = $this->postJson('/api/v1/mobile/auth/otp/request', ['phone' => '+963944123456', 'device_id' => $device])
            ->assertAccepted()->json('data.challenge_id');

        $this->postJson('/api/v1/mobile/auth/otp/verify', [
            'challenge_id' => $challenge, 'device_id' => $device, 'code' => $sms->codeFor('+963944123456'),
            'accepted_privacy_version' => 'anything', 'accepted_terms_version' => 'anything',
        ])->assertStatus(503);

        $this->assertDatabaseCount('identity_users', 0);
        $this->assertDatabaseCount('consent_records', 0);
    }
}
