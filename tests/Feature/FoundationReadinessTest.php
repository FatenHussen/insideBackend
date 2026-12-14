<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

/** Stage 12: readiness reports dependency health without leaking any detail. */
#[Group('foundation')]
class FoundationReadinessTest extends TestCase
{
    use RefreshDatabase;

    public function test_reports_ready_when_database_cache_and_disks_work(): void
    {
        Storage::fake('local');
        Storage::fake('public');

        $this->getJson('/api/v1/health/ready')->assertOk()
            ->assertHeaderContains('Cache-Control', 'no-store')
            ->assertJsonPath('data.status', 'ready')
            ->assertJsonPath('data.checks', ['database' => 'ok', 'cache' => 'ok', 'storage_private' => 'ok', 'storage_public' => 'ok']);

        // The probe leaves nothing behind on the disks.
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_answers_503_without_details_when_a_dependency_fails(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        config(['cache.default' => 'unavailable-store']);

        $response = $this->getJson('/api/v1/health/ready')->assertStatus(503)
            ->assertJsonPath('error.code', 'NOT_READY')
            ->assertJsonPath('error.details.checks.cache', 'failed')
            ->assertJsonPath('error.details.checks.database', 'ok');

        // No exception text, store name or path is exposed.
        $this->assertStringNotContainsString('unavailable-store', (string) $response->getContent());
    }
}
