<?php

namespace Modules\Organizations\Http\Controllers\Api\V1;

use App\Shared\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\Identity\Infrastructure\Persistence\Models\StaffUser;
use Modules\Organizations\Application\Services\DocumentRequirementRegistry;
use Modules\Organizations\Infrastructure\Persistence\Models\DocumentRequirement;
use Modules\Organizations\Infrastructure\Persistence\Models\OrganizationCapability;

/**
 * The office verification documents the app asks for (Figma 1:1497, 1:19840), in
 * screen order. Reviewers read the list; only organizations.manage changes
 * it. Not behind the investments gate: every office registration uses it.
 */
final class StaffOfficeRequirementController extends Controller
{
    private const TYPES = [OrganizationCapability::TYPE_OFFICE];

    public function __construct(private DocumentRequirementRegistry $requirements) {}

    public function index(Request $request): JsonResponse
    {
        return ApiResponse::success($request, ['items' => $this->requirements->list(self::TYPES)]);
    }

    public function store(Request $request): JsonResponse
    {
        $staff = $this->staff($request);
        /** @var array{code: string, name_ar: string, name_en: string, is_required?: bool, display_order?: int} $data */
        $data = $request->validate($this->requirements->creationRules(self::TYPES));
        $requirement = $this->requirements->create($staff, ['organization_type' => OrganizationCapability::TYPE_OFFICE] + $data);

        return ApiResponse::success($request, ['requirement' => $this->requirements->payload($requirement)], 201);
    }

    public function update(Request $request, DocumentRequirement $requirement): JsonResponse
    {
        abort_unless($requirement->organization_type === OrganizationCapability::TYPE_OFFICE, 404);
        $staff = $this->staff($request);
        $requirement = $this->requirements->update($staff, $requirement, $request->validate($this->requirements->updateRules()));

        return ApiResponse::success($request, ['requirement' => $this->requirements->payload($requirement)]);
    }

    private function staff(Request $request): StaffUser
    {
        $staff = $request->user('staff');
        abort_unless($staff instanceof StaffUser, 401);

        return $staff;
    }
}
