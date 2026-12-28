<?php

namespace Modules\Subscriptions\Http\Controllers\Api\V1;

use App\Shared\Contracts\AuditRecorder;
use App\Shared\Http\ApiResponse;
use App\Shared\Http\PageSize;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Identity\Infrastructure\Persistence\Models\StaffUser;
use Modules\Subscriptions\Domain\Exceptions\SubscriptionException;
use Modules\Subscriptions\Http\Requests\PackageRequest;
use Modules\Subscriptions\Http\Requests\PackageVersionRequest;
use Modules\Subscriptions\Http\Resources\PackageResource;
use Modules\Subscriptions\Http\Resources\PackageVersionResource;
use Modules\Subscriptions\Infrastructure\Persistence\Models\SubscriptionPackage;
use Modules\Subscriptions\Infrastructure\Persistence\Models\SubscriptionPackageVersion;

/**
 * FR-ADM-05 package administration. Conditions are edited by publishing a new
 * version, never by mutating a published one, so an active subscription keeps
 * the terms it snapshotted. Deactivating a package blocks new subscriptions
 * only (AC-3).
 */
final class PackageController extends Controller
{
    public function __construct(private AuditRecorder $audit) {}

    public function index(Request $request): JsonResponse
    {
        $packages = SubscriptionPackage::query()
            ->with(['versions' => fn ($query) => $query->orderByDesc('version_number')])
            ->orderBy('display_order')
            ->paginate(PageSize::from($request, 25));

        return ApiResponse::success($request, ['items' => PackageResource::collection($packages)->toResponse($request)->getData(true)]);
    }

    public function store(PackageRequest $request): JsonResponse
    {
        $staff = $this->staff($request);
        $data = $request->validated();

        try {
            $package = SubscriptionPackage::query()->create($data + ['created_by' => $staff->id]);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['code' => 'A package with this code already exists.']);
        }

        $this->audit->record('subscription_package.created', $staff, 'subscription_package', (string) $package->id, ['code' => $package->code]);

        return ApiResponse::success($request, ['package' => (new PackageResource($package))->resolve($request)], 201);
    }

    /** Renaming or reordering a package, or deactivating it (AC-3). */
    /** The package edit screen: the package and every version, newest first. */
    public function show(Request $request, SubscriptionPackage $package): JsonResponse
    {
        $package->load(['versions' => fn ($query) => $query->orderByDesc('version_number')]);

        return ApiResponse::success($request, ['package' => (new PackageResource($package))->resolve($request)]);
    }

    public function update(PackageRequest $request, SubscriptionPackage $package): JsonResponse
    {
        $staff = $this->staff($request);
        $before = $package->only(['name_ar', 'name_en', 'is_active', 'display_order']);
        $package->update($request->validated());
        $this->audit->record('subscription_package.updated', $staff, 'subscription_package', (string) $package->id, [], $before, $package->only(['name_ar', 'name_en', 'is_active', 'display_order']));

        return ApiResponse::success($request, ['package' => (new PackageResource($package->refresh()))->resolve($request)]);
    }

    /** Draft a new version carrying the next set of commercial conditions. */
    public function storeVersion(PackageVersionRequest $request, SubscriptionPackage $package): JsonResponse
    {
        $staff = $this->staff($request);
        $data = $request->validated();

        try {
            $version = DB::transaction(function () use ($package, $data, $staff): SubscriptionPackageVersion {
                // Lock the package so two concurrent drafts cannot claim the
                // same version number.
                $locked = SubscriptionPackage::query()->whereKey($package->getKey())->lockForUpdate()->firstOrFail();
                $nextNumber = (int) SubscriptionPackageVersion::query()->where('package_id', $locked->id)->max('version_number') + 1;

                $version = new SubscriptionPackageVersion;
                $version->forceFill($data + [
                    'package_id' => $locked->id,
                    'version_number' => $nextNumber,
                    'status' => SubscriptionPackageVersion::STATUS_DRAFT,
                    'created_by' => $staff->id,
                ]);
                $version->save();

                return $version;
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['version_number' => 'A concurrent draft took that version number. Retry the request.']);
        }

        $this->audit->record('subscription_package_version.drafted', $staff, 'subscription_package_version', (string) $version->id, ['package_id' => $package->id, 'version_number' => $version->version_number]);

        return ApiResponse::success($request, ['package_version' => (new PackageVersionResource($version))->resolve($request)], 201);
    }

    /** A draft version may still be corrected; a published one may not. */
    public function updateVersion(PackageVersionRequest $request, SubscriptionPackageVersion $version): JsonResponse
    {
        $staff = $this->staff($request);

        $changes = $request->validated();
        $before = [];
        $updated = DB::transaction(function () use ($version, $changes, &$before): SubscriptionPackageVersion {
            $locked = SubscriptionPackageVersion::query()->whereKey($version->getKey())->lockForUpdate()->firstOrFail();
            if ($locked->status !== SubscriptionPackageVersion::STATUS_DRAFT) {
                throw SubscriptionException::packageVersionNotDraft();
            }
            $before = $locked->only(array_keys($changes));
            $locked->forceFill($changes)->save();

            return $locked;
        });

        $this->audit->record('subscription_package_version.updated', $staff, 'subscription_package_version', (string) $updated->id,
            ['version_number' => $updated->version_number], $before, $updated->only(array_keys($changes)));

        return ApiResponse::success($request, ['package_version' => (new PackageVersionResource($updated))->resolve($request)]);
    }

    /**
     * Publish a version. Previously published versions are retired rather than
     * edited, so subscriptions already snapshotted keep their conditions.
     */
    public function publishVersion(Request $request, SubscriptionPackageVersion $version): JsonResponse
    {
        $staff = $this->staff($request);

        $retired = [];
        $published = DB::transaction(function () use ($version, &$retired): SubscriptionPackageVersion {
            $locked = SubscriptionPackageVersion::query()->whereKey($version->getKey())->lockForUpdate()->firstOrFail();
            if ($locked->status !== SubscriptionPackageVersion::STATUS_DRAFT) {
                throw SubscriptionException::packageVersionNotDraft();
            }

            $previous = SubscriptionPackageVersion::query()
                ->where('package_id', $locked->package_id)
                ->where('status', SubscriptionPackageVersion::STATUS_PUBLISHED);
            $retired = $previous->clone()->pluck('id')->map(fn (mixed $id): string => (string) $id)->all();
            $previous->update(['status' => SubscriptionPackageVersion::STATUS_RETIRED]);

            $locked->forceFill(['status' => SubscriptionPackageVersion::STATUS_PUBLISHED, 'published_at' => now()])->save();

            return $locked;
        });

        $this->audit->record('subscription_package_version.published', $staff, 'subscription_package_version', (string) $published->id,
            ['version_number' => $published->version_number, 'retired_version_ids' => $retired],
            ['status' => SubscriptionPackageVersion::STATUS_DRAFT, 'published_at' => null],
            ['status' => $published->status, 'published_at' => $published->published_at?->toISOString()]);

        return ApiResponse::success($request, ['package_version' => (new PackageVersionResource($published))->resolve($request)]);
    }

    private function staff(Request $request): StaffUser
    {
        $staff = $request->user('staff');
        abort_unless($staff instanceof StaffUser, 401);

        return $staff;
    }
}
