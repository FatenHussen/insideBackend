<?php

namespace Modules\Investments\Http\Controllers\Api\V1;

use App\Shared\Http\ApiResponse;
use App\Shared\Http\PageSize;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;
use Modules\Investments\Application\Services\ProgressUpdates;
use Modules\Investments\Application\Services\ProjectPublishing;
use Modules\Investments\Domain\Exceptions\InvestmentException;
use Modules\Investments\Http\Requests\ProgressUpdateRequest;
use Modules\Investments\Http\Requests\ProjectRequest;
use Modules\Investments\Http\Resources\ProjectResource;
use Modules\Investments\Infrastructure\Persistence\Models\Project;
use Modules\Investments\Infrastructure\Persistence\Models\ProjectMedia;
use Modules\Investments\Infrastructure\Persistence\Models\ProjectUnit;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * FR-ADM-14: staff read every project (investments.view) and, with
 * investments.publish_inside, write and publish projects as INSIDE (UC-33 a1
 * applied to projects). Publishing as INSIDE is an audited staff action; it
 * never approves a developer's project.
 */
final class StaffProjectController extends Controller
{
    use ResolvesInvestmentActors;

    public function __construct(private ProjectPublishing $projects) {}

    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'status' => ['sometimes', Rule::in([Project::STATUS_DRAFT, Project::STATUS_PENDING_REVIEW, Project::STATUS_PUBLISHED, Project::STATUS_REJECTED, Project::STATUS_CHANGES_REQUESTED])],
            'publisher_type' => ['sometimes', Rule::in([Project::PUBLISHER_DEVELOPER, Project::PUBLISHER_INSIDE])],
            'page' => ['sometimes', 'integer', 'min:1'],
        ]);
        $page = Project::query()
            ->when(isset($filters['status']), fn ($query) => $query->where('status', $filters['status']))
            ->when(isset($filters['publisher_type']), fn ($query) => $query->where('publisher_type', $filters['publisher_type']))
            ->latest('updated_at')->orderBy('id')->paginate(PageSize::from($request, 20));

        return ApiResponse::success($request, [
            'items' => $page->getCollection()->map(fn (Project $project): array => ProjectResource::for($project, ProjectResource::AUDIENCE_STAFF)->resolve($request))->values()->all(),
            'pagination' => $this->pagination($page),
        ]);
    }

    public function show(Request $request, Project $project): JsonResponse
    {
        return $this->respond($request, $project);
    }

    public function media(Project $project, string $media): StreamedResponse
    {
        $file = ProjectMedia::query()->where('project_id', $project->id)->whereKey($media)->firstOrFail();

        return $this->streamFile($file->disk, $file->path, 'private, no-store', $file->original_name);
    }

    public function store(ProjectRequest $request): JsonResponse
    {
        $project = $this->projects->createDraft($request->validated(), Project::PUBLISHER_INSIDE, null, $this->staff($request));

        return $this->respond($request, $project->refresh(), 201);
    }

    public function update(ProjectRequest $request, Project $project): JsonResponse
    {
        $this->assertInside($project);

        return $this->respond($request, $this->projects->updateDraft($project, $request->validated(), $this->staff($request))->refresh());
    }

    public function addMedia(Request $request, Project $project): JsonResponse
    {
        $this->assertInside($project);
        $data = $request->validate([
            'kind' => ['required', Rule::in(ProjectMedia::PROJECT_KINDS)],
            'file' => ['required', 'file', 'max:10240', $request->input('kind') === ProjectMedia::KIND_PLAN ? 'mimes:jpg,jpeg,png,webp,pdf' : 'mimes:jpg,jpeg,png,webp'],
        ]);
        $media = $this->projects->addMedia($project, $data['kind'], $request->file('file'), $this->staff($request));

        return ApiResponse::success($request, ['media' => [
            'id' => $media->id,
            'kind' => $media->kind,
            'mime_type' => $media->mime_type,
            'url' => route('api.v1.admin.investments.projects.media.show', ['project' => $project->id, 'media' => $media->id]),
        ]], 201);
    }

    public function removeMedia(Request $request, Project $project, string $media): JsonResponse
    {
        $this->assertInside($project);
        $this->projects->removeMedia($project, $media, $this->staff($request));

        return ApiResponse::success($request, ['removed' => true]);
    }

    /** Keeps an INSIDE project's unit availability current, before or after publication. */
    public function updateUnit(Request $request, Project $project, string $unit): JsonResponse
    {
        $this->assertInside($project);
        $data = $request->validate(['availability' => ['required', Rule::in(ProjectUnit::AVAILABILITIES)]]);
        $this->projects->setUnitAvailability($project, $unit, $data['availability'], $this->staff($request));

        return $this->respond($request, $project->refresh());
    }

    /** FR-ADM-14: progress of a published INSIDE project, posted by the team without a review step. */
    public function storeProgressUpdate(ProgressUpdateRequest $request, Project $project, ProgressUpdates $progress): JsonResponse
    {
        $this->assertInside($project);
        $data = $request->validated();
        $files = $request->file('images', []);
        $images = array_values(is_array($files) ? $files : [$files]);

        $progress->publishAsInside($project, $this->staff($request), (int) $data['percentage'], $data['note'],
            (bool) ($data['confirm_decrease'] ?? false), $data['decrease_reason'] ?? null, $images);

        return $this->respond($request, $project->refresh(), 201);
    }

    public function publish(Request $request, Project $project): JsonResponse
    {
        return $this->respond($request, $this->projects->publishAsInside($project, $this->staff($request))->refresh());
    }

    private function assertInside(Project $project): void
    {
        if ($project->publisher_type !== Project::PUBLISHER_INSIDE) {
            throw InvestmentException::notPublishableAsInside();
        }
    }

    private function respond(Request $request, Project $project, int $status = 200): JsonResponse
    {
        return ApiResponse::success($request, ['project' => ProjectResource::for($project, ProjectResource::AUDIENCE_STAFF)->resolve($request)], $status);
    }
}
