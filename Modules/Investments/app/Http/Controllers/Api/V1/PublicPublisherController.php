<?php

namespace Modules\Investments\Http\Controllers\Api\V1;

use App\Shared\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\Investments\Http\Resources\OpportunityResource;
use Modules\Investments\Http\Resources\ProjectResource;
use Modules\Investments\Infrastructure\Persistence\Models\Opportunity;
use Modules\Investments\Infrastructure\Persistence\Models\Project;
use Modules\Investments\Infrastructure\Persistence\Models\ProjectUnit;
use Modules\Organizations\Infrastructure\Persistence\Models\Organization;
use Modules\Organizations\Infrastructure\Persistence\Models\OrganizationCapability;

/**
 * The public developer page (screen 1:17748) and investment company page
 * (screen 1:19216): the profile, the figures under it and the latest public
 * items. A page exists only for an active organization whose developer or
 * investment-company capability is active, the same rule under which
 * public/organizations/{id} and its logo serve these organizations;
 * otherwise 404. The office verification status plays no part: capability
 * review is the verification for these accounts. The full item lists are
 * the public lists filtered by `organization_id`.
 */
final class PublicPublisherController extends Controller
{
    /** How many of the latest items the page shows before «عرض الكل». */
    public const RECENT_LIMIT = 5;

    public function developer(Request $request, string $organization): JsonResponse
    {
        $record = $this->publisher($organization, OrganizationCapability::TYPE_DEVELOPER);
        $projects = Project::query()->publiclyVisible()->where('developer_organization_id', $record->id);
        $projectIds = (clone $projects)->pluck('id')->all();

        return ApiResponse::success($request, [
            'organization' => $this->profile($record, OrganizationCapability::TYPE_DEVELOPER),
            'stats' => [
                'projects_count' => count($projectIds),
                'units_count' => $projectIds === [] ? 0 : ProjectUnit::query()->whereIn('project_id', $projectIds)->count(),
                /** «منفّذ سابقاً»: projects delivered before joining INSIDE, as the developer states them. */
                'completed_projects_count' => $record->past_projects_count,
            ],
            'recent_projects' => (clone $projects)->latest('published_at')->orderBy('id')->limit(self::RECENT_LIMIT)->get()
                ->map(fn (Project $project): array => ProjectResource::for($project, ProjectResource::AUDIENCE_PUBLIC)->resolve($request))->values()->all(),
            'share_url' => $this->shareUrl('developers', $record),
        ]);
    }

    /**
     * «2 فرص منشورة · 570K $ رأس مال مطروح · 1 مغلقة»: published counts the
     * opportunities still open, the capital is their total cost per currency,
     * and closed counts the published ones no longer taking registrations.
     */
    public function company(Request $request, string $organization): JsonResponse
    {
        $record = $this->publisher($organization, OrganizationCapability::TYPE_INVESTMENT_COMPANY);
        $visible = fn () => Opportunity::query()->publiclyVisible()->where('company_organization_id', $record->id);
        $open = $visible()->openForInterest()->get();

        /** @var array<string, string> $capital */
        $capital = [];
        foreach ($open as $opportunity) {
            $capital[$opportunity->currency] = bcadd($capital[$opportunity->currency] ?? '0', (string) $opportunity->total_cost_amount, 4);
        }
        uksort($capital, fn (string $left, string $right): int => [$left !== 'USD', $left] <=> [$right !== 'USD', $right]);

        return ApiResponse::success($request, [
            'organization' => $this->profile($record, OrganizationCapability::TYPE_INVESTMENT_COMPANY),
            'stats' => [
                'published_opportunities_count' => $open->count(),
                'total_capital' => array_map(fn (string $currency, string $amount): array => ['amount' => $amount, 'currency' => $currency], array_keys($capital), array_values($capital)),
                'closed_opportunities_count' => $visible()->closedForInterest()->count(),
            ],
            'recent_opportunities' => $visible()->openForInterest()->latest('published_at')->orderBy('id')->limit(self::RECENT_LIMIT)->get()
                ->map(fn (Opportunity $opportunity): array => OpportunityResource::for($opportunity, ProjectResource::AUDIENCE_PUBLIC)->resolve($request))->values()->all(),
            'share_url' => $this->shareUrl('companies', $record),
        ]);
    }

    private function publisher(string $organizationId, string $capability): Organization
    {
        $organization = Organization::query()->where('account_status', 'active')->find($organizationId);
        $active = $organization instanceof Organization && OrganizationCapability::query()->where('organization_id', $organization->id)
            ->where('type', $capability)->where('status', OrganizationCapability::STATUS_ACTIVE)->exists();
        abort_unless($active, 404);

        /** @var Organization $organization */
        return $organization;
    }

    /**
     * The page header: name, logo (served by the public organization logo
     * route), «عن الشركة», «المزة، دمشق», and the call and WhatsApp buttons,
     * null while unset so the app hides them.
     *
     * @return array<string, mixed>
     */
    private function profile(Organization $organization, string $capability): array
    {
        $whatsapp = $organization->getAttribute('whatsapp_number');
        $contacts = $organization->contact_numbers;

        return [
            'id' => $organization->id,
            'slug' => $organization->slug,
            'type' => $capability,
            'name' => $organization->commercial_name,
            'logo_url' => $organization->logo_path ? route('api.v1.public.organizations.logo', $organization->id) : null,
            'about' => $organization->getAttribute('description'),
            'location' => ProjectResource::regionWithGovernorate($organization->region_id) + ['address' => $organization->address],
            'contact' => [
                'phone' => is_array($contacts) && isset($contacts[0]) && $contacts[0] !== '' ? $contacts[0] : null,
                'whatsapp' => is_string($whatsapp) && $whatsapp !== '' ? $whatsapp : null,
            ],
            'verified' => true,
            'member_since' => $organization->getAttribute('created_at')?->toISOString(),
        ];
    }

    private function shareUrl(string $path, Organization $organization): string
    {
        return rtrim((string) config('inside.share_base_url'), '/').'/'.$path.'/'.$organization->id;
    }
}
