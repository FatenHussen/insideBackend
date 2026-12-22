<?php

namespace Tests\Feature;

use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoAccountSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Modules\Identity\Domain\Contracts\SmsProviderInterface;
use Modules\Identity\Infrastructure\Persistence\Models\StaffUser;
use Modules\Identity\Infrastructure\Persistence\Models\User;
use Modules\Identity\Tests\Support\FakeSmsProvider;
use Modules\Investments\Infrastructure\Persistence\Models\Opportunity;
use Modules\Investments\Infrastructure\Persistence\Models\Project;
use Modules\Listings\Infrastructure\Persistence\Models\Listing;
use Modules\Organizations\Infrastructure\Persistence\Models\Organization;
use Modules\PropertyRequests\Infrastructure\Persistence\Models\PropertyRequestOffer;
use Tests\TestCase;

/**
 * Demo customer accounts: created once outside production with content the
 * app screens can show, and signed in with the fixed demo code.
 */
class DemoAccountSeederTest extends TestCase
{
    use RefreshDatabase;

    private const PHONES = [
        'seeker' => '+963944000001',
        'owner' => '+963944000002',
        'office' => '+963944000003',
        'developer' => '+963944000004',
        'investment_company' => '+963944000005',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Storage::fake('public');
        $this->seed(DatabaseSeeder::class);
        config([
            'identity.otp_secret' => str_repeat('s', 64),
            'identity.demo_accounts' => ['enabled' => true, 'code' => '246810', 'phones' => self::PHONES],
        ]);
    }

    public function test_each_demo_account_gets_content_its_screens_can_show(): void
    {
        $this->seed(DemoAccountSeeder::class);

        $this->assertSame(5, User::query()->whereIn('phone', array_values(self::PHONES))->count());
        $reviewer = StaffUser::query()->where('username', 'inside-demo-content')->firstOrFail();
        $this->assertSame('suspended', $reviewer->status);

        $this->actingAsCustomer('owner');
        $this->getJson('/api/v1/mobile/listings')->assertOk()
            ->assertJsonPath('data.summary.counts.published', 2)
            ->assertJsonPath('data.summary.counts.pending_review', 1)
            ->assertJsonPath('data.summary.counts.rejected', 1)
            ->assertJsonPath('data.summary.counts.draft', 1);

        $this->actingAsCustomer('office');
        $this->getJson('/api/v1/mobile/subscriptions/me')->assertOk()->assertJsonPath('data.subscription.status', 'active');
        $this->getJson('/api/v1/mobile/listings?publisher_type=office')->assertOk()
            ->assertJsonPath('data.summary.counts.published', 3)
            ->assertJsonPath('data.summary.counts.pending_review', 1);
        $this->getJson('/api/v1/mobile/listings/featuring')->assertOk()->assertJsonCount(1, 'data.active');
        $office = Organization::query()->where('owner_user_id', $this->user('office')->id)->firstOrFail();
        $this->assertSame('verified', $office->verification_status);
        Storage::disk('public')->assertExists([(string) $office->logo_path, (string) $office->cover_path]);

        $this->actingAsCustomer('seeker');
        $this->getJson('/api/v1/mobile/favorites')->assertOk()->assertJsonCount(2, 'data.items');
        $this->getJson('/api/v1/mobile/inquiries')->assertOk()->assertJsonCount(1, 'data.items');
        $this->getJson('/api/v1/mobile/requests')->assertOk()->assertJsonCount(2, 'data.items');
        $this->assertSame(1, PropertyRequestOffer::query()->count());

        $this->getJson('/api/v1/public/listings')->assertOk()->assertJsonPath('data.pagination.total', 5);
        $this->assertSame(Project::STATUS_PUBLISHED, Project::query()->firstOrFail()->status);
        $this->assertSame(Opportunity::STATUS_PUBLISHED, Opportunity::query()->firstOrFail()->status);
    }

    public function test_a_demo_account_signs_in_with_the_fixed_code(): void
    {
        $this->seed(DemoAccountSeeder::class);
        $sms = new FakeSmsProvider;
        $this->app->instance(SmsProviderInterface::class, $sms);
        $device = fake()->uuid();

        $challenge = $this->postJson('/api/v1/mobile/auth/otp/request', ['phone' => '0944000001', 'device_id' => $device])->assertAccepted()->json('data.challenge_id');
        $this->postJson('/api/v1/mobile/auth/otp/verify', ['challenge_id' => $challenge, 'device_id' => $device, 'code' => '246810'])->assertOk()
            ->assertJsonPath('data.is_new_user', false)
            ->assertJsonPath('data.user.display_name', 'سارة (باحثة تجريبية)');
        $this->assertSame([], $sms->codes);
    }

    public function test_a_rerun_leaves_existing_accounts_and_their_content_unchanged(): void
    {
        $this->seed(DemoAccountSeeder::class);
        $listings = Listing::query()->count();

        $this->seed(DemoAccountSeeder::class);

        $this->assertSame($listings, Listing::query()->count());
        $this->assertSame(5, User::query()->count());
        $this->assertSame(1, StaffUser::query()->where('username', 'inside-demo-content')->count());
    }

    public function test_nothing_is_seeded_while_demo_accounts_are_off_or_in_production(): void
    {
        config(['identity.demo_accounts.enabled' => false]);
        $this->seed(DemoAccountSeeder::class);
        $this->assertDatabaseCount('identity_users', 0);

        config(['identity.demo_accounts.enabled' => true]);
        $this->app->detectEnvironment(fn (): string => 'production');
        (new DemoAccountSeeder)->setContainer($this->app)->__invoke();
        $this->assertDatabaseCount('identity_users', 0);
    }

    private function user(string $role): User
    {
        return User::query()->where('phone', self::PHONES[$role])->firstOrFail();
    }

    private function actingAsCustomer(string $role): void
    {
        $this->app['auth']->forgetGuards();
        Sanctum::actingAs($this->user($role), ['customer']);
    }
}
