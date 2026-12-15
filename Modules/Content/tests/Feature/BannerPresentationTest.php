<?php

namespace Modules\Content\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Modules\AccessControl\Database\Seeders\AccessControlDatabaseSeeder;
use Modules\Identity\Infrastructure\Persistence\Models\StaffUser;
use Tests\TestCase;

/**
 * The home banner's subtitle and call-to-action button ("اكتشف مزايا
 * الاشتراك"): set by the dashboard, shown by the app, both optional.
 */
class BannerPresentationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(AccessControlDatabaseSeeder::class);
        Storage::fake('public');
    }

    public function test_admin_sets_subtitle_and_cta_and_the_app_reads_them(): void
    {
        $this->signInAsAdmin();

        $id = $this->post('/api/v1/admin/banners', $this->payload([
            'subtitle_ar' => 'باقات للمكاتب العقارية بأسعار مخفضة',
            'subtitle_en' => 'Discounted packages for real estate offices',
            'cta_label_ar' => 'اكتشف مزايا الاشتراك',
            'cta_label_en' => 'Discover subscription benefits',
            'link_type' => 'internal', 'link_screen' => 'packages',
        ]), ['Accept' => 'application/json'])->assertCreated()
            ->assertJsonPath('data.banner.subtitle_ar', 'باقات للمكاتب العقارية بأسعار مخفضة')
            ->assertJsonPath('data.banner.cta_label_ar', 'اكتشف مزايا الاشتراك')
            ->assertJsonPath('data.banner.cta_label_en', 'Discover subscription benefits')
            ->json('data.banner.id');
        $this->assertDatabaseHas('audit_logs', ['event_type' => 'banner.created', 'target_id' => $id]);

        $this->withoutToken();
        $this->getJson('/api/v1/public/banners')->assertOk()
            ->assertJsonPath('data.items.0.id', $id)
            ->assertJsonPath('data.items.0.subtitle_ar', 'باقات للمكاتب العقارية بأسعار مخفضة')
            ->assertJsonPath('data.items.0.subtitle_en', 'Discounted packages for real estate offices')
            ->assertJsonPath('data.items.0.cta_label_ar', 'اكتشف مزايا الاشتراك')
            ->assertJsonPath('data.items.0.cta_label_en', 'Discover subscription benefits')
            ->assertJsonPath('data.items.0.link.screen', 'packages');
    }

    public function test_subtitle_and_cta_are_optional_editable_and_bounded(): void
    {
        $this->signInAsAdmin();

        $id = $this->post('/api/v1/admin/banners', $this->payload(), ['Accept' => 'application/json'])->assertCreated()
            ->assertJsonPath('data.banner.subtitle_ar', null)
            ->assertJsonPath('data.banner.subtitle_en', null)
            ->assertJsonPath('data.banner.cta_label_ar', null)
            ->assertJsonPath('data.banner.cta_label_en', null)
            ->json('data.banner.id');

        $this->patchJson('/api/v1/admin/banners/'.$id, ['subtitle_en' => 'New offers', 'cta_label_en' => 'Subscribe'])->assertOk()
            ->assertJsonPath('data.banner.subtitle_en', 'New offers')
            ->assertJsonPath('data.banner.cta_label_en', 'Subscribe');
        $this->patchJson('/api/v1/admin/banners/'.$id, ['cta_label_en' => null])->assertOk()
            ->assertJsonPath('data.banner.cta_label_en', null)
            ->assertJsonPath('data.banner.subtitle_en', 'New offers');
        $this->getJson('/api/v1/admin/banners/'.$id)->assertOk()->assertJsonPath('data.banner.subtitle_en', 'New offers');

        $this->patchJson('/api/v1/admin/banners/'.$id, ['subtitle_ar' => str_repeat('ب', 301), 'cta_label_ar' => str_repeat('ز', 61)])
            ->assertUnprocessable()->assertJsonValidationErrors(['subtitle_ar', 'cta_label_ar'], 'error.details');
        $this->patchJson('/api/v1/admin/banners/'.$id, ['subtitle_ar' => str_repeat('ب', 300), 'cta_label_ar' => str_repeat('ز', 60)])->assertOk();
    }

    private function signInAsAdmin(): StaffUser
    {
        $staff = StaffUser::factory()->create(['mfa_confirmed_at' => now()]);
        $staff->assignRole('admin');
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
            'title_ar' => 'اشترك الآن',
            'image' => UploadedFile::fake()->image('banner.jpg', 1200, 400),
            'placement' => 'home_top',
            'starts_at' => now()->subHour()->toISOString(),
            'ends_at' => now()->addWeek()->toISOString(),
            'display_order' => 1,
        ];
    }
}
