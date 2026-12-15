<?php

namespace Modules\Investments\Http\Controllers\Api\V1;

use App\Shared\Http\ApiResponse;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;
use Modules\Identity\Infrastructure\Persistence\Models\User;
use Modules\Investments\Application\Services\InvestmentDisclaimer;
use Modules\Investments\Http\Requests\ProjectRequest;
use Modules\Investments\Http\Resources\OpportunityResource;
use Modules\Investments\Http\Resources\ProjectResource;
use Modules\Investments\Infrastructure\Persistence\Models\Interest;
use Modules\Investments\Infrastructure\Persistence\Models\Opportunity;
use Modules\Investments\Infrastructure\Persistence\Models\OpportunityFile;
use Modules\Investments\Infrastructure\Persistence\Models\ProgressUpdate;
use Modules\Investments\Infrastructure\Persistence\Models\Project;
use Modules\Investments\Infrastructure\Persistence\Models\ProjectMedia;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * FR-INV-05 / UC-34 public browse with simple filters. Only published content
 * is readable; drafts, pending items, pending progress updates and
 * review-only documents are indistinguishable from missing ones. Every item
 * carries the disclaimer in force (FR-INV-06).
 */
final class PublicInvestmentController extends Controller
{
    use ResolvesInvestmentActors;

    public function __construct(private InvestmentDisclaimer $disclaimer) {}

    public function disclaimer(Request $request): JsonResponse
    {
        return ApiResponse::success($request, ['disclaimer' => InvestmentDisclaimer::payload($this->disclaimer->current())]);
    }

