<?php

namespace Modules\Content\Http\Controllers\Api\V1;

use App\Shared\Contracts\AuditRecorder;
use App\Shared\Http\ApiResponse;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Modules\Content\Http\Requests\BannerImageRequest;
use Modules\Content\Http\Requests\BannerRequest;
use Modules\Content\Http\Resources\BannerResource;
use Modules\Content\Http\Resources\PublicBannerResource;
use Modules\Content\Infrastructure\Persistence\Models\Banner;
use Modules\Identity\Infrastructure\Persistence\Models\StaffUser;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * FR-ADM-15 AC-1 banners: dashboard management and the public read the app
 * renders. The legacy behaviour is unavailable, so parity with the existing
 * application is unverified (GAP-013).
 */
final class BannerController extends Controller
{
    public function __construct(private AuditRecorder $audit) {}

    /** Only active banners inside their display period, in display order. */
    public function publicIndex(Request $request): JsonResponse
    {
        $filters = $request->validate(['placement' => ['sometimes', 'string', Rule::in(Banner::PLACEMENTS)]]);
        $query = Banner::query()->inStatus('live');

        if (isset($filters['placement'])) {
            $query->where('placement', $filters['placement']);
        }

        $banners = $query->orderBy('placement')->orderBy('display_order')->orderBy('starts_at')->orderBy('id')->limit(50)->get();

        return ApiResponse::success($request, ['items' => PublicBannerResource::collection($banners)->resolve($request)]);
    }

    public function publicImage(Banner $banner): StreamedResponse
    {
        abort_unless($banner->status() === 'live', 404);

        return $this->image($banner);
    }

    public function adminImage(Banner $banner): StreamedResponse
    {
        return $this->image($banner);
    }

