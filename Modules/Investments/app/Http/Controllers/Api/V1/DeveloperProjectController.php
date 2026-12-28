<?php

namespace Modules\Investments\Http\Controllers\Api\V1;

use App\Shared\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;
use Modules\Investments\Application\Services\InvestmentViewCounter;
use Modules\Investments\Application\Services\ProgressUpdates;
use Modules\Investments\Application\Services\ProjectPublishing;
use Modules\Investments\Http\Requests\ProgressUpdateRequest;
use Modules\Investments\Http\Requests\ProjectRequest;
use Modules\Investments\Http\Resources\ProjectResource;
use Modules\Investments\Infrastructure\Persistence\Models\InvestmentView;
use Modules\Investments\Infrastructure\Persistence\Models\Project;
use Modules\Investments\Infrastructure\Persistence\Models\ProjectMedia;
use Modules\Investments\Infrastructure\Persistence\Models\ProjectUnit;
use Modules\Organizations\Infrastructure\Persistence\Models\Organization;
use Modules\Organizations\Infrastructure\Persistence\Models\OrganizationCapability;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * FR-INV-02 / FR-INV-03, UC-31 / UC-32: a developer with an active
 * `property_developer` capability manages its projects and progress updates.
 * Every action is scoped to the developer's organization; another developer's
 * project is indistinguishable from a missing one.
 */
final class DeveloperProjectController extends Controller
{
    use ResolvesInvestmentActors;

    public function __construct(
        private ProjectPublishing $projects,
        private ProgressUpdates $progress,
        private InvestmentViewCounter $views,
    ) {}

    /**
     * «مشاريعي» with its status tabs, plus the account-screen figures in
     * `summary`: the project count per status («2 منشور», «1 قيد المراجعة»)
     * and the public detail views of all the developer's projects («860
     * مشاهدة»).
     */
    public function index(Request $request): JsonResponse
    {
        $organization = $this->developer($request);
        $filters = $request->validate(['status' => ['sometimes', Rule::in([Project::STATUS_DRAFT, Project::STATUS_PENDING_REVIEW, Project::STATUS_PUBLISHED, Project::STATUS_REJECTED, Project::STATUS_CHANGES_REQUESTED])], 'page' => ['sometimes', 'integer', 'min:1']]);
        $page = Project::query()->where('developer_organization_id', $organization->id)
            ->when(isset($filters['status']), fn ($query) => $query->where('status', $filters['status']))
            ->latest('updated_at')->orderBy('id')->paginate(20);

        return ApiResponse::success($request, [
            'items' => $page->getCollection()->map(fn (Project $project): array => ProjectResource::for($project, ProjectResource::AUDIENCE_PUBLISHER)->resolve($request))->values()->all(),
            'pagination' => $this->pagination($page),
            'summary' => $this->summary($organization),
        ]);
    }

    public function store(ProjectRequest $request): JsonResponse
    {
        $organization = $this->developer($request);
        $project = $this->projects->createDraft($request->validated(), Project::PUBLISHER_DEVELOPER, $organization->id, $this->customer($request));

        return $this->respond($request, $project->refresh(), 201);
    }

    public function show(Request $request, string $project): JsonResponse
    {
        return $this->respond($request, $this->owned($request, $project));
    }

    public function update(ProjectRequest $request, string $project): JsonResponse
    {
        $record = $this->owned($request, $project);
        $updated = $this->projects->updateDraft($record, $request->validated(), $this->customer($request));

        return $this->respond($request, $updated->refresh());
    }

    /** UC-31 step 2: one current-state image, render or plan (image or PDF) per call. */
    public function addMedia(Request $request, string $project): JsonResponse
    {
        $record = $this->owned($request, $project);
        $data = $request->validate([
            'kind' => ['required', Rule::in(ProjectMedia::PROJECT_KINDS)],
            'file' => ['required', 'file', 'max:10240', $request->input('kind') === ProjectMedia::KIND_PLAN ? 'mimes:jpg,jpeg,png,webp,pdf' : 'mimes:jpg,jpeg,png,webp'],
        ]);

        $media = $this->projects->addMedia($record, $data['kind'], $request->file('file'), $this->customer($request));

        return ApiResponse::success($request, ['media' => [
            'id' => $media->id,
            'kind' => $media->kind,
            'mime_type' => $media->mime_type,
            'url' => route('api.v1.mobile.investments.developer.projects.media.show', ['project' => $record->id, 'media' => $media->id]),
        ]], 201);
    }

