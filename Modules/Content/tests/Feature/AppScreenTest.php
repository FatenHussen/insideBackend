<?php

namespace Modules\Content\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Modules\AccessControl\Database\Seeders\AccessControlDatabaseSeeder;
use Modules\Content\Infrastructure\Persistence\Models\AppScreen;
use Modules\Identity\Infrastructure\Persistence\Models\StaffUser;
use Tests\TestCase;

/** Splash and welcome screens edited from the dashboard and read by the app. */
class AppScreenTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(AccessControlDatabaseSeeder::class);
        Storage::fake('public');
    }

    public function test_the_app_reads_both_screens_with_the_design_copy_before_any_edit(): void
    {
        $this->getJson('/api/v1/public/app-screens')->assertOk()
            ->assertJsonPath('data.screens.splash.tagline_ar', 'من زاوية مختلفة')
            ->assertJsonPath('data.screens.splash.image_url', null)
            ->assertJsonMissingPath('data.screens.splash.headline_ar')
            ->assertJsonPath('data.screens.welcome.headline_ar', 'بيتك القادم، من زاوية مختلفة')
            ->assertJsonPath('data.screens.welcome.primary_cta_ar', 'ابدأ الآن')
            ->assertJsonMissingPath('data.screens.welcome.updated_by');

        $this->get('/api/v1/public/app-screens/splash/image')->assertNotFound();
        $this->get('/api/v1/public/app-screens/home/image')->assertNotFound();
        $this->assertSame(2, AppScreen::query()->count());
    }

    public function test_the_welcome_screen_carries_the_support_numbers_only_when_configured(): void
    {
        config(['inside.contact.phone' => null, 'inside.contact.whatsapp' => '  ']);
        $this->getJson('/api/v1/public/app-screens')->assertOk()
            ->assertJsonPath('data.support', ['phone' => null, 'whatsapp' => null, 'whatsapp_url' => null, 'email' => null, 'hours_ar' => null, 'hours_en' => null]);

        config(['inside.contact.phone' => '+963112223344', 'inside.contact.whatsapp' => '+963 955 111 222']);
        $this->getJson('/api/v1/public/app-screens')->assertOk()
            ->assertJsonPath('data.support.phone', '+963112223344')
            ->assertJsonPath('data.support.whatsapp', '+963 955 111 222')
            ->assertJsonPath('data.support.whatsapp_url', 'https://wa.me/963955111222');
    }

    public function test_admin_edits_copy_and_replaces_the_background(): void
    {
        $admin = $this->signInAs('admin');

        $this->getJson('/api/v1/admin/app-screens')->assertOk()
            ->assertJsonCount(2, 'data.items')
            ->assertJsonPath('data.items.0.key', 'splash')
            ->assertJsonPath('data.items.1.key', 'welcome');

        $id = $this->patchJson('/api/v1/admin/app-screens/welcome', ['headline_ar' => 'أهلاً بك في INSIDE'])
            ->assertOk()
            ->assertJsonPath('data.screen.headline_ar', 'أهلاً بك في INSIDE')
            ->assertJsonPath('data.screen.updated_by', $admin->id)
            ->json('data.screen.id');
        $this->assertDatabaseHas('audit_logs', ['event_type' => 'app_screen.updated', 'actor_id' => $admin->id, 'target_id' => $id]);

        $this->patchJson('/api/v1/admin/app-screens/splash', ['headline_ar' => 'لا'])->assertUnprocessable();

        $this->post('/api/v1/admin/app-screens/splash/image', ['image' => UploadedFile::fake()->image('splash.jpg', 800, 1600)], ['Accept' => 'application/json'])
            ->assertOk()->assertJsonPath('data.screen.image_url', route('api.v1.admin.app-screens.image', 'splash'));
        $first = (string) AppScreen::findByKey('splash')->image_path;
        Storage::disk('public')->assertExists($first);

        $this->post('/api/v1/admin/app-screens/splash/image', ['image' => UploadedFile::fake()->image('next.png')], ['Accept' => 'application/json'])->assertOk();
        Storage::disk('public')->assertMissing($first);
        $this->assertDatabaseHas('audit_logs', ['event_type' => 'app_screen.image_replaced', 'actor_id' => $admin->id]);

        $this->get('/api/v1/admin/app-screens/splash/image')->assertOk();
        $this->get('/api/v1/public/app-screens/splash/image')->assertOk();
        $this->getJson('/api/v1/public/app-screens')->assertOk()
            ->assertJsonPath('data.screens.welcome.headline_ar', 'أهلاً بك في INSIDE')
            ->assertJsonPath('data.screens.splash.image_url', route('api.v1.public.app-screens.image', 'splash'));
    }

    public function test_editing_requires_content_permissions(): void
    {
        $this->signInAs('support');
        $this->getJson('/api/v1/admin/app-screens')->assertForbidden();
        $this->patchJson('/api/v1/admin/app-screens/splash', ['tagline_ar' => 'x'])->assertForbidden();

        $this->withoutToken();
        $this->getJson('/api/v1/admin/app-screens')->assertUnauthorized();
    }

    private function signInAs(string $role): StaffUser
    {
        $staff = StaffUser::factory()->create(['mfa_confirmed_at' => now()]);
        $staff->assignRole($role);
        $this->actingAsStaff($staff);

        return $staff;
    }
}
