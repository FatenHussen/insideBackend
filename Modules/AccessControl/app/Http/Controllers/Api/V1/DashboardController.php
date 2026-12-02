<?php

namespace Modules\AccessControl\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Shared\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\AccessControl\Application\Services\DashboardCapabilities;
use Modules\AccessControl\Application\Services\DashboardSummary;
use Modules\Identity\Infrastructure\Persistence\Models\StaffUser;

/**
 * The shared staff dashboard entry point. Every role signs in to the same
 * dashboard; these endpoints describe what the authenticated staff member may
 * see so the client renders one application per granted permission set.
 */
final class DashboardController extends Controller
{
    public function __construct(
        private DashboardCapabilities $capabilities,
        private DashboardSummary $summary,
    ) {}

    /**
     * Navigation and action contract for the signed-in staff member. Requires
     * only an authenticated, MFA-complete staff session: it discloses the
     * actor's own authority and no business data.
     */
    public function capabilities(Request $request): JsonResponse
    {
        return $this->respond($request, $this->capabilities->for($this->actor($request)));
    }

    /**
     * Overview counters. Each metric is computed only when the actor holds the
     * permission that governs reading the underlying records, so an actor
     * without a grant receives no counter rather than a zero.
     */
    public function overview(Request $request): JsonResponse
    {
        return $this->respond($request, ['metrics' => $this->summary->for($this->actor($request))]);
    }

    /** @param array<string, mixed> $data */
    private function respond(Request $request, array $data): JsonResponse
    {
        return ApiResponse::success($request, $data)->header('Cache-Control', 'no-store');
    }

    private function actor(Request $request): StaffUser
    {
        $actor = $request->user('staff');

        if (! $actor instanceof StaffUser) {
            abort(401);
        }

        return $actor;
    }
}
