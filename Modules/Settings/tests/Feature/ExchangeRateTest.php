<?php

namespace Modules\Settings\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\AccessControl\Database\Seeders\AccessControlDatabaseSeeder;
use Modules\Identity\Infrastructure\Persistence\Models\StaffUser;
use Tests\TestCase;

class ExchangeRateTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(AccessControlDatabaseSeeder::class);
    }

    public function test_admin_appends_decimal_exchange_rate_history_without_overwriting_previous_rates(): void
    {
        $this->signInAdmin();
        $first = $this->postJson('/api/v1/admin/settings/exchange-rates', ['base_currency' => 'usd', 'quote_currency' => 'syp', 'rate' => '14500.2500000000', 'effective_at' => '2026-11-01T00:00:00Z', 'reason' => 'Published operational rate'])->assertCreated()->json('data.exchange_rate.id');
        $second = $this->postJson('/api/v1/admin/settings/exchange-rates', ['base_currency' => 'USD', 'quote_currency' => 'SYP', 'rate' => '14600.7500000000', 'effective_at' => '2026-12-01T00:00:00Z', 'reason' => 'New effective period'])->assertCreated()->json('data.exchange_rate.id');

        $this->assertNotSame($first, $second);
        $this->assertDatabaseCount('exchange_rates', 2);
        $this->assertDatabaseHas('exchange_rates', ['id' => $first, 'rate' => '14500.2500000000']);
        $this->getJson('/api/v1/admin/settings/exchange-rates?base_currency=usd&quote_currency=syp')->assertOk()->assertJsonCount(2, 'data.items.data');
        $this->patchJson('/api/v1/admin/settings/exchange-rates/'.$first, ['rate' => '1.0'])->assertNotFound();
    }

    public function test_invalid_pair_and_float_like_excess_precision_are_rejected(): void
    {
        $this->signInAdmin();
        $this->postJson('/api/v1/admin/settings/exchange-rates', ['base_currency' => 'USD', 'quote_currency' => 'USD', 'rate' => '1.0', 'effective_at' => now()->toISOString(), 'reason' => 'Invalid pair'])->assertUnprocessable();
        $this->postJson('/api/v1/admin/settings/exchange-rates', ['base_currency' => 'USD', 'quote_currency' => 'SYP', 'rate' => '1.12345678901', 'effective_at' => now()->toISOString(), 'reason' => 'Too precise'])->assertUnprocessable();
    }

    public function test_reviewer_cannot_manage_exchange_rates(): void
    {
        $staff = StaffUser::factory()->create(['mfa_confirmed_at' => now()]);
        $staff->assignRole('reviewer');
        $this->signIn($staff);

        $this->postJson('/api/v1/admin/settings/exchange-rates', [])->assertForbidden();
    }

    private function signInAdmin(): void
    {
        $staff = StaffUser::factory()->create(['mfa_confirmed_at' => now()]);
        $staff->assignRole('admin');
        $this->signIn($staff);
    }

    private function signIn(StaffUser $staff): void
    {
        $this->actingAs($staff, 'staff')->withSession(['staff.mfa_verified' => true, 'staff.auth_version' => $staff->auth_version, 'staff.last_activity' => now()->timestamp]);

    }
}
