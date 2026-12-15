<?php

namespace Modules\Services\Http\Controllers\Api\V1;

use App\Shared\Contracts\AuditRecorder;
use App\Shared\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Modules\Identity\Infrastructure\Persistence\Models\StaffUser;
use Modules\Services\Domain\Exceptions\ServiceRequestException;
use Modules\Services\Http\Requests\ServiceTypeRequest;
use Modules\Services\Http\Resources\ServiceTypeResource;
use Modules\Services\Infrastructure\Persistence\Models\ServiceRequest;
use Modules\Services\Infrastructure\Persistence\Models\ServiceType;

/**
 * The managed catalog of value-added services (FR-SRV-01, PRD 2.5). Customers
 * read active entries; the administrator maintains them. No payment endpoint
 * exists: BR-28 collects services outside the application.
 */
final class ServiceTypeController extends Controller
{
    private const AUDITED_FIELDS = [
        'code', 'name_ar', 'name_en', 'description_ar', 'description_en',
        'price_amount', 'price_currency', 'is_active', 'display_order',
    ];

    public function __construct(private AuditRecorder $audit) {}

    public function mobileIndex(Request $request): JsonResponse
    {
        return $this->activeTypes($request);
    }

    /** The same active catalog for a visitor who has not signed in. */
    public function publicIndex(Request $request): JsonResponse
    {
        return $this->activeTypes($request);
    }

    public function adminIndex(Request $request): JsonResponse
    {
        $types = ServiceType::query()->orderBy('display_order')->orderBy('id')->get();

        return ApiResponse::success($request, ['items' => ServiceTypeResource::collection($types)->resolve($request)]);
    }

    public function store(ServiceTypeRequest $request): JsonResponse
    {
        $staff = $this->staff($request);
        $serviceType = ServiceType::query()->create($this->normalizedPrice($request->validated()));
        $this->audit->record('service_type.created', $staff, 'service_type', $serviceType->id, [], [], $serviceType->only(self::AUDITED_FIELDS));

        return ApiResponse::success($request, ['service_type' => (new ServiceTypeResource($serviceType->refresh()))->resolve($request)], 201);
    }

    public function update(ServiceTypeRequest $request, ServiceType $serviceType): JsonResponse
    {
        $staff = $this->staff($request);
        $before = $serviceType->only(self::AUDITED_FIELDS);
        $serviceType->update($this->normalizedPrice($request->validated()));
        $this->audit->record('service_type.updated', $staff, 'service_type', $serviceType->id, [], $before, $serviceType->only(self::AUDITED_FIELDS));

        return ApiResponse::success($request, ['service_type' => (new ServiceTypeResource($serviceType->refresh()))->resolve($request)]);
    }

    /** A type that has requests keeps its history; it can only be deactivated. */
    public function destroy(Request $request, ServiceType $serviceType): JsonResponse
    {
        $staff = $this->staff($request);

        DB::transaction(function () use ($staff, $serviceType): void {
            $locked = ServiceType::query()->whereKey($serviceType->id)->lockForUpdate()->firstOrFail();

            if (ServiceRequest::query()->where('service_type_id', $locked->id)->exists()) {
                throw ServiceRequestException::serviceTypeInUse();
            }

            $before = $locked->only(self::AUDITED_FIELDS);
            $locked->delete();
            $this->audit->record('service_type.deleted', $staff, 'service_type', $locked->id, [], $before);
        });

        return ApiResponse::success($request, ['deleted' => true]);
    }

    private function activeTypes(Request $request): JsonResponse
    {
        $types = ServiceType::query()->where('is_active', true)->orderBy('display_order')->orderBy('id')->get();

        return ApiResponse::success($request, ['items' => ServiceTypeResource::collection($types)->resolve($request)]);
    }

    /**
     * Clearing the amount clears the currency too, so a stale currency never
     * remains behind a hidden price.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function normalizedPrice(array $data): array
    {
        if (array_key_exists('price_amount', $data) && $data['price_amount'] === null) {
            $data['price_currency'] = null;
        }

        if (array_key_exists('price_currency', $data) && $data['price_currency'] === null) {
            $data['price_amount'] = null;
        }

        return $data;
    }

    private function staff(Request $request): StaffUser
    {
        $staff = $request->user('staff');
        abort_unless($staff instanceof StaffUser, 401);

        return $staff;
    }
}
