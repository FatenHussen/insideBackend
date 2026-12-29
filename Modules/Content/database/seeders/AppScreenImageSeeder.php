<?php

namespace Modules\Content\Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\Content\Infrastructure\Persistence\Models\AppScreen;

/**
 * The approved backdrops of «01 · Splash» (1:914, Damascus at night) and
 * «02 · Welcome» (1:947), bundled under resources/images/app-screens.
 *
 * Idempotent: a screen gets its bundled image only while it has none, or
 * while its stored file is missing, so an image the dashboard replaced is
 * never overwritten.
 */
class AppScreenImageSeeder extends Seeder
{
    /** @var array<string, string> */
    private const IMAGES = [
        AppScreen::SPLASH => 'splash.jpg',
        AppScreen::WELCOME => 'welcome.jpg',
    ];

    public function run(): void
    {
        AppScreen::ensure();
        $disk = Storage::disk(AppScreen::DISK);

        foreach (self::IMAGES as $key => $file) {
            $screen = AppScreen::query()->where('key', $key)->firstOrFail();
            if (is_string($screen->image_path) && $screen->image_path !== '' && $disk->exists($screen->image_path)) {
                continue;
            }

            $path = AppScreen::DIRECTORY.'/'.Str::uuid()->toString().'.jpg';
            $disk->put($path, (string) file_get_contents(module_path('Content', 'resources/images/app-screens/'.$file)));
            $screen->forceFill(['image_path' => $path])->save();
        }
    }
}
