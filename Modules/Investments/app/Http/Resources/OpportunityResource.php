<?php

namespace Modules\Investments\Http\Resources;

use Carbon\CarbonInterface;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Investments\Application\Services\InvestmentDisclaimer;
use Modules\Investments\Application\Services\InvestmentViewCounter;
use Modules\Investments\Infrastructure\Persistence\Models\Interest;
use Modules\Investments\Infrastructure\Persistence\Models\InvestmentView;
use Modules\Investments\Infrastructure\Persistence\Models\Opportunity;
use Modules\Investments\Infrastructure\Persistence\Models\OpportunityCompletionUpdate;
use Modules\Investments\Infrastructure\Persistence\Models\OpportunityFile;
use Modules\Organizations\Infrastructure\Persistence\Models\Organization;
use Modules\Organizations\Infrastructure\Persistence\Models\OrganizationCapability;

/**
 * An opportunity as one audience sees it. Every audience gets the disclaimer
 * in force (FR-INV-04 AC-2) and whether it still takes registrations
 * (`is_open`). The publishing company sees how many people registered
 * («9 مهتم») and how many viewed it («320 مشاهدة»), as numbers only: it never
 * receives who registered (INS-ROL-105), and staff reach personal data only
 * through the interest routes. The public detail adds the caller's own
 * registration state separately (`viewer_interest`), never anyone else's.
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
        $location = ProjectResource::regionWithGovernorate($opportunity->region_id);
        $files = $opportunity->files()->get()->filter(fn (OpportunityFile $file): bool => ! $public || $file->is_public)->values();
        $cover = $files->first(fn (OpportunityFile $file): bool => $file->is_public && $file->kind === OpportunityFile::KIND_IMAGE);

        $payload = [
            'id' => $opportunity->id,
            'reference' => $opportunity->reference,
            'kind' => $opportunity->kind,
            'sector' => $opportunity->sector,
            'title' => $opportunity->title,
            'underlying_description' => $opportunity->underlying_description,
            'region' => $location['region'],
            'location' => $location,
            'total_cost' => ['amount' => $opportunity->total_cost_amount, 'currency' => $opportunity->currency],
            'minimum_participation' => ['amount' => $opportunity->minimum_participation_amount, 'currency' => $opportunity->currency],
            'collection_closes_on' => $opportunity->collection_closes_on->toDateString(),
            /** False once the closing day is over (server time) or the company closed it («مغلقة»). */
            'is_open' => $opportunity->isOpen(),
            'closed_at' => $opportunity->closed_at?->toISOString(),
            'investment_starts_on' => $opportunity->investment_starts_on->toDateString(),
            'investment_starts_precision' => $opportunity->investment_starts_precision ?? Opportunity::PRECISION_DAY,
            'expected_return' => [
                'percentage' => $opportunity->expected_return_percentage,
                /** The upper end of a range («12–16%»); null for a single figure. */
                'max_percentage' => $opportunity->expected_return_max_percentage,
                'note' => $opportunity->expected_return_note,
                'period' => $opportunity->return_period,
                'is_estimated' => (bool) ($opportunity->return_is_estimated ?? true),
            ],
            'funds_return_on' => $opportunity->funds_return_on->toDateString(),
            'payback_months' => $this->paybackMonths($opportunity),
            'completion_percentage' => $opportunity->completion_percentage,
            'cover_image_url' => $cover === null ? null : $this->fileUrl($opportunity, $cover),
            'files' => $files->map(fn (OpportunityFile $file): array => [
                'id' => $file->id,
                'kind' => $file->kind,
                'is_public' => $file->is_public,
                'original_name' => $file->original_name,
                'mime_type' => $file->mime_type,
                'size_bytes' => $file->size_bytes,
                'url' => $this->fileUrl($opportunity, $file),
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
            'close_reason' => $opportunity->close_reason,
            'interest_count' => Interest::query()->where('opportunity_id', $opportunity->id)->count(),
            'views_count' => app(InvestmentViewCounter::class)->countFor(InvestmentView::SUBJECT_OPPORTUNITY, $opportunity->id),
            /** Newest first; the public value moves only when one is approved. */
            'completion_updates' => OpportunityCompletionUpdate::query()->where('opportunity_id', $opportunity->id)
                ->orderByDesc('submitted_at')->orderByDesc('id')->get()
                ->map(fn (OpportunityCompletionUpdate $update): array => [
                    'id' => $update->id,
                    'completion_percentage' => $update->completion_percentage,
                    'previous_percentage' => $update->previous_percentage,
                    'note' => $update->note,
                    'status' => $update->status,
                    'decision_reason' => $update->decision_reason,
                    'submitted_at' => $update->submitted_at->toISOString(),
                    'decided_at' => $update->decided_at?->toISOString(),
                ])->values()->all(),
        ];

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

    private function fileUrl(Opportunity $opportunity, OpportunityFile $file): string
    {
        return route($this->fileRoute($opportunity), ['opportunity' => $opportunity->id, 'file' => $file->id]);
    }

    /**
     * Whole months from the investment start to the return of funds ("بعد 36
     * شهراً"); null when either date is missing.
     */
    private function paybackMonths(Opportunity $opportunity): ?int
    {
        $start = $opportunity->getAttribute('investment_starts_on');
        $end = $opportunity->getAttribute('funds_return_on');
        if (! $start instanceof CarbonInterface || ! $end instanceof CarbonInterface) {
            return null;
        }

        return max(0, (int) floor($start->diffInMonths($end)));
    }

    /**
     * Registrations go to INSIDE, so no company contact number is shown. The
     * "verified" badge needs a verified organization with an active
     * investment-company capability; INSIDE publications are always verified.
     * `logo_url` is the card avatar (1:1388), null without an uploaded logo.
     *
     * @return array{type: string, organization_id: string|null, name: string|null, logo_url: string|null, verified: bool}
     */
    private function publisher(Opportunity $opportunity): array
    {
        if ($opportunity->publisher_type === Opportunity::PUBLISHER_INSIDE || $opportunity->company_organization_id === null) {
            return ['type' => Opportunity::PUBLISHER_INSIDE, 'organization_id' => null, 'name' => 'INSIDE', 'logo_url' => null, 'verified' => true];
        }
        $organization = Organization::query()->find($opportunity->company_organization_id);

        return [
            'type' => Opportunity::PUBLISHER_COMPANY,
            'organization_id' => $organization?->id,
            'name' => $organization?->commercial_name,
            'logo_url' => ProjectResource::logoUrl($organization),
            'verified' => ProjectResource::isVerifiedPublisher($organization, OrganizationCapability::TYPE_INVESTMENT_COMPANY),
        ];
    }
}
