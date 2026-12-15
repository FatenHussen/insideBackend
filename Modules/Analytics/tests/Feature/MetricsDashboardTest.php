<?php

namespace Modules\Analytics\Tests\Feature;

use App\Shared\Contracts\AnalyticsRecorder;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\AccessControl\Database\Seeders\AccessControlDatabaseSeeder;
use Modules\Identity\Infrastructure\Persistence\Models\StaffUser;
use Modules\Identity\Infrastructure\Persistence\Models\User;
use Modules\Organizations\Infrastructure\Persistence\Models\Organization;
use Tests\TestCase;

/** FR-ADM-10: real event-based indicators, deduplication, launch clipping and access. */
class MetricsDashboardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(AccessControlDatabaseSeeder::class);
    }

    public function test_replayed_events_are_counted_once_and_periods_compare(): void
    {
        $recorder = app(AnalyticsRecorder::class);
        $recorder->record('request.accepted', 'request.accepted:a', [], null, CarbonImmutable::parse('2026-11-20'));
        // A replay of the same fact.
        $recorder->record('request.accepted', 'request.accepted:a', [], null, CarbonImmutable::parse('2026-11-20'));
        $recorder->record('request.accepted', 'request.accepted:b', [], null, CarbonImmutable::parse('2026-11-25'));
        $recorder->record('request.accepted', 'request.accepted:c', [], null, CarbonImmutable::parse('2026-11-05'));
        $recorder->record('request.first_offer_sent', 'x', ['seconds_since_acceptance' => 100], null, CarbonImmutable::parse('2026-11-21'));
        $recorder->record('request.first_offer_sent', 'y', ['seconds_since_acceptance' => 300], null, CarbonImmutable::parse('2026-11-22'));
        $this->assertDatabaseCount('analytics_events', 5);

        $this->signIn('admin');
        $this->getJson('/api/v1/admin/metrics?from=2026-11-15&to=2026-11-30')->assertOk()
            ->assertJsonPath('data.metrics.genuine_requests', 2)
            ->assertJsonPath('data.previous_metrics.genuine_requests', 1)
            ->assertJsonPath('data.metrics.average_first_offer_seconds', 200)
            ->assertJsonPath('data.targets.genuine_requests.target', 1000)
            ->assertJsonPath('data.metrics.listings_published', 0);
    }

    /** A record exactly on the boundary belongs to one period, never both. */
    public function test_a_record_on_the_period_boundary_is_counted_once(): void
    {
        $organization = new Organization;
        $organization->forceFill([
            'owner_user_id' => User::factory()->create()->id,
            'slug' => 'boundary-office',
            'commercial_name' => 'مكتب الحد',
            'commercial_registration_number' => 'CR 4242',
            'commercial_registration_hash' => hash('sha256', 'CR 4242'),
            'address' => 'Damascus',
            'contact_numbers' => ['+963944000111'],
            'verification_status' => 'verified',
            'account_status' => 'active',
            'verified_at' => CarbonImmutable::parse('2026-11-15 00:00:00'),
        ])->save();

        $this->signIn('admin');
        $this->getJson('/api/v1/admin/metrics?from=2026-11-15&to=2026-11-30')->assertOk()
            ->assertJsonPath('data.metrics.offices_verified', 1)
            ->assertJsonPath('data.previous_metrics.offices_verified', 0);
    }

    public function test_measurement_starts_at_launch(): void
    {
        config(['inside.launch_at' => '2026-11-22T00:00:00Z']);
        $recorder = app(AnalyticsRecorder::class);
        $recorder->record('request.accepted', 'before', [], null, CarbonImmutable::parse('2026-11-20'));
        $recorder->record('request.accepted', 'after', [], null, CarbonImmutable::parse('2026-11-25'));

        $this->signIn('admin');
        $this->getJson('/api/v1/admin/metrics?from=2026-11-01&to=2026-11-30')->assertOk()
            ->assertJsonPath('data.metrics.genuine_requests', 1)
            ->assertJsonPath('data.targets.genuine_requests.achieved', 1);
    }

    public function test_metrics_are_restricted_to_analytics_permissions(): void
    {
        $this->signIn('reviewer');
        $this->getJson('/api/v1/admin/metrics')->assertForbidden();
        $this->get('/api/v1/admin/metrics/export', ['Accept' => 'application/json'])->assertForbidden();

        $this->signIn('admin');
        $this->get('/api/v1/admin/metrics/export?from=2026-11-01&to=2026-11-30')->assertOk();
        $this->assertDatabaseHas('audit_logs', ['event_type' => 'analytics.exported']);
    }

    private function signIn(string $role): void
    {
        $staff = StaffUser::factory()->create(['mfa_confirmed_at' => now()]);
        $staff->assignRole($role);
        $this->app['auth']->forgetGuards();
        $this->actingAsStaff($staff);
    }
}
