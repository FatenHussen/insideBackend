<?php

namespace Modules\Settings\Tests\Feature;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Identity\Infrastructure\Persistence\Models\StaffUser;
use Modules\Settings\Application\Services\ExchangeRateLookup;
use Modules\Settings\Infrastructure\Persistence\Models\ExchangeRate;
use Tests\TestCase;

/**
 * The anonymous, display-only read of the exchange rates in force.
 */
class PublicExchangeRateTest extends TestCase
{
    use RefreshDatabase;

    private StaffUser $author;

    protected function setUp(): void
    {
        parent::setUp();
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-14T12:00:00Z'));
        $this->author = StaffUser::factory()->create();
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    public function test_anonymous_caller_reads_the_latest_rate_in_force_per_pair(): void
    {
        $this->rate('USD', 'SYP', '13000.0000000000', '2026-11-01 00:00:00');
        $this->rate('USD', 'SYP', '13500.5000000000', '2026-12-01 00:00:00');
        // Scheduled for later, so not yet current.
        $this->rate('USD', 'SYP', '99999.0000000000', '2026-12-20 00:00:00');
        $this->rate('EUR', 'SYP', '14100.0000000000', '2026-12-10 00:00:00');

        $this->getJson('/api/v1/public/exchange-rates/current')->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonCount(2, 'data.rates')
            ->assertJsonPath('data.rates.0', [
                'base_currency' => 'EUR', 'quote_currency' => 'SYP', 'rate' => '14100.0000000000',
                'effective_at' => '2026-12-10T00:00:00.000000Z',
            ])
            ->assertJsonPath('data.rates.1.base_currency', 'USD')
            ->assertJsonPath('data.rates.1.rate', '13500.5000000000')
            ->assertJsonMissingPath('data.rates.0.reason')
            ->assertJsonMissingPath('data.rates.0.created_by');
    }

    public function test_no_rate_in_force_yields_an_empty_list(): void
    {
        $this->rate('USD', 'SYP', '13000.0000000000', '2026-12-20 00:00:00');

        $this->getJson('/api/v1/public/exchange-rates/current')->assertOk()->assertJsonCount(0, 'data.rates');
    }

    public function test_lookup_answers_a_pair_in_either_direction_with_the_newest_row(): void
    {
        $lookup = app(ExchangeRateLookup::class);
        $this->rate('USD', 'SYP', '13000.0000000000', '2026-11-01 00:00:00');
        $this->assertNull($lookup->latestBetween('USD', 'EUR'));
        $this->assertNull($lookup->latestBetween('USD', 'USD'));

        $inverse = $lookup->latestBetween('syp', 'usd');
        $this->assertInstanceOf(ExchangeRate::class, $inverse);
        $this->assertSame('13000.0000000000', $inverse->rate);

        // A newer inverse row wins over the older direct one.
        $this->rate('SYP', 'USD', '0.0000750000', '2026-12-01 00:00:00');
        $direct = $lookup->latestBetween('USD', 'SYP');
        $this->assertInstanceOf(ExchangeRate::class, $direct);
        $this->assertSame('SYP', $direct->base_currency);
        $this->assertSame('0.0000750000', $direct->rate);
    }

    private function rate(string $base, string $quote, string $rate, string $effectiveAt): void
    {
        ExchangeRate::query()->create([
            'base_currency' => $base, 'quote_currency' => $quote, 'rate' => $rate,
            'effective_at' => $effectiveAt, 'created_by' => $this->author->id, 'reason' => 'Published operational rate',
        ]);
    }
}
