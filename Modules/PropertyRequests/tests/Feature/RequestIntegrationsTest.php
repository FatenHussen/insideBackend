<?php

namespace Modules\PropertyRequests\Tests\Feature;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Notifications\Domain\Contracts\CampaignAudienceSource;
use Modules\PropertyRequests\Infrastructure\Persistence\Models\PropertyRequest;
use Tests\TestCase;

/**
 * Cross-module contracts: the FR-ADM-09 campaign audience source, the
 * FR-AUTH-07 deletion participant and the daily schedule.
 */
class RequestIntegrationsTest extends TestCase
{
    use PropertyRequestTestHelpers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRequestFixtures();
    }

    public function test_campaign_audience_selects_seekers_with_open_matching_requests(): void
    {
        $inMazzeh = $this->seeker();
        $this->submitRequest($inMazzeh);
        $renter = $this->seeker();
        $this->submitRequest($renter, ['purpose_id' => $this->purposeId('rent'), 'region_id' => $this->regionId('aleppo-city')]);
        $closed = $this->seeker();
        $closedId = $this->submitRequest($closed);
        $this->postJson('/api/v1/mobile/requests/'.$closedId.'/close', ['reason' => 'found_elsewhere'])->assertOk();

        $source = collect(app()->tagged('inside.campaign_audience_sources'))
            ->first(fn (object $candidate): bool => $candidate instanceof CampaignAudienceSource && str_contains($candidate::class, 'PropertyRequests'));
        $this->assertInstanceOf(CampaignAudienceSource::class, $source);

        $this->assertNull($source->userIdsMatching([]));
        // A governorate covers the regions inside it.
        $ids = $source->userIdsMatching(['region_ids' => [$this->regionId('damascus')]])?->pluck('user_id')->all();
        $this->assertSame([$inMazzeh->id], $ids);
        $ids = $source->userIdsMatching(['purpose_ids' => [$this->purposeId('rent')]])?->pluck('user_id')->all();
        $this->assertSame([$renter->id], $ids);
    }

    public function test_account_deletion_closes_open_requests_once(): void
    {
        $seeker = $this->seeker();
        $open = $this->submitRequest($seeker);
        $rejected = $this->submitRequest($seeker);
        $this->signInAs('admin');
        $this->postJson('/api/v1/admin/requests/'.$rejected.'/reject', ['reason_code' => 'not_serious'])->assertOk();

        DB::table('account_deletion_requests')->insert([
            'id' => (string) Str::uuid(), 'user_id' => $seeker->id, 'status' => 'awaiting_integrations',
            'pending_integrations' => json_encode(['property_requests.close']),
            'confirmed_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);

        Artisan::call('identity:process-deletions');
        Artisan::call('identity:process-deletions');

        $this->assertDatabaseHas('property_requests', ['id' => $open, 'status' => 'closed', 'closure_reason' => PropertyRequest::CLOSURE_ACCOUNT_DELETED, 'closed_by_type' => 'system']);
        $this->assertDatabaseHas('property_requests', ['id' => $rejected, 'status' => 'rejected']);
        $this->assertSame(1, DB::table('property_request_events')->where('request_id', $open)->where('event_type', 'request.closed')->count());
        $this->assertDatabaseHas('account_deletion_requests', ['user_id' => $seeker->id, 'status' => 'integrations_completed']);
    }

    public function test_the_daily_jobs_are_scheduled(): void
    {
        $commands = collect(app(Schedule::class)->events())->map(fn ($event): string => (string) $event->command)->implode("\n");

        $this->assertStringContainsString('property-requests:ask-continuation', $commands);
        $this->assertStringContainsString('property-requests:refresh-matches', $commands);
        $this->assertStringContainsString('property-requests:send-match-digests', $commands);
    }
}
