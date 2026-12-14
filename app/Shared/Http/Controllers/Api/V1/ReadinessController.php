<?php

namespace App\Shared\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Shared\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Readiness probe for load balancers and deploy checks (stage 12).
 *
 * Unlike the liveness probe it touches the dependencies a request needs:
 * the database, the cache store and the private and public disks. Each check
 * reports only ok/failed; errors, hosts and credentials are never returned,
 * and a failure is reported to the log. Any failure answers 503 so traffic is
 * held back from an instance that cannot serve.
 */
final class ReadinessController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $checks = [
            'database' => $this->check(fn (): bool => DB::select('select 1 as ok') !== []),
            'cache' => $this->check(function (): bool {
                $key = 'inside:readiness:'.Str::random(12);
                Cache::put($key, 'ok', 10);
                $value = Cache::pull($key);

                return $value === 'ok';
            }),
            'storage_private' => $this->check(fn (): bool => $this->writable('local')),
            'storage_public' => $this->check(fn (): bool => $this->writable('public')),
        ];

        $ready = ! in_array('failed', $checks, true);
        $payload = ['status' => $ready ? 'ready' : 'not_ready', 'checks' => $checks];

        $response = $ready
            ? ApiResponse::success($request, $payload)
            : ApiResponse::error($request, 'NOT_READY', 'A required dependency is unavailable', 503, $payload);

        return $response->header('Cache-Control', 'no-store');
    }

    /** @param callable(): bool $probe */
    private function check(callable $probe): string
    {
        try {
            return $probe() ? 'ok' : 'failed';
        } catch (Throwable $exception) {
            report($exception);

            return 'failed';
        }
    }

    private function writable(string $disk): bool
    {
        $path = '.readiness/'.Str::random(12);
        $storage = Storage::disk($disk);
        $storage->put($path, 'ok');
        $ok = $storage->get($path) === 'ok';
        $storage->delete($path);

        return $ok;
    }
}