    public function media(Request $request, string $project, string $media): StreamedResponse
    {
        $record = $this->owned($request, $project);
        $file = ProjectMedia::query()->where('project_id', $record->id)->whereKey($media)->firstOrFail();

        return $this->streamFile($file->disk, $file->path, 'private, max-age=300', $file->original_name);
    }

    public function removeMedia(Request $request, string $project, string $media): JsonResponse
    {
        $record = $this->owned($request, $project);
        $this->projects->removeMedia($record, $media, $this->customer($request));

        return ApiResponse::success($request, ['removed' => true]);
    }

    /** Screen «مشروع مرفوض» → «حذف»: only a project that is not public (draft, rejected, changes requested). */
    public function destroy(Request $request, string $project): JsonResponse
    {
        $record = $this->owned($request, $project);
        $this->projects->delete($record, $this->customer($request));

        return ApiResponse::success($request, ['deleted' => true]);
    }

    /** UC-31 steps 6-7. */
    public function submit(Request $request, string $project): JsonResponse
    {
        $record = $this->owned($request, $project);

        return $this->respond($request, $this->projects->submit($record, $this->customer($request))->refresh());
    }

    /** Keeps a unit's availability (available / reserved / sold) current, before or after publication. */
    public function updateUnit(Request $request, string $project, string $unit): JsonResponse
    {
        $record = $this->owned($request, $project);
        $data = $request->validate(['availability' => ['required', Rule::in(ProjectUnit::AVAILABILITIES)]]);
        $this->projects->setUnitAvailability($record, $unit, $data['availability'], $this->customer($request));

        return $this->respond($request, $record->refresh());
    }

    /** FR-INV-03 / UC-32. */
    public function storeProgressUpdate(ProgressUpdateRequest $request, string $project): JsonResponse
    {
        $record = $this->owned($request, $project);
        $data = $request->validated();
        $files = $request->file('images', []);
        $images = array_values(is_array($files) ? $files : [$files]);

        $this->progress->submit($record, $this->customer($request), (int) $data['percentage'], $data['note'],
            (bool) ($data['confirm_decrease'] ?? false), $data['decrease_reason'] ?? null, $images);

        return $this->respond($request, $record->refresh(), 201);
    }

    private function respond(Request $request, Project $project, int $status = 200): JsonResponse
    {
        return ApiResponse::success($request, ['project' => ProjectResource::for($project, ProjectResource::AUDIENCE_PUBLISHER)->resolve($request)], $status);
    }

    private function owned(Request $request, string $projectId): Project
    {
        $organization = $this->developer($request);
        $project = Project::query()->where('developer_organization_id', $organization->id)->find($projectId);
        abort_if($project === null, 404);

        return $project;
    }

    /** UC-31 precondition: an activated developer account. */
    private function developer(Request $request): Organization
    {
        return $this->organizationActingAs($request, OrganizationCapability::TYPE_DEVELOPER);
    }

    /** @return array{total: int, by_status: array<string, int>, views_count: int} */
    private function summary(Organization $organization): array
    {
        $counts = Project::query()->where('developer_organization_id', $organization->id)
            ->selectRaw('status, count(*) as aggregate')->groupBy('status')->pluck('aggregate', 'status');
        $byStatus = [];
        foreach ([Project::STATUS_DRAFT, Project::STATUS_PENDING_REVIEW, Project::STATUS_PUBLISHED, Project::STATUS_REJECTED, Project::STATUS_CHANGES_REQUESTED] as $status) {
            $byStatus[$status] = (int) ($counts[$status] ?? 0);
        }
        $ids = Project::query()->where('developer_organization_id', $organization->id)->pluck('id')->map(fn (mixed $id): string => (string) $id)->all();

        return [
            'total' => array_sum($byStatus),
            'by_status' => $byStatus,
            'views_count' => $this->views->totalFor(InvestmentView::SUBJECT_PROJECT, $ids),
        ];
    }
}
