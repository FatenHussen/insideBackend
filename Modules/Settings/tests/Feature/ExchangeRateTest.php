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

    public function test_a_whole_number_rate_is_accepted(): void
    {
        $this->signInAdmin();
        $rate = ['base_currency' => 'USD', 'quote_currency' => 'SYP', 'reason' => 'Whole-number rate'];
        $this->postJson('/api/v1/admin/settings/exchange-rates', $rate + ['rate' => 13000, 'effective_at' => '2026-11-01T00:00:00Z'])->assertCreated();
        $this->postJson('/api/v1/admin/settings/exchange-rates', $rate + ['rate' => '13100', 'effective_at' => '2026-11-02T00:00:00Z'])->assertCreated();

        $this->assertDatabaseHas('exchange_rates', ['rate' => '13000.0000000000']);
        $this->assertDatabaseHas('exchange_rates', ['rate' => '13100.0000000000']);
    }

    public function test_second_rate_for_the_same_pair_and_effective_time_is_a_validation_error(): void
    {
        $this->signInAdmin();
        $rate = ['base_currency' => 'USD', 'quote_currency' => 'SYP', 'rate' => '14500.25', 'effective_at' => '2026-11-01T00:00:00Z', 'reason' => 'Published operational rate'];
        $this->postJson('/api/v1/admin/settings/exchange-rates', $rate)->assertCreated();

        $this->postJson('/api/v1/admin/settings/exchange-rates', ['rate' => '14600.5'] + $rate)
            ->assertUnprocessable()
            ->assertJsonPath('error.code', 'VALIDATION_ERROR')
            ->assertJsonStructure(['error' => ['details' => ['effective_at']]]);
        $this->assertDatabaseCount('exchange_rates', 1);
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
        $this->actingAsStaff($staff);

    }
}
