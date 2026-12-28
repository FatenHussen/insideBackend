<?php

namespace Modules\Identity\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\Identity\Infrastructure\Persistence\Models\User;
use Tests\TestCase;

/**
 * FR-AUTH-07 / GAP-014: the `privacy_policy.retention` deletion step erases
 * the profile's personal data once the retention period has passed.
 */
class AccountDeletionRetentionTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_profile_is_erased_only_after_the_retention_period(): void
    {
        Storage::fake('local');
        config(['identity.deleted_profile_retention_days' => 30]);
        Storage::disk('local')->put('profiles/picture.jpg', 'image-bytes');
        $user = User::factory()->create([
            'display_name' => 'سارة', 'email' => 'sara@example.com', 'status' => 'deletion_pending', 'marketing_opt_in' => true,
        ]);
        $user->forceFill(['profile_image_path' => 'profiles/picture.jpg'])->save();
        $requestId = $this->deletionRequest($user);

        $this->artisan('identity:process-deletions')->assertSuccessful();

        $this->assertSame('سارة', $user->fresh()->display_name);
        $this->assertSame(['privacy_policy.retention'], $this->pending($requestId));
        $this->assertDatabaseHas('account_deletion_requests', ['id' => $requestId, 'status' => 'awaiting_integrations']);

        $this->travel(30)->days();
        $this->artisan('identity:process-deletions')->assertSuccessful();

        $purged = $user->fresh();
        $this->assertNull($purged->display_name);
        $this->assertNull($purged->email);
        $this->assertNull($purged->profile_image_path);
        $this->assertFalse($purged->marketing_opt_in);
        $this->assertSame('deletion_pending', $purged->status);
        Storage::disk('local')->assertMissing('profiles/picture.jpg');
        $this->assertSame([], $this->pending($requestId));
        $this->assertDatabaseHas('account_deletion_requests', ['id' => $requestId, 'status' => 'integrations_completed']);
        $this->assertDatabaseHas('audit_logs', ['event_type' => 'customer.profile_purged', 'target_id' => $user->id]);
    }

    public function test_a_restored_account_keeps_its_profile(): void
    {
        config(['identity.deleted_profile_retention_days' => 0]);
        $user = User::factory()->create(['display_name' => 'سارة', 'status' => 'active']);
        $requestId = $this->deletionRequest($user);

        $this->artisan('identity:process-deletions')->assertSuccessful();

        $this->assertSame('سارة', $user->fresh()->display_name);
        $this->assertSame([], $this->pending($requestId));
    }

    private function deletionRequest(User $user): string
    {
        $id = (string) Str::uuid();
        DB::table('account_deletion_requests')->insert([
            'id' => $id, 'user_id' => $user->id, 'status' => 'awaiting_integrations',
            'pending_integrations' => json_encode(['privacy_policy.retention']),
            'confirmed_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);

        return $id;
    }

    /** @return list<string> */
    private function pending(string $requestId): array
    {
        return json_decode((string) DB::table('account_deletion_requests')->where('id', $requestId)->value('pending_integrations'), true);
    }
}
