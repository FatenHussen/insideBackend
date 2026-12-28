<?php

namespace Modules\Analytics\Tests\Feature;

use App\Shared\Contracts\AnalyticsRecorder;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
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

    /** FR-ADM-01 AC-3: office review time counts the requests decided in the period. */
    public function test_office_review_time_averages_the_requests_decided_in_the_period(): void
    {
        $organization = new Organization;
        $organization->forceFill([
            'owner_user_id' => User::factory()->create()->id, 'slug' => 'review-time-office', 'commercial_name' => 'مكتب الزمن',
            'address' => 'Damascus', 'contact_numbers' => ['+963944000222'], 'verification_status' => 'verified', 'account_status' => 'active',
        ])->save();
        foreach ([
            [1, '2026-11-20 08:00:00', '2026-11-20 09:00:00', 'rejected'],
            [2, '2026-11-21 08:00:00', '2026-11-21 11:00:00', 'approved'],
            [3, '2026-10-01 08:00:00', '2026-10-05 08:00:00', 'rejected'],
            [4, '2026-11-25 08:00:00', null, 'pending'],
        ] as [$version, $submittedAt, $decidedAt, $status]) {
            DB::table('organization_verification_requests')->insert([
                'id' => (string) Str::uuid(), 'organization_id' => $organization->id, 'submission_version' => $version,
                'profile_version' => 1, 'document_versions' => '{}', 'status' => $status,
                'submitted_at' => $submittedAt, 'decided_at' => $decidedAt, 'created_at' => $submittedAt, 'updated_at' => $submittedAt,
            ]);
        }

        $this->signIn('admin');
        $this->getJson('/api/v1/admin/metrics?from=2026-11-15&to=2026-11-30')->assertOk()
            ->assertJsonPath('data.metrics.average_office_review_seconds', 7200)
            ->assertJsonPath('data.previous_metrics.average_office_review_seconds', null);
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

    /** D2/D3 indicators appear only while their phase gate is open. */
    public function test_payment_and_investment_indicators_follow_their_phase_gates(): void
    {
        $payer = User::factory()->create();
        foreach ([['2026-11-20 10:00:00', 'succeeded', 'listing_featuring', '120000.00'], ['2026-11-21 10:00:00', 'succeeded', 'promotion', '250000.50'],
            ['2026-11-22 10:00:00', 'failed', 'promotion', '99.00'], ['2026-10-01 10:00:00', 'succeeded', 'promotion', '1.00']] as $index => [$paidAt, $status, $purpose, $amount]) {
            DB::table('payments')->insert([
                'id' => (string) Str::uuid(), 'reference' => 'PAY-TEST-'.$index, 'payer_user_id' => $payer->id, 'purpose' => $purpose,
                'subject' => '{}', 'description_ar' => 'دفعة', 'description_en' => 'Payment', 'price_usd' => '10', 'amount_usd' => '10',
                'exchange_rate' => '12000', 'amount_gateway' => $amount, 'gateway_currency' => 'SYP', 'method' => 'sham_cash',
                'status' => $status, 'expires_at' => $paidAt, 'paid_at' => $status === 'succeeded' ? $paidAt : null,
                'created_at' => $paidAt, 'updated_at' => $paidAt,
            ]);
        }

        $this->signIn('admin');
        $this->getJson('/api/v1/admin/metrics?from=2026-11-15&to=2026-11-30')->assertOk()
            ->assertJsonMissingPath('data.metrics.payments_succeeded')
            ->assertJsonMissingPath('data.metrics.investment_interests');

        config(['inside.features.payments' => true, 'inside.features.investments' => true]);
        $this->getJson('/api/v1/admin/metrics?from=2026-11-15&to=2026-11-30')->assertOk()
            ->assertJsonPath('data.metrics.payments_succeeded', 2)
            ->assertJsonPath('data.metrics.payments_collected', ['SYP' => '370000.50'])
            ->assertJsonPath('data.metrics.payments_by_purpose', ['listing_featuring' => 1, 'promotion' => 1])
            ->assertJsonPath('data.metrics.investment_projects_published', 0)
            ->assertJsonPath('data.metrics.investment_opportunities_published', 0)
            ->assertJsonPath('data.metrics.investment_interests', 0);
    }

    private function signIn(string $role): void
    {
        $staff = StaffUser::factory()->create(['mfa_confirmed_at' => now()]);
        $staff->assignRole($role);
        $this->app['auth']->forgetGuards();
        $this->actingAsStaff($staff);
    }
}
