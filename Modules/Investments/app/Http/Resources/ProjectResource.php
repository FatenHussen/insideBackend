<?php

namespace Modules\Investments\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Collection;
use Modules\Catalog\Infrastructure\Persistence\Models\Neighborhood;
use Modules\Catalog\Infrastructure\Persistence\Models\PropertyType;
use Modules\Catalog\Infrastructure\Persistence\Models\Region;
use Modules\Identity\Infrastructure\Persistence\Models\User;
use Modules\Investments\Application\Services\InvestmentDisclaimer;
use Modules\Investments\Application\Services\InvestmentViewCounter;
use Modules\Investments\Infrastructure\Persistence\Models\InvestmentView;
use Modules\Investments\Infrastructure\Persistence\Models\ProgressUpdate;
use Modules\Investments\Infrastructure\Persistence\Models\Project;
use Modules\Investments\Infrastructure\Persistence\Models\ProjectFavorite;
use Modules\Investments\Infrastructure\Persistence\Models\ProjectMedia;
use Modules\Investments\Infrastructure\Persistence\Models\ProjectPriceRange;
use Modules\Investments\Infrastructure\Persistence\Models\ProjectUnit;
use Modules\Organizations\Infrastructure\Persistence\Models\Organization;
use Modules\Organizations\Infrastructure\Persistence\Models\OrganizationCapability;

