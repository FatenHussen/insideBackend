<?php

namespace Modules\Investments\Http\Controllers\Api\V1;

use App\Shared\Http\ApiResponse;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\Investments\Http\Resources\ProjectResource;
use Modules\Investments\Infrastructure\Persistence\Models\Project;
use Modules\Investments\Infrastructure\Persistence\Models\ProjectFavorite;

/**
 * The heart on the project screen (1:4613) and the saved projects list.
 * Saving and removing are idempotent. Only a publicly visible project can be
 * saved; a saved project that later stops being public stays in the list as
 * `unavailable` with its name and reference, so the customer can remove it.
 */
final class ProjectFavoriteController extends Controller
{
    use ResolvesInvestmentActors;

    public function index(Request $request): JsonResponse
    {
        $customer = $this->customer($request);
        $request->validate(['page' => ['sometimes', 'integer', 'min:1']]);
        $page = ProjectFavorite::query()->where('user_id', $customer->id)->orderByDesc('favorited_at')->orderBy('id')->paginate(20);
        $visible = Project::query()->publiclyVisible()->whereIn('id', $page->getCollection()->pluck('project_id'))->get()->keyBy('id');
        $missing = Project::query()->withTrashed()->whereIn('id', $page->getCollection()->pluck('project_id'))->whereNotIn('id', $visible->keys())->get()->keyBy('id');

        return ApiResponse::success($request, [
            'items' => $page->getCollection()->map(function (ProjectFavorite $favorite) use ($visible, $missing, $request): array {
                $project = $visible->get($favorite->project_id);
                if ($project instanceof Project) {
                    return ['availability' => 'available', 'favorited_at' => $favorite->favorited_at->toISOString()]
                        + ProjectResource::for($project, ProjectResource::AUDIENCE_PUBLIC)->resolve($request);
                }
                $gone = $missing->get($favorite->project_id);

                return [
                    'availability' => 'unavailable',
                    'favorited_at' => $favorite->favorited_at->toISOString(),
                    'id' => $favorite->project_id,
                    'reference' => $gone?->reference,
                    'name' => $gone?->name,
                    'is_favorite' => true,
                ];
            })->values()->all(),
            'pagination' => $this->pagination($page),
        ]);
    }

    /** 201 when newly saved, 200 when it was already saved. */
    public function store(Request $request, string $project): JsonResponse
    {
        $customer = $this->customer($request);
        $record = Project::query()->publiclyVisible()->find($project);
        abort_if($record === null, 404);

        try {
            $favorite = ProjectFavorite::query()->firstOrCreate(['user_id' => $customer->id, 'project_id' => $record->id], ['favorited_at' => now()]);
        } catch (UniqueConstraintViolationException) {
            return ApiResponse::success($request, ['favorited' => true]);
        }

        return ApiResponse::success($request, ['favorited' => true], $favorite->wasRecentlyCreated ? 201 : 200);
    }

    public function destroy(Request $request, string $project): JsonResponse
    {
        $customer = $this->customer($request);
        ProjectFavorite::query()->where('user_id', $customer->id)->where('project_id', $project)->delete();

        return ApiResponse::success($request, ['favorited' => false]);
    }
}
