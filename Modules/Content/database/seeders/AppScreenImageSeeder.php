<?php

namespace Modules\Content\Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\Content\Infrastructure\Persistence\Models\AppScreen;

/**
 * The approved backdrops of «01 · Splash» (1:914, Damascus at night) and
 * «02 · Welcome» (1:947, the villa with the pool), bundled under
 * resources/images/app-screens.
 *
 * Idempotent: a screen gets its bundled image while it has none, while its
 * stored file is missing, or while it still shows an image an earlier release
 * bundled by mistake. An image the dashboard uploaded is never overwritten.
 */
class AppScreenImageSeeder extends Seeder
{
    /** @var array<string, string> */
    private const IMAGES = [
        AppScreen::SPLASH => 'splash.jpg',
        AppScreen::WELCOME => 'welcome.jpg',
    ];

    /**
     * SHA-1 of images earlier releases bundled and later replaced: the
     * apartment building first seeded as the welcome backdrop belongs to the
     * phone-number screen (03), which the app draws from its own assets.
     *
     * @var list<string>
     */
    private const SUPERSEDED = [
        'db2ed5fe83e22a0cfbaf6d116c1f297a26dce4a8',
    ];

    public function run(): void
    {
        AppScreen::ensure();
        $disk = Storage::disk(AppScreen::DISK);

        foreach (self::IMAGES as $key => $file) {
            $screen = AppScreen::query()->where('key', $key)->firstOrFail();
            $current = $screen->image_path;
            if (is_string($current) && $current !== '' && $disk->exists($current)
                && ! in_array(sha1((string) $disk->get($current)), self::SUPERSEDED, true)) {
                continue;
            }

            $path = AppScreen::DIRECTORY.'/'.Str::uuid()->toString().'.jpg';
            $disk->put($path, (string) file_get_contents(module_path('Content', 'resources/images/app-screens/'.$file)));
            $screen->forceFill(['image_path' => $path])->save();

            if (is_string($current) && $current !== '' && $disk->exists($current)) {
                $disk->delete($current);
            }
        }
    }
}
