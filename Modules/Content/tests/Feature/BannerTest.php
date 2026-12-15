<?php

namespace Modules\Content\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Modules\AccessControl\Database\Seeders\AccessControlDatabaseSeeder;
use Modules\Content\Infrastructure\Persistence\Models\Banner;
use Modules\Identity\Infrastructure\Persistence\Models\StaffUser;
use Modules\Identity\Infrastructure\Persistence\Models\User;
use Modules\Organizations\Infrastructure\Persistence\Models\Organization;
use Tests\TestCase;

/**
 * FR-ADM-15 AC-1 banners: image, link, placement and display period. Parity
 * with the legacy banner feature is unverified (GAP-013); these tests pin the
 * D1 contract.
 */
class BannerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(AccessControlDatabaseSeeder::class);
        Storage::fake('public');
    }

    public function test_admin_uploads_a_banner_image_and_the_action_is_audited(): void
    {
        $admin = $this->signInAs('admin');
        $office = $this->office();

        $response = $this->post('/api/v1/admin/banners', $this->payload([
            'title_en' => 'Spring offers',
            'link_type' => 'internal', 'link_screen' => 'organization', 'link_target_id' => $office->id,
        ]), ['Accept' => 'application/json'])->assertCreated()
            ->assertJsonPath('data.banner.status', 'live')
            ->assertJsonPath('data.banner.link.type', 'internal')
            ->assertJsonPath('data.banner.link.screen', 'organization')
            ->assertJsonPath('data.banner.link.target_id', $office->id)
            ->assertJsonPath('data.banner.title_en', 'Spring offers');

        $banner = Banner::query()->findOrFail($response->json('data.banner.id'));
        $this->assertStringStartsWith('content/banners/', $banner->image_path);
        Storage::disk('public')->assertExists($banner->image_path);
        $this->assertDatabaseHas('audit_logs', ['event_type' => 'banner.created', 'actor_id' => $admin->id, 'target_id' => $banner->id]);
        $this->get('/api/v1/admin/banners/'.$banner->id.'/image')->assertOk();
    }

    public function test_image_type_and_size_are_enforced(): void
    {
        $this->signInAs('admin');

        $this->post('/api/v1/admin/banners', $this->payload(['image' => UploadedFile::fake()->create('banner.pdf', 100, 'application/pdf')]), ['Accept' => 'application/json'])
            ->assertUnprocessable()->assertJsonValidationErrors(['image'], 'error.details');
        $this->post('/api/v1/admin/banners', $this->payload(['image' => UploadedFile::fake()->create('banner.svg', 2, 'image/svg+xml')]), ['Accept' => 'application/json'])
            ->assertUnprocessable()->assertJsonValidationErrors(['image'], 'error.details');
        $this->post('/api/v1/admin/banners', $this->payload(['image' => UploadedFile::fake()->image('big.png')->size(5000)]), ['Accept' => 'application/json'])
            ->assertUnprocessable()->assertJsonValidationErrors(['image'], 'error.details');
        $this->post('/api/v1/admin/banners', $this->payload(['image' => UploadedFile::fake()->image('ok.webp')]), ['Accept' => 'application/json'])
            ->assertCreated();

        $this->assertDatabaseCount('content_banners', 1);
        $this->assertCount(1, Storage::disk('public')->allFiles('content/banners'));
    }

    public function test_unsafe_external_urls_are_rejected(): void
    {
        $this->signInAs('admin');
        $unsafe = [
            'javascript:alert(1)', 'http://example.com/offer', 'data:text/html;base64,PHNjcmlwdD4=',
            '//example.com/offer', 'https://user:secret@example.com', 'ftp://example.com', 'https:///nohost',
            'JAVASCRIPT:alert(1)', "https://example.com/\nfoo", 'intent://scan#Intent;end',
        ];

        foreach ($unsafe as $url) {
            $this->post('/api/v1/admin/banners', $this->payload(['link_type' => 'external', 'link_url' => $url]), ['Accept' => 'application/json'])
                ->assertUnprocessable()->assertJsonValidationErrors(['link_url'], 'error.details');
        }

        $this->post('/api/v1/admin/banners', $this->payload(['link_type' => 'external', 'link_url' => 'https://inside.example/offers?ref=banner']), ['Accept' => 'application/json'])
            ->assertCreated()->assertJsonPath('data.banner.link.url', 'https://inside.example/offers?ref=banner');
        $this->assertDatabaseCount('content_banners', 1);
    }

    public function test_link_shapes_cannot_be_mixed_and_screens_are_allow_listed(): void
    {
        $this->signInAs('admin');

        $cases = [
            [['link_type' => 'none', 'link_url' => 'https://example.com'], 'link_url'],
            [['link_type' => 'internal', 'link_screen' => 'admin_panel'], 'link_screen'],
            [['link_type' => 'internal'], 'link_screen'],
            [['link_type' => 'internal', 'link_screen' => 'listing'], 'link_target_id'],
            [['link_type' => 'internal', 'link_screen' => 'home', 'link_target_id' => '0198c2b4-0000-7000-8000-000000000001'], 'link_target_id'],
            // A target that does not exist would be a dead link in the app.
            [['link_type' => 'internal', 'link_screen' => 'listing', 'link_target_id' => '0198c2b4-0000-7000-8000-000000000001'], 'link_target_id'],
            [['link_type' => 'internal', 'link_screen' => 'organization', 'link_target_id' => '0198c2b4-0000-7000-8000-000000000001'], 'link_target_id'],
            [['link_type' => 'external'], 'link_url'],
            [['link_screen' => 'home'], 'link_screen'],
            [['placement' => 'sidebar'], 'placement'],
        ];

        foreach ($cases as [$overrides, $field]) {
            $this->post('/api/v1/admin/banners', $this->payload($overrides), ['Accept' => 'application/json'])
                ->assertUnprocessable()->assertJsonValidationErrors([$field], 'error.details');
        }

        $this->assertDatabaseCount('content_banners', 0);
    }

    public function test_the_display_period_must_end_after_it_starts(): void
    {
        $this->signInAs('admin');

        $this->post('/api/v1/admin/banners', $this->payload([
            'starts_at' => now()->addDay()->toISOString(), 'ends_at' => now()->toISOString(),
        ]), ['Accept' => 'application/json'])->assertUnprocessable()->assertJsonValidationErrors(['ends_at'], 'error.details');

        $banner = $this->banner();
        $this->patchJson('/api/v1/admin/banners/'.$banner->id, ['ends_at' => $banner->starts_at->subHour()->toISOString()])
            ->assertUnprocessable()->assertJsonValidationErrors(['ends_at'], 'error.details');
    }

    public function test_public_banners_are_active_inside_their_window_filtered_and_ordered(): void
    {
        $second = $this->banner(['display_order' => 20, 'title_ar' => 'الثاني']);
        $first = $this->banner(['display_order' => 10, 'title_ar' => 'الأول', 'title_en' => 'First']);
        $this->banner(['is_active' => false]);
        $this->banner(['starts_at' => now()->addDay(), 'ends_at' => now()->addDays(3)]);
        $expired = $this->banner(['starts_at' => now()->subDays(3), 'ends_at' => now()->subMinute()]);
        $search = $this->banner(['placement' => 'search_top']);

        $items = $this->getJson('/api/v1/public/banners?placement=home_top')->assertOk()->json('data.items');
        $this->assertSame([$first->id, $second->id], array_column($items, 'id'));
        $this->assertSame('الأول', $items[0]['title_ar']);
        $this->assertSame('First', $items[0]['title_en']);
        $this->assertArrayNotHasKey('created_by', $items[0]);

        $this->getJson('/api/v1/public/banners?placement=search_top')->assertOk()
            ->assertJsonCount(1, 'data.items')->assertJsonPath('data.items.0.id', $search->id);
        $this->getJson('/api/v1/public/banners')->assertOk()->assertJsonCount(3, 'data.items');
        $this->getJson('/api/v1/public/banners?placement=sidebar')->assertUnprocessable();

        $this->get('/api/v1/public/banners/'.$first->id.'/image')->assertOk();
        $this->get('/api/v1/public/banners/'.$expired->id.'/image')->assertNotFound();
    }

    public function test_admin_updates_relinks_replaces_the_image_and_deletes(): void
    {
        $this->signInAs('admin');
        $banner = $this->banner(['link_type' => 'external', 'link_url' => 'https://example.com']);
        $oldPath = $banner->image_path;

        $this->patchJson('/api/v1/admin/banners/'.$banner->id, ['link_type' => 'internal', 'link_screen' => 'services', 'is_active' => false])->assertOk()
            ->assertJsonPath('data.banner.link', ['type' => 'internal', 'screen' => 'services', 'target_id' => null, 'url' => null])
            ->assertJsonPath('data.banner.status', 'inactive');
        $this->assertDatabaseHas('audit_logs', ['event_type' => 'banner.updated', 'target_id' => $banner->id]);

        $this->post('/api/v1/admin/banners/'.$banner->id.'/image', ['image' => UploadedFile::fake()->image('new.jpg')], ['Accept' => 'application/json'])->assertOk();
        $newPath = (string) Banner::query()->findOrFail($banner->id)->image_path;
        $this->assertNotSame($oldPath, $newPath);
        Storage::disk('public')->assertMissing($oldPath);
        Storage::disk('public')->assertExists($newPath);

        $this->getJson('/api/v1/admin/banners?status=inactive')->assertOk()->assertJsonCount(1, 'data.items');
        $this->deleteJson('/api/v1/admin/banners/'.$banner->id)->assertOk();
        $this->assertDatabaseMissing('content_banners', ['id' => $banner->id]);
        Storage::disk('public')->assertMissing($newPath);
        $this->assertDatabaseHas('audit_logs', ['event_type' => 'banner.deleted', 'target_id' => $banner->id]);
    }

    public function test_banner_management_requires_content_permissions(): void
    {
        $banner = $this->banner();

        foreach (['support', 'reviewer', 'sales'] as $role) {
            $this->signInAs($role);
            $this->getJson('/api/v1/admin/banners')->assertForbidden();
            $this->post('/api/v1/admin/banners', $this->payload(), ['Accept' => 'application/json'])->assertForbidden();
            $this->patchJson('/api/v1/admin/banners/'.$banner->id, ['title_ar' => 'تعديل'])->assertForbidden();
            $this->deleteJson('/api/v1/admin/banners/'.$banner->id)->assertForbidden();
        }

        $this->withoutToken();
        $this->getJson('/api/v1/admin/banners')->assertUnauthorized();
        $this->assertDatabaseHas('content_banners', ['id' => $banner->id, 'title_ar' => $banner->title_ar]);
    }

    private function signInAs(string $role): StaffUser
    {
        $staff = StaffUser::factory()->create(['mfa_confirmed_at' => now()]);
        $staff->assignRole($role);
        $this->actingAsStaff($staff);

        return $staff;
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return $overrides + [
            'title_ar' => 'عروض الربيع',
            'image' => UploadedFile::fake()->image('banner.jpg', 1200, 400),
            'placement' => 'home_top',
            'starts_at' => now()->subHour()->toISOString(),
            'ends_at' => now()->addWeek()->toISOString(),
            'display_order' => 1,
        ];
    }

    private function office(): Organization
    {
        $organization = new Organization;
        $organization->forceFill([
            'owner_user_id' => User::factory()->create()->id,
            'slug' => 'banner-office',
            'commercial_name' => 'مكتب البانر',
            'commercial_registration_number' => 'CR 5151',
            'commercial_registration_hash' => hash('sha256', 'CR 5151'),
            'address' => 'Damascus',
            'contact_numbers' => ['+963944000111'],
            'verification_status' => 'verified',
            'account_status' => 'active',
            'verified_at' => now(),
        ])->save();

        return $organization;
    }

    /** @param array<string, mixed> $overrides */
    private function banner(array $overrides = []): Banner
    {
        $path = UploadedFile::fake()->image('seed.png')->store(Banner::DIRECTORY, Banner::DISK);
        $creator = StaffUser::factory()->create();

        $banner = new Banner;
        $banner->forceFill($overrides + [
            'title_ar' => 'بانر',
            'image_path' => $path,
            'placement' => 'home_top',
            'link_type' => 'none',
            'starts_at' => now()->subDay(),
            'ends_at' => now()->addDay(),
            'is_active' => true,
            'display_order' => 0,
            'created_by' => $creator->id,
        ])->save();

        return $banner;
    }
}
