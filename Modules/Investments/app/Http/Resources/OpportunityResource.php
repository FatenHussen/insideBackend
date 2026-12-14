<?php

namespace Modules\Investments\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Catalog\Infrastructure\Persistence\Models\Region;
use Modules\Investments\Application\Services\InvestmentDisclaimer;
use Modules\Investments\Infrastructure\Persistence\Models\Interest;
use Modules\Investments\Infrastructure\Persistence\Models\Opportunity;
use Modules\Investments\Infrastructure\Persistence\Models\OpportunityFile;
use Modules\Organizations\Infrastructure\Persistence\Models\Organization;

/**
 * An opportunity as one audience sees it. Every audience gets the disclaimer
 * in force (FR-INV-04 AC-2). The publishing company never receives anything
 * about interested persons, not even a count (INS-ROL-105); only staff see the
 * number of registrations, and personal data only through the interest routes.
 *
 * @mixin Opportunity
 */
final class OpportunityResource extends JsonResource
{
    public string $audience = ProjectResource::AUDIENCE_PUBLIC;

    public static function for(Opportunity $opportunity, string $audience): self
    {
        $resource = new self($opportunity);
        $resource->audience = $audience;

        return $resource;
    }

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var Opportunity $opportunity */
        $opportunity = $this->resource;
        $public = $this->audience === ProjectResource::AUDIENCE_PUBLIC;
        $region = $opportunity->region_id === null ? null : Region::query()->find($opportunity->region_id);
        $files = $opportunity->files()->get()->filter(fn (OpportunityFile $file): bool => ! $public || $file->is_public)->values();

        $payload = [
            'id' => $opportunity->id,
            'kind' => $opportunity->kind,
            'title' => $opportunity->title,
            'underlying_description' => $opportunity->underlying_description,
            'region' => $region === null ? null : ['id' => $region->id, 'name' => ['ar' => $region->name_ar, 'en' => $region->name_en]],
            'total_cost' => ['amount' => $opportunity->total_cost_amount, 'currency' => $opportunity->currency],
            'minimum_participation' => ['amount' => $opportunity->minimum_participation_amount, 'currency' => $opportunity->currency],
            'collection_closes_on' => $opportunity->collection_closes_on->toDateString(),
            'investment_starts_on' => $opportunity->investment_starts_on->toDateString(),
            'expected_return' => ['percentage' => $opportunity->expected_return_percentage, 'note' => $opportunity->expected_return_note],
            'funds_return_on' => $opportunity->funds_return_on->toDateString(),
            'completion_percentage' => $opportunity->completion_percentage,
            'files' => $files->map(fn (OpportunityFile $file): array => [
                'id' => $file->id,
                'kind' => $file->kind,
                'is_public' => $file->is_public,
                'original_name' => $file->original_name,
                'mime_type' => $file->mime_type,
                'url' => route($this->fileRoute($opportunity), ['opportunity' => $opportunity->id, 'file' => $file->id]),
            ])->all(),
            'publisher' => $this->publisher($opportunity),
            'disclaimer' => InvestmentDisclaimer::payload(app(InvestmentDisclaimer::class)->current()),
            'published_at' => $opportunity->published_at?->toISOString(),
        ];

        if ($public) {
            return $payload;
        }

        $payload += [
            'publisher_type' => $opportunity->publisher_type,
            'status' => $opportunity->status,
            'submission_version' => $opportunity->submission_version,
            'last_decision_reason' => $opportunity->last_decision_reason,
            'submitted_at' => $opportunity->submitted_at?->toISOString(),
        ];

        if ($this->audience === ProjectResource::AUDIENCE_STAFF) {
            $payload['interest_count'] = Interest::query()->where('opportunity_id', $opportunity->id)->count();
        }

        return $payload;
    }

    private function fileRoute(Opportunity $opportunity): string
    {
        return match ($this->audience) {
            ProjectResource::AUDIENCE_STAFF => 'api.v1.admin.investments.opportunities.files.show',
            ProjectResource::AUDIENCE_PUBLISHER => $opportunity->publisher_type === Opportunity::PUBLISHER_INSIDE
                ? 'api.v1.admin.investments.opportunities.files.show'
                : 'api.v1.mobile.investments.company.opportunities.files.show',
            default => 'api.v1.public.investments.opportunities.files.show',
        };
    }

    /**
     * Registrations go to INSIDE, so no company contact number is shown.
     *
     * @return array{type: string, organization_id: string|null, name: string|null}
     */
    private function publisher(Opportunity $opportunity): array
    {
        if ($opportunity->publisher_type === Opportunity::PUBLISHER_INSIDE || $opportunity->company_organization_id === null) {
            return ['type' => Opportunity::PUBLISHER_INSIDE, 'organization_id' => null, 'name' => 'INSIDE'];
        }
        $organization = Organization::query()->find($opportunity->company_organization_id);

        return ['type' => Opportunity::PUBLISHER_COMPANY, 'organization_id' => $organization?->id, 'name' => $organization?->commercial_name];
    }
}
