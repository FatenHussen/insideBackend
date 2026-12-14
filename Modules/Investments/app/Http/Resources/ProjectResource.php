<?php

namespace Modules\Investments\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Catalog\Infrastructure\Persistence\Models\Neighborhood;
use Modules\Catalog\Infrastructure\Persistence\Models\Region;
use Modules\Investments\Application\Services\InvestmentDisclaimer;
use Modules\Investments\Infrastructure\Persistence\Models\ProgressUpdate;
use Modules\Investments\Infrastructure\Persistence\Models\Project;
use Modules\Investments\Infrastructure\Persistence\Models\ProjectMedia;
use Modules\Investments\Infrastructure\Persistence\Models\ProjectPriceRange;
use Modules\Investments\Infrastructure\Persistence\Models\ProjectUnit;
use Modules\Organizations\Infrastructure\Persistence\Models\Organization;

/**
 * A project as one audience sees it.
 *
 * - `public`: approved content only, the approved percentage, the approved
 *   timeline, the disclaimer in force, and the developer organization's public
 *   contact number; never a personal phone or identity (FR-INV-02 AC-5).
 * - `publisher` and `staff`: also the review state and every progress update.
 *
 * @mixin Project
 */
final class ProjectResource extends JsonResource
{
    public const AUDIENCE_PUBLIC = 'public';

    public const AUDIENCE_PUBLISHER = 'publisher';

    public const AUDIENCE_STAFF = 'staff';

    public string $audience = self::AUDIENCE_PUBLIC;

    public static function for(Project $project, string $audience): self
    {
        $resource = new self($project);
        $resource->audience = $audience;

        return $resource;
    }

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var Project $project */
        $project = $this->resource;
        $region = Region::query()->find($project->region_id);
        $neighborhood = $project->neighborhood_id === null ? null : Neighborhood::query()->find($project->neighborhood_id);
        $media = $project->media()->get();

        $payload = [
            'id' => $project->id,
            'name' => $project->name,
            'description' => $project->description,
            'location' => [
                'region' => $region === null ? null : ['id' => $region->id, 'name' => ['ar' => $region->name_ar, 'en' => $region->name_en]],
                'neighborhood' => $neighborhood === null ? null : ['id' => $neighborhood->id, 'name' => ['ar' => $neighborhood->getAttribute('name_ar'), 'en' => $neighborhood->getAttribute('name_en')]],
                'address_line' => $project->address_line,
            ],
            'current_status_note' => $project->current_status_note,
            'completion_percentage' => $project->completion_percentage,
            'delivery_date' => $project->delivery_date->toDateString(),
            'payment_method' => $project->payment_method,
            'units' => $project->units()->get()->map(fn (ProjectUnit $unit): array => [
                'id' => $unit->id,
                'details' => $unit->details,
                'area_sqm' => $unit->area_sqm,
                'price' => ['amount' => $unit->price_amount, 'currency' => $unit->price_currency],
            ])->values()->all(),
            'price_ranges' => $project->priceRanges()->get()->map(fn (ProjectPriceRange $range): array => [
                'currency' => $range->currency,
                'min_price' => $range->min_price,
                'max_price' => $range->max_price,
                'unit_count' => $range->unit_count,
            ])->values()->all(),
            'media' => [
                'current_state' => $this->mediaList($project, $media->where('kind', ProjectMedia::KIND_CURRENT_STATE)->values()->all()),
                'renders' => $this->mediaList($project, $media->where('kind', ProjectMedia::KIND_RENDER)->values()->all()),
                'plans' => $this->mediaList($project, $media->where('kind', ProjectMedia::KIND_PLAN)->values()->all()),
            ],
            'timeline' => $this->updates($project, ProgressUpdate::query()->where('project_id', $project->id)
                ->where('status', ProgressUpdate::STATUS_APPROVED)->orderBy('decided_at')->orderBy('id')->get()->all()),
            'publisher' => $this->publisher($project),
            'disclaimer' => InvestmentDisclaimer::payload(app(InvestmentDisclaimer::class)->current()),
            'published_at' => $project->published_at?->toISOString(),
        ];

        if ($this->audience === self::AUDIENCE_PUBLIC) {
            return $payload;
        }

        return $payload + [
            'publisher_type' => $project->publisher_type,
            'status' => $project->status,
            'submission_version' => $project->submission_version,
            'last_decision_reason' => $project->last_decision_reason,
            'submitted_at' => $project->submitted_at?->toISOString(),
            'progress_updates' => $this->updates($project, ProgressUpdate::query()->where('project_id', $project->id)
                ->orderByDesc('submitted_at')->orderBy('id')->get()->all()),
        ];
    }

    /**
     * @param  list<ProgressUpdate>  $updates
     * @return list<array<string, mixed>>
     */
    private function updates(Project $project, array $updates): array
    {
        $public = $this->audience === self::AUDIENCE_PUBLIC;

        return array_map(function (ProgressUpdate $update) use ($project, $public): array {
            $item = [
                'id' => $update->id,
                'percentage' => $update->percentage,
                'previous_percentage' => $update->previous_percentage,
                'note' => $update->note,
                'images' => $this->mediaList($project, $update->images()->get()->all()),
                'approved_at' => $update->status === ProgressUpdate::STATUS_APPROVED ? $update->decided_at?->toISOString() : null,
            ];

            return $public ? $item : $item + [
                'status' => $update->status,
                'is_decrease' => $update->is_decrease,
                'decrease_reason' => $update->decrease_reason,
                'decision_reason' => $update->decision_reason,
                'submitted_at' => $update->submitted_at->toISOString(),
            ];
        }, $updates);
    }

    /**
     * @param  array<int, ProjectMedia>  $media
     * @return list<array{id: string, mime_type: string, url: string}>
     */
    private function mediaList(Project $project, array $media): array
    {
        $route = match ($this->audience) {
            self::AUDIENCE_STAFF => 'api.v1.admin.investments.projects.media.show',
            self::AUDIENCE_PUBLISHER => $project->publisher_type === Project::PUBLISHER_INSIDE
                ? 'api.v1.admin.investments.projects.media.show'
                : 'api.v1.mobile.investments.developer.projects.media.show',
            default => 'api.v1.public.investments.projects.media.show',
        };

        return array_values(array_map(fn (ProjectMedia $item): array => [
            'id' => $item->id,
            'mime_type' => $item->mime_type,
            'url' => route($route, ['project' => $project->id, 'media' => $item->id]),
        ], $media));
    }

    /**
     * The developer is contacted directly through the organization's public
     * contact number; INSIDE publications carry the INSIDE name only.
     *
     * @return array<string, mixed>
     */
    private function publisher(Project $project): array
    {
        if ($project->publisher_type === Project::PUBLISHER_INSIDE || $project->developer_organization_id === null) {
            return ['type' => Project::PUBLISHER_INSIDE, 'organization_id' => null, 'name' => 'INSIDE', 'contact_number' => null];
        }
        $organization = Organization::query()->find($project->developer_organization_id);

        return [
            'type' => Project::PUBLISHER_DEVELOPER,
            'organization_id' => $organization?->id,
            'name' => $organization?->commercial_name,
            'contact_number' => $organization?->contact_numbers[0] ?? null,
        ];
    }
}