    public function adminIndex(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'placement' => ['sometimes', 'string', Rule::in(Banner::PLACEMENTS)],
            'status' => ['sometimes', 'string', Rule::in(Banner::STATUSES)],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ]);
        $query = Banner::query()->orderBy('placement')->orderBy('display_order')->orderByDesc('starts_at')->orderBy('id');

        if (isset($filters['placement'])) {
            $query->where('placement', $filters['placement']);
        }

        if (isset($filters['status'])) {
            $query->inStatus($filters['status']);
        }

        $page = $query->paginate((int) ($filters['per_page'] ?? 20));

        return ApiResponse::success($request, [
            'items' => BannerResource::collection($page->items())->resolve($request),
            'pagination' => ['current_page' => $page->currentPage(), 'per_page' => $page->perPage(),
                'total' => $page->total(), 'last_page' => $page->lastPage()],
        ]);
    }

    public function show(Request $request, Banner $banner): JsonResponse
    {
        return ApiResponse::success($request, ['banner' => (new BannerResource($banner))->resolve($request)]);
    }

    public function store(BannerRequest $request): JsonResponse
    {
        $staff = $this->staff($request);
        $data = $request->validated();
        $path = $this->storeImage($request->file('image'));

        try {
            $banner = DB::transaction(function () use ($staff, $data, $path): Banner {
                $banner = new Banner;
                $banner->forceFill($this->attributes($data) + [
                    'image_path' => $path,
                    'link_type' => Banner::LINK_NONE,
                    'created_by' => $staff->id,
                ])->save();
                $this->audit->record('banner.created', $staff, 'banner', $banner->id, [], [], $banner->auditSnapshot());

                return $banner;
            });
        } catch (Throwable $exception) {
            Storage::disk(Banner::DISK)->delete($path);

            throw $exception;
        }

        return ApiResponse::success($request, ['banner' => (new BannerResource($banner->refresh()))->resolve($request)], 201);
    }

    public function update(BannerRequest $request, Banner $banner): JsonResponse
    {
        $staff = $this->staff($request);
        $data = $request->validated();

        $updated = DB::transaction(function () use ($staff, $banner, $data): Banner {
            $locked = Banner::query()->whereKey($banner->id)->lockForUpdate()->firstOrFail();
            $before = $locked->auditSnapshot();
            $locked->forceFill($this->attributes($data) + ['updated_by' => $staff->id])->save();
            $this->audit->record('banner.updated', $staff, 'banner', $locked->id, [], $before, $locked->auditSnapshot());

            return $locked;
        });

        return ApiResponse::success($request, ['banner' => (new BannerResource($updated))->resolve($request)]);
    }

    public function replaceImage(BannerImageRequest $request, Banner $banner): JsonResponse
    {
        $staff = $this->staff($request);
        $path = $this->storeImage($request->file('image'));

        try {
            [$updated, $previousPath] = DB::transaction(function () use ($staff, $banner, $path): array {
                $locked = Banner::query()->whereKey($banner->id)->lockForUpdate()->firstOrFail();
                $previousPath = $locked->image_path;
                $locked->forceFill(['image_path' => $path, 'updated_by' => $staff->id])->save();
                $this->audit->record('banner.image_replaced', $staff, 'banner', $locked->id, [],
                    ['image_path' => $previousPath], ['image_path' => $path]);

                return [$locked, $previousPath];
            });
        } catch (Throwable $exception) {
            Storage::disk(Banner::DISK)->delete($path);

            throw $exception;
        }

        Storage::disk(Banner::DISK)->delete($previousPath);

        return ApiResponse::success($request, ['banner' => (new BannerResource($updated))->resolve($request)]);
    }

    public function destroy(Request $request, Banner $banner): JsonResponse
    {
        $staff = $this->staff($request);

        $path = DB::transaction(function () use ($staff, $banner): string {
            $locked = Banner::query()->whereKey($banner->id)->lockForUpdate()->firstOrFail();
            $before = $locked->auditSnapshot();
            $locked->delete();
            $this->audit->record('banner.deleted', $staff, 'banner', $locked->id, [], $before);

            return $locked->image_path;
        });
        Storage::disk(Banner::DISK)->delete($path);

        return ApiResponse::success($request, ['deleted' => true]);
    }

    /**
     * Maps validated input onto columns. When `link_type` is present the
     * whole link is rewritten, clearing the fields the new type does not use.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function attributes(array $data): array
    {
        $attributes = array_intersect_key($data, array_flip([
            'title_ar', 'title_en', 'subtitle_ar', 'subtitle_en', 'cta_label_ar', 'cta_label_en', 'placement', 'is_active', 'display_order',
        ]));

        foreach (['starts_at', 'ends_at'] as $column) {
            if (isset($data[$column]) && is_string($data[$column])) {
                $attributes[$column] = CarbonImmutable::parse($data[$column]);
            }
        }

        if (isset($data['link_type']) && is_string($data['link_type'])) {
            $type = $data['link_type'];
            $attributes['link_type'] = $type;
            $attributes['link_screen'] = $type === Banner::LINK_INTERNAL ? ($data['link_screen'] ?? null) : null;
            $attributes['link_target_id'] = $type === Banner::LINK_INTERNAL ? ($data['link_target_id'] ?? null) : null;
            $attributes['link_url'] = $type === Banner::LINK_EXTERNAL ? ($data['link_url'] ?? null) : null;
        }

        return $attributes;
    }

    private function storeImage(mixed $file): string
    {
        if (! $file instanceof UploadedFile) {
            throw new RuntimeException('A validated banner image is required.');
        }

        $path = $file->store(Banner::DIRECTORY, Banner::DISK);

        if (! is_string($path)) {
            throw new RuntimeException('The banner image could not be stored.');
        }

        return $path;
    }

    private function image(Banner $banner): StreamedResponse
    {
        abort_unless(Storage::disk(Banner::DISK)->exists($banner->image_path), 404);

        return Storage::disk(Banner::DISK)->response($banner->image_path, headers: ['X-Content-Type-Options' => 'nosniff']);
    }

    private function staff(Request $request): StaffUser
    {
        $staff = $request->user('staff');
        abort_unless($staff instanceof StaffUser, 401);

        return $staff;
    }
}