    /**
     * `q` matches the project name; it is escaped so LIKE wildcards match
     * literally and cannot widen the result set.
     */
    public function projects(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'q' => ['sometimes', 'string', 'min:2', 'max:100'],
            'region_id' => ['sometimes', 'uuid'],
            'neighborhood_id' => ['sometimes', 'uuid'],
            'construction_status' => ['sometimes', Rule::in(Project::CONSTRUCTION_STATUSES)],
            'payment_method' => ['sometimes', Rule::in(Project::PAYMENT_METHODS)],
            'currency' => ['required_with:price_min,price_max', Rule::in(ProjectRequest::CURRENCIES)],
            'price_min' => ['sometimes', 'decimal:0,4', 'min:0'],
            'price_max' => ['sometimes', 'decimal:0,4', 'min:0'],
            'delivery_before' => ['sometimes', 'date_format:Y-m-d'],
            'publisher_type' => ['sometimes', Rule::in([Project::PUBLISHER_DEVELOPER, Project::PUBLISHER_INSIDE])],
            'page' => ['sometimes', 'integer', 'min:1'],
        ]);

        $page = Project::query()->where('status', Project::STATUS_PUBLISHED)
            ->when(isset($filters['q']), fn (Builder $query) => $query->where('name', 'like', '%'.addcslashes((string) $filters['q'], '%_\\').'%'))
            ->when(isset($filters['region_id']), fn (Builder $query) => $query->where('region_id', $filters['region_id']))
            ->when(isset($filters['construction_status']), fn (Builder $query) => $query->where('construction_status', $filters['construction_status']))
            ->when(isset($filters['neighborhood_id']), fn (Builder $query) => $query->where('neighborhood_id', $filters['neighborhood_id']))
            ->when(isset($filters['payment_method']), fn (Builder $query) => $query->whereIn('payment_method', [$filters['payment_method'], Project::PAYMENT_BOTH]))
            ->when(isset($filters['delivery_before']), fn (Builder $query) => $query->whereDate('delivery_date', '<=', $filters['delivery_before']))
            ->when(isset($filters['publisher_type']), fn (Builder $query) => $query->where('publisher_type', $filters['publisher_type']))
            ->when(isset($filters['currency']), function (Builder $query) use ($filters): void {
                $query->whereExists(function ($ranges) use ($filters): void {
                    $ranges->selectRaw('1')->from('investment_project_price_ranges')
                        ->whereColumn('investment_project_price_ranges.project_id', 'investment_projects.id')
                        ->where('currency', $filters['currency'])
                        ->when(isset($filters['price_min']), fn ($inner) => $inner->where('max_price', '>=', $filters['price_min']))
                        ->when(isset($filters['price_max']), fn ($inner) => $inner->where('min_price', '<=', $filters['price_max']));
                });
            })
            ->latest('published_at')->orderBy('id')->paginate(20);

        return ApiResponse::success($request, [
            'items' => $page->getCollection()->map(fn (Project $project): array => ProjectResource::for($project, ProjectResource::AUDIENCE_PUBLIC)->resolve($request))->values()->all(),
            'pagination' => $this->pagination($page),
        ]);
    }

    public function project(Request $request, string $project): JsonResponse
    {
        return ApiResponse::success($request, ['project' => ProjectResource::for($this->publishedProject($project), ProjectResource::AUDIENCE_PUBLIC)->resolve($request)]);
    }

    /** Project media, and images of approved progress updates only. */
    public function projectMedia(string $project, string $media): StreamedResponse
    {
        $record = $this->publishedProject($project);
        $file = ProjectMedia::query()->where('project_id', $record->id)->whereKey($media)->firstOrFail();
        if ($file->progress_update_id !== null) {
            abort_unless(ProgressUpdate::query()->whereKey($file->progress_update_id)->where('status', ProgressUpdate::STATUS_APPROVED)->exists(), 404);
        }

        return $this->streamFile($file->disk, $file->path, 'public, max-age=3600', $file->original_name);
    }

    public function opportunities(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'kind' => ['sometimes', Rule::in(Opportunity::KINDS)],
            'region_id' => ['sometimes', 'uuid'],
            'currency' => ['required_with:max_minimum_participation', Rule::in(ProjectRequest::CURRENCIES)],
            'max_minimum_participation' => ['sometimes', 'decimal:0,4', 'min:0'],
            'open_only' => ['sometimes', 'boolean'],
            'publisher_type' => ['sometimes', Rule::in([Opportunity::PUBLISHER_COMPANY, Opportunity::PUBLISHER_INSIDE])],
            'page' => ['sometimes', 'integer', 'min:1'],
        ]);

        $page = Opportunity::query()->where('status', Opportunity::STATUS_PUBLISHED)
            ->when(isset($filters['kind']), fn (Builder $query) => $query->where('kind', $filters['kind']))
            ->when(isset($filters['region_id']), fn (Builder $query) => $query->where('region_id', $filters['region_id']))
            ->when(isset($filters['currency']), fn (Builder $query) => $query->where('currency', $filters['currency']))
            ->when(isset($filters['max_minimum_participation']), fn (Builder $query) => $query->where('minimum_participation_amount', '<=', $filters['max_minimum_participation']))
            ->when((bool) ($filters['open_only'] ?? false), fn (Builder $query) => $query->whereDate('collection_closes_on', '>=', now()->toDateString()))
            ->when(isset($filters['publisher_type']), fn (Builder $query) => $query->where('publisher_type', $filters['publisher_type']))
            ->latest('published_at')->orderBy('id')->paginate(20);

        return ApiResponse::success($request, [
            'items' => $page->getCollection()->map(fn (Opportunity $opportunity): array => OpportunityResource::for($opportunity, ProjectResource::AUDIENCE_PUBLIC)->resolve($request))->values()->all(),
            'pagination' => $this->pagination($page),
        ]);
    }

    /**
     * A signed-in seeker also gets their own registration state, so the app
     * shows "registered" instead of the button. Public routes carry no auth
     * middleware, so the Sanctum guard is asked explicitly; an anonymous,
     * invalid or inactive caller gets no `viewer_interest` key at all.
     */
    public function opportunity(Request $request, string $opportunity): JsonResponse
    {
        $record = $this->publishedOpportunity($opportunity);
        $payload = OpportunityResource::for($record, ProjectResource::AUDIENCE_PUBLIC)->resolve($request);
        $viewer = $request->user('sanctum');
        if ($viewer instanceof User && $viewer->status === 'active') {
            $interestId = Interest::query()->where('opportunity_id', $record->id)->where('user_id', $viewer->id)->value('id');
            $payload['viewer_interest'] = [
                'registered' => is_string($interestId),
                'interest_id' => is_string($interestId) ? $interestId : null,
            ];
        }

        return ApiResponse::success($request, ['opportunity' => $payload]);
    }

    public function opportunityFile(string $opportunity, string $file): StreamedResponse
    {
        $record = $this->publishedOpportunity($opportunity);
        $stored = OpportunityFile::query()->where('opportunity_id', $record->id)->where('is_public', true)->whereKey($file)->firstOrFail();

        return $this->streamFile($stored->disk, $stored->path, 'public, max-age=3600', $stored->original_name);
    }

    private function publishedProject(string $projectId): Project
    {
        $project = Project::query()->where('status', Project::STATUS_PUBLISHED)->find($projectId);
        abort_if($project === null, 404);

        return $project;
    }

    private function publishedOpportunity(string $opportunityId): Opportunity
    {
        $opportunity = Opportunity::query()->where('status', Opportunity::STATUS_PUBLISHED)->find($opportunityId);
        abort_if($opportunity === null, 404);

        return $opportunity;
    }
}
