<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;

/**
 * The files that let /p/… and /offices/… links open the installed app
 * (Android App Links and iOS Universal Links). They are built from
 * `inside.apps`; until the apps are configured they list no app, so no link
 * is claimed by mistake.
 */
final class AppLinksController extends Controller
{
    /** Paths the app opens instead of the browser. */
    private const APP_PATHS = ['/p/*', '/offices/*'];

    public function assetLinks(): JsonResponse
    {
        $package = $this->configured('inside.apps.android_package');
        $fingerprints = $this->list('inside.apps.android_sha256_fingerprints');
        if ($package === null || $fingerprints === []) {
            return $this->json([]);
        }

        return $this->json([[
            'relation' => ['delegate_permission/common.handle_all_urls'],
            'target' => ['namespace' => 'android_app', 'package_name' => $package, 'sha256_cert_fingerprints' => $fingerprints],
        ]]);
    }

    public function appleAppSiteAssociation(): JsonResponse
    {
        $appIds = $this->list('inside.apps.ios_app_ids');

        return $this->json(['applinks' => [
            'apps' => [],
            'details' => array_map(fn (string $appId): array => ['appIDs' => [$appId], 'paths' => self::APP_PATHS], $appIds),
        ]]);
    }

    /** @param array<mixed> $payload */
    private function json(array $payload): JsonResponse
    {
        return response()->json($payload, 200, ['Cache-Control' => 'public, max-age=3600'], JSON_UNESCAPED_SLASHES);
    }

    private function configured(string $key): ?string
    {
        $value = config($key);

        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }

    /** @return list<string> */
    private function list(string $key): array
    {
        $value = $this->configured($key);

        return $value === null ? [] : array_values(array_filter(array_map('trim', explode(',', $value)), fn (string $item): bool => $item !== ''));
    }
}
