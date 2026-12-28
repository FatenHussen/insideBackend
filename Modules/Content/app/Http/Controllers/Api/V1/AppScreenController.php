<?php

namespace Modules\Content\Http\Controllers\Api\V1;

use App\Shared\Contracts\AuditRecorder;
use App\Shared\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\Content\Http\Requests\AppScreenImageRequest;
use Modules\Content\Http\Requests\AppScreenRequest;
use Modules\Content\Http\Resources\AppScreenResource;
use Modules\Content\Http\Resources\PublicAppScreenResource;
use Modules\Content\Infrastructure\Persistence\Models\AppScreen;
use Modules\Identity\Infrastructure\Persistence\Models\StaffUser;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * Splash and welcome screens: the dashboard edits copy and background
 * images, and the app reads them before sign-in.
 */
final class AppScreenController extends Controller
{
    public function __construct(private AuditRecorder $audit) {}

    public function publicIndex(Request $request): JsonResponse
    {
        AppScreen::ensure();
        $screens = AppScreen::query()->whereIn('key', AppScreen::KEYS)->orderBy('key')->get()
            ->mapWithKeys(fn (AppScreen $screen): array => [
                $screen->key => (new PublicAppScreenResource($screen))->resolve($request),
            ]);

        return ApiResponse::success($request, ['screens' => $screens, 'support' => $this->support()]);
    }

    /**
     * The INSIDE support numbers for the help entry shown before sign-in.
     * Unset or blank numbers stay null and are never invented.
     *
     * @return array{phone: string|null, whatsapp: string|null, whatsapp_url: string|null}
     */
    private function support(): array
    {
        $phone = config('inside.contact.phone');
        $whatsapp = config('inside.contact.whatsapp');
        $phone = is_string($phone) && trim($phone) !== '' ? trim($phone) : null;
        $whatsapp = is_string($whatsapp) && trim($whatsapp) !== '' ? trim($whatsapp) : null;
        $digits = $whatsapp === null ? '' : (string) preg_replace('/\D+/', '', $whatsapp);

        return [
            'phone' => $phone,
            'whatsapp' => $whatsapp,
            'whatsapp_url' => $digits === '' ? null : 'https://wa.me/'.$digits,
        ];
    }

    public function publicImage(string $screen): StreamedResponse
    {
        return $this->image(AppScreen::findByKey($screen));
    }

    public function adminIndex(Request $request): JsonResponse
    {
        AppScreen::ensure();
        $screens = AppScreen::query()->whereIn('key', AppScreen::KEYS)->orderBy('key')->get();

        return ApiResponse::success($request, [
            'items' => AppScreenResource::collection($screens)->resolve($request),
        ]);
    }

    public function show(Request $request, string $screen): JsonResponse
    {
        return ApiResponse::success($request, [
            'screen' => (new AppScreenResource(AppScreen::findByKey($screen)))->resolve($request),
        ]);
    }

    public function adminImage(string $screen): StreamedResponse
    {
        return $this->image(AppScreen::findByKey($screen));
    }

    public function update(AppScreenRequest $request, string $screen): JsonResponse
    {
        $staff = $this->staff($request);
        $data = $request->validated();

        $updated = DB::transaction(function () use ($staff, $screen, $data): AppScreen {
            AppScreen::ensure();
            $locked = AppScreen::query()->where('key', $screen)->lockForUpdate()->firstOrFail();
            $before = $locked->auditSnapshot();
            $locked->forceFill(array_intersect_key($data, array_flip($locked->editableFields())) + [
                'updated_by' => $staff->id,
            ])->save();
            $this->audit->record('app_screen.updated', $staff, 'app_screen', $locked->id, [], $before, $locked->auditSnapshot());

            return $locked;
        });

        return ApiResponse::success($request, ['screen' => (new AppScreenResource($updated))->resolve($request)]);
    }

    public function replaceImage(AppScreenImageRequest $request, string $screen): JsonResponse
    {
        $staff = $this->staff($request);
        $path = $this->storeImage($request->file('image'));

        try {
            [$updated, $previousPath] = DB::transaction(function () use ($staff, $screen, $path): array {
                AppScreen::ensure();
                $locked = AppScreen::query()->where('key', $screen)->lockForUpdate()->firstOrFail();
                $previousPath = $locked->image_path;
                $locked->forceFill(['image_path' => $path, 'updated_by' => $staff->id])->save();
                $this->audit->record('app_screen.image_replaced', $staff, 'app_screen', $locked->id, [],
                    ['image_path' => $previousPath], ['image_path' => $path]);

                return [$locked, $previousPath];
            });
        } catch (Throwable $exception) {
            Storage::disk(AppScreen::DISK)->delete($path);

            throw $exception;
        }

        if (is_string($previousPath) && $previousPath !== '') {
            Storage::disk(AppScreen::DISK)->delete($previousPath);
        }

        return ApiResponse::success($request, ['screen' => (new AppScreenResource($updated))->resolve($request)]);
    }

    private function storeImage(mixed $file): string
    {
        if (! $file instanceof UploadedFile) {
            throw new RuntimeException('A validated app screen image is required.');
        }

        $path = $file->store(AppScreen::DIRECTORY, AppScreen::DISK);

        if (! is_string($path)) {
            throw new RuntimeException('The app screen image could not be stored.');
        }

        return $path;
    }

    private function image(AppScreen $screen): StreamedResponse
    {
        abort_unless(is_string($screen->image_path) && $screen->image_path !== '', 404);
        abort_unless(Storage::disk(AppScreen::DISK)->exists($screen->image_path), 404);

        return Storage::disk(AppScreen::DISK)->response($screen->image_path, headers: ['X-Content-Type-Options' => 'nosniff']);
    }

    private function staff(Request $request): StaffUser
    {
        $staff = $request->user('staff');
        abort_unless($staff instanceof StaffUser, 401);

        return $staff;
    }
}