/**
 * A project as one audience sees it.
 *
 * - `public`: approved content only, the approved percentage, the approved
 *   timeline, the disclaimer in force, and the developer organization's public
 *   contact and WhatsApp numbers; never a personal phone or identity
 *   (FR-INV-02 AC-5).
 * - `publisher` and `staff`: also the review state, every progress update
 *   and the number of public detail views («860 مشاهدة»).
 *
 * Every audience also gets the card and header figures the app shows without
 * deriving them itself: the cover image, the starting price, unit counts, the
 * time of the last approved progress update and the share link.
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

    /**
     * The publisher's "verified" badge, shared with the opportunity resource:
     * an active organization whose capability for this kind of publication
     * (developer or investment company) was approved by staff (UC-30). The
     * capability review is the verification for these accounts, so the office
     * verification status is not required.
     */
    public static function isVerifiedPublisher(?Organization $organization, string $capability): bool
    {
        if ($organization === null || $organization->account_status !== 'active') {
            return false;
        }

        return OrganizationCapability::query()->where('organization_id', $organization->id)->where('type', $capability)
            ->where('status', OrganizationCapability::STATUS_ACTIVE)->exists();
    }

    /**
     * A stored region with its governorate, for the «المزة، دمشق» line: the
     * governorate is the region's parent, or the region itself when the item
     * was filed under a governorate directly.
     *
     * @return array{region: array{id: string, name: array{ar: string, en: string}}|null, governorate: array{id: string, name: array{ar: string, en: string}}|null}
     */
    public static function regionWithGovernorate(?string $regionId): array
    {
        $region = $regionId === null ? null : Region::query()->find($regionId);
        if (! $region instanceof Region) {
            return ['region' => null, 'governorate' => null];
        }
        $governorate = $region->parent_id !== null ? Region::query()->find($region->parent_id) : ($region->kind === 'governorate' ? $region : null);

        return ['region' => self::regionName($region), 'governorate' => $governorate instanceof Region ? self::regionName($governorate) : null];
    }

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var Project $project */
        $project = $this->resource;
        $location = self::regionWithGovernorate($project->region_id);
        $neighborhood = $project->neighborhood_id === null ? null : Neighborhood::query()->find($project->neighborhood_id);
        $media = $project->media()->get();
        $units = $project->units()->get();
        $priceRanges = $project->priceRanges()->get();
        $currentState = $this->mediaList($project, $media->where('kind', ProjectMedia::KIND_CURRENT_STATE)->values()->all());
        $renders = $this->mediaList($project, $media->where('kind', ProjectMedia::KIND_RENDER)->values()->all());
        $approvedUpdates = ProgressUpdate::query()->where('project_id', $project->id)
            ->where('status', ProgressUpdate::STATUS_APPROVED)->orderBy('decided_at')->orderBy('id')->get()->all();
        $latestApproval = $approvedUpdates === [] ? null : $approvedUpdates[count($approvedUpdates) - 1]->decided_at;

        $propertyTypes = $this->propertyTypes($units);

        $payload = [
            'id' => $project->id,
            'reference' => $project->reference,
            'name' => $project->name,
            'description' => $project->description,
            'location' => [
                'region' => $location['region'],
                'governorate' => $location['governorate'],
                'neighborhood' => $neighborhood === null ? null : ['id' => $neighborhood->id, 'name' => ['ar' => $neighborhood->getAttribute('name_ar'), 'en' => $neighborhood->getAttribute('name_en')]],
                'address_line' => $project->address_line,
            ],
            'current_status_note' => $project->current_status_note,
            'construction_status' => $project->construction_status,
            'completion_percentage' => $project->completion_percentage,
            'progress_updated_at' => ($latestApproval ?? $project->published_at)?->toISOString(),
            'delivery_date' => $project->delivery_date->toDateString(),
            'delivery_precision' => $project->delivery_precision ?? Project::PRECISION_DAY,
            'payment_method' => $project->payment_method,
            'units' => $units->map(fn (ProjectUnit $unit): array => [
                'id' => $unit->id,
                'unit_code' => $unit->unit_code,
                'property_type' => $unit->property_type_id === null ? null : ($propertyTypes[$unit->property_type_id] ?? null),
                'details' => $unit->details,
                'rooms' => $unit->rooms,
                'area_sqm' => $unit->area_sqm,
                'price' => ['amount' => $unit->price_amount, 'currency' => $unit->price_currency],
                'availability' => $unit->availability ?? ProjectUnit::AVAILABILITY_AVAILABLE,
            ])->values()->all(),
            /** «شقق ومكاتب»: the distinct property types of the units, in unit order. */
            'unit_property_types' => array_values($propertyTypes),
            'units_count' => $units->count(),
            'available_units_count' => $units->filter(fn (ProjectUnit $unit): bool => ($unit->availability ?? ProjectUnit::AVAILABILITY_AVAILABLE) === ProjectUnit::AVAILABILITY_AVAILABLE)->count(),
            'price_ranges' => $priceRanges->map(fn (ProjectPriceRange $range): array => [
                'currency' => $range->currency,
                'min_price' => $range->min_price,
                'max_price' => $range->max_price,
                'unit_count' => $range->unit_count,
            ])->values()->all(),
            'starting_price' => $this->startingPrice($units),
            'cover_image_url' => $renders[0]['url'] ?? $currentState[0]['url'] ?? null,
            'media' => [
                'current_state' => $currentState,
                'renders' => $renders,
                'plans' => $this->mediaList($project, $media->where('kind', ProjectMedia::KIND_PLAN)->values()->all()),
            ],
            'timeline' => $this->updates($project, $approvedUpdates),
            'publisher' => $this->publisher($project),
            'disclaimer' => InvestmentDisclaimer::payload(app(InvestmentDisclaimer::class)->current()),
            'published_at' => $project->published_at?->toISOString(),
            'share_url' => rtrim((string) config('inside.share_base_url'), '/').'/projects/'.$project->id,
            'is_favorite' => $this->isFavorite($project, $request),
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
            'views_count' => app(InvestmentViewCounter::class)->countFor(InvestmentView::SUBJECT_PROJECT, $project->id),
            /**
             * Newest first. submitted_at has one-second precision, so two
             * updates in the same second tie; ids are time-ordered UUIDv7, so
             * the tiebreaker must also descend or the older update leads.
             */
            'progress_updates' => $this->updates($project, ProgressUpdate::query()->where('project_id', $project->id)
                ->orderByDesc('submitted_at')->orderByDesc('id')->get()->all()),
        ];
    }

    /**
     * The heart on the project screen: whether the signed-in customer saved
     * this project; null for a guest, an invalid token or a staff caller.
     * Public routes carry no auth middleware, so the Sanctum guard is asked
     * explicitly.
     */
    private function isFavorite(Project $project, Request $request): ?bool
    {
        $viewer = $request->user('sanctum');
        if (! $viewer instanceof User || $viewer->status !== 'active') {
            return null;
        }

        return ProjectFavorite::query()->where('user_id', $viewer->id)->where('project_id', $project->id)->exists();
    }

    /** @return array{id: string, name: array{ar: string, en: string}} */
    private static function regionName(Region $region): array
    {
        return ['id' => $region->id, 'name' => ['ar' => $region->name_ar, 'en' => $region->name_en]];
    }

    /**
     * @param  Collection<int, ProjectUnit>  $units
     * @return array<string, array{id: string, code: string, name: array{ar: string, en: string}}>
     */
    private function propertyTypes(Collection $units): array
    {
        $ids = $units->pluck('property_type_id')->filter()->unique()->values()->all();
        if ($ids === []) {
            return [];
        }
        $types = PropertyType::query()->whereIn('id', $ids)->get()->keyBy('id');
        $ordered = [];
        foreach ($ids as $id) {
            $type = $types->get($id);
            if ($type instanceof PropertyType) {
                $ordered[$type->id] = ['id' => $type->id, 'code' => $type->code, 'name' => ['ar' => $type->name_ar, 'en' => $type->name_en]];
            }
        }

        return $ordered;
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
     * contact and WhatsApp numbers; INSIDE publications carry the INSIDE name
     * and the INSIDE team's numbers, null while unset so the app hides the
     * buttons. The "verified developer" badge needs a verified organization
     * with an active developer capability. `logo_url` is the card avatar
     * (1:1353), served by the public organization logo route; null when no
     * logo is uploaded and for INSIDE.
     *
     * @return array{type: string, organization_id: string|null, name: string|null, logo_url: string|null, contact_number: string|null, verified: bool, whatsapp: string|null}
     */
    private function publisher(Project $project): array
    {
        if ($project->publisher_type === Project::PUBLISHER_INSIDE || $project->developer_organization_id === null) {
            return [
                'type' => Project::PUBLISHER_INSIDE,
                'organization_id' => null,
                'name' => 'INSIDE',
                'logo_url' => null,
                'contact_number' => self::insideContact('phone'),
                'verified' => true,
                'whatsapp' => self::insideContact('whatsapp'),
            ];
        }
        $organization = Organization::query()->find($project->developer_organization_id);
        $whatsapp = $organization?->getAttribute('whatsapp_number');

        return [
            'type' => Project::PUBLISHER_DEVELOPER,
            'organization_id' => $organization?->id,
            'name' => $organization?->commercial_name,
            'logo_url' => self::logoUrl($organization),
            'contact_number' => $organization?->contact_numbers[0] ?? null,
            'verified' => self::isVerifiedPublisher($organization, OrganizationCapability::TYPE_DEVELOPER),
            'whatsapp' => is_string($whatsapp) && $whatsapp !== '' ? $whatsapp : null,
        ];
    }

    /** The organization logo the public organizations route serves, or null when none is uploaded. */
    public static function logoUrl(?Organization $organization): ?string
    {
        return $organization !== null && $organization->logo_path
            ? route('api.v1.public.organizations.logo', $organization->id)
            : null;
    }

    /** An INSIDE team number from configuration; unset or blank stays null and is never invented. */
    private static function insideContact(string $channel): ?string
    {
        $number = config('inside.contact.'.$channel);

        return is_string($number) && trim($number) !== '' ? trim($number) : null;
    }

    /**
     * The "starting from" price on the project card: the lowest price among
     * units still available, in US dollars when any available unit is priced
     * in dollars, else in the first remaining currency. Null once nothing is
     * left to sell. Prices compare as exact decimals.
     *
     * @param  Collection<int, ProjectUnit>  $units
     * @return array{amount: string, currency: string}|null
     */
    private function startingPrice(Collection $units): ?array
    {
        $available = $units->filter(fn (ProjectUnit $unit): bool => ($unit->availability ?? ProjectUnit::AVAILABILITY_AVAILABLE) === ProjectUnit::AVAILABILITY_AVAILABLE);
        $currency = $available->contains(fn (ProjectUnit $unit): bool => $unit->price_currency === 'USD') ? 'USD' : $available->first()?->price_currency;
        if ($currency === null) {
            return null;
        }

        $lowest = null;
        foreach ($available->where('price_currency', $currency) as $unit) {
            $price = (string) $unit->price_amount;
            if ($lowest === null || bccomp($price, $lowest, 4) < 0) {
                $lowest = $price;
            }
        }

        return $lowest === null ? null : ['amount' => $lowest, 'currency' => $currency];
    }
}
