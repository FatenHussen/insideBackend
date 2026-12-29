<?php

namespace Modules\Content\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Modules\Content\Database\Seeders\AppScreenImageSeeder;
use Modules\Content\Infrastructure\Persistence\Models\AppScreen;
use Tests\TestCase;

/** The bundled splash and welcome backdrops fill only screens without an image. */
class AppScreenImageSeederTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(AppScreen::DISK);
    }

    public function test_both_screens_get_the_bundled_backdrop_and_the_app_can_load_it(): void
    {
        $this->seed(AppScreenImageSeeder::class);

        $this->getJson('/api/v1/public/app-screens')->assertOk()
            ->assertJsonPath('data.screens.splash.image_url', route('api.v1.public.app-screens.image', 'splash'))
            ->assertJsonPath('data.screens.welcome.image_url', route('api.v1.public.app-screens.image', 'welcome'));
        $this->get('/api/v1/public/app-screens/splash/image')->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->get('/api/v1/public/app-screens/welcome/image')->assertOk();
    }

    public function test_an_image_set_from_the_dashboard_is_kept_and_a_missing_file_is_restored(): void
    {
        AppScreen::ensure();
        Storage::disk(AppScreen::DISK)->put('content/app-screens/from-dashboard.jpg', 'dashboard image');
        AppScreen::query()->where('key', AppScreen::SPLASH)->update(['image_path' => 'content/app-screens/from-dashboard.jpg']);
        AppScreen::query()->where('key', AppScreen::WELCOME)->update(['image_path' => 'content/app-screens/deleted.jpg']);

        $this->seed(AppScreenImageSeeder::class);
        $this->seed(AppScreenImageSeeder::class);

        $this->assertSame('content/app-screens/from-dashboard.jpg', AppScreen::findByKey(AppScreen::SPLASH)->image_path);
        $welcome = AppScreen::findByKey(AppScreen::WELCOME)->image_path;
        $this->assertNotSame('content/app-screens/deleted.jpg', $welcome);
        Storage::disk(AppScreen::DISK)->assertExists($welcome);
        $this->assertCount(2, Storage::disk(AppScreen::DISK)->files(AppScreen::DIRECTORY));
    }

    public function test_the_building_backdrop_an_earlier_release_seeded_on_welcome_is_replaced_by_the_villa(): void
    {
        AppScreen::ensure();
        $disk = Storage::disk(AppScreen::DISK);
        $disk->put('content/app-screens/old-welcome.jpg', (string) file_get_contents(module_path('Content', 'tests/fixtures/superseded-welcome.jpg')));
        AppScreen::query()->where('key', AppScreen::WELCOME)->update(['image_path' => 'content/app-screens/old-welcome.jpg']);

        $this->seed(AppScreenImageSeeder::class);

        $welcome = AppScreen::findByKey(AppScreen::WELCOME)->image_path;
        $this->assertNotSame('content/app-screens/old-welcome.jpg', $welcome);
        $disk->assertMissing('content/app-screens/old-welcome.jpg');
        $this->assertSame(sha1_file(module_path('Content', 'resources/images/app-screens/welcome.jpg')), sha1((string) $disk->get($welcome)));
    }
}
