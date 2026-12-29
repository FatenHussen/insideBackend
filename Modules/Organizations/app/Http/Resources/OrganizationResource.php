<?php

namespace Modules\Organizations\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Identity\Infrastructure\Integrations\RegionDirectory;
use Modules\Organizations\Domain\Contracts\OrganizationEntitlements;
use Modules\Organizations\Infrastructure\Persistence\Models\OrganizationCapability;
use Modules\Organizations\Infrastructure\Persistence\Models\OrganizationProfileChange;

final class OrganizationResource extends JsonResource
{
    private bool $ownerView = false;

    /**
     * The owner's own view: images resolve through the owner routes, which
     * serve them in any verification state, so onboarding can show an upload
     * straight away. Public views keep the verified-only public routes.
     */
    public function forOwner(): self
    {
        $this->ownerView = true;

        return $this;
    }

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $images = $this->ownerView ? 'api.v1.mobile.organizations.' : 'api.v1.public.organizations.';

        $organization = [
            'id' => $this->resource->id, 'slug' => $this->resource->slug,
            'commercial_name' => $this->resource->commercial_name,
            'logo_url' => $this->resource->logo_path ? route($images.'logo', $this->resource->id) : null,
            'address' => $this->resource->address, 'contact_numbers' => $this->resource->contact_numbers,
            'description' => $this->resource->description,
            'working_hours' => $this->resource->working_hours,
            /** A developer's «منفّذ سابقاً», as it stated it; null when not given. */
            'past_projects_count' => $this->resource->past_projects_count,
            'verification_status' => $this->resource->verification_status,
            'account_status' => $this->resource->account_status,
            /** «على Inside منذ 2026» on the office page: when the office joined. */
            'member_since' => $this->resource->created_at?->toISOString(),
            /**
             * FR-OFC-06: verification alone is not enough — the current package
             * must include the badge, and it disappears if the office moves to
             * a package without it or its subscription lapses.
             */
            'verified_badge_eligible' => $this->resource->verification_status === 'verified'
                && app(OrganizationEntitlements::class)->includesVerifiedBadge((string) $this->resource->id),
            'region' => app(RegionDirectory::class)->summary($this->resource->region_id),
            'whatsapp_number' => $this->resource->whatsapp_number,
            'cover_url' => $this->resource->cover_path ? route($images.'cover', $this->resource->id) : null,
            /** What the organization is approved as (office, developer, investment company), for the public headers. */
            'active_capabilities' => OrganizationCapability::query()->where('organization_id', $this->resource->id)
                ->where('status', OrganizationCapability::STATUS_ACTIVE)->orderBy('type')->pluck('type')->values()->all(),
        ];
        if ($this->ownerView) {
            $organization['has_commercial_registration_number'] = $this->resource->commercial_registration_hash !== null;
            /** The activation summary screen shows the registration number the owner entered. */
            $organization['commercial_registration_number'] = $this->resource->commercial_registration_number;
            $organization['created_at'] = $this->resource->created_at?->toISOString();
            $organization['verified_at'] = $this->resource->verified_at?->toISOString();
            $organization['suspended_at'] = $this->resource->suspended_at?->toISOString();
            /** The suspended screen: when, and the reason staff wrote for the office (never the internal one). */
            $organization['suspension'] = $this->resource->account_status === 'suspended' ? [
                'suspended_at' => $this->resource->suspended_at?->toISOString(),
                'reason' => $this->resource->suspension_reason,
            ] : null;
            /** «تغيير الاسم بيمر بمراجعة فريق Inside»: what waits for a reviewer, field by field. */
            $organization['pending_changes'] = OrganizationProfileChange::query()->where('organization_id', $this->resource->id)
                ->where('status', OrganizationProfileChange::STATUS_PENDING)->latest()->get()
                ->flatMap(fn (OrganizationProfileChange $change): array => array_map(fn (string $field): array => [
                    'id' => $change->id, 'field' => $field, 'value' => $change->changes[$field], 'requested_at' => $change->created_at?->toISOString(),
                ], array_keys($change->changes)))->values()->all();
            /** The latest decision, so the app can say a name change was refused and why. */
            $decided = OrganizationProfileChange::query()->where('organization_id', $this->resource->id)
                ->whereIn('status', [OrganizationProfileChange::STATUS_APPROVED, OrganizationProfileChange::STATUS_REJECTED])->latest('decided_at')->first();
            $organization['last_profile_change'] = $decided === null ? null : [
                'id' => $decided->id, 'status' => $decided->status, 'changes' => (object) $decided->changes,
                'reason' => $decided->decision_reason, 'decided_at' => $decided->decided_at?->toISOString(),
            ];
            /** What the organization registered as, so the app resumes the right flow. */
            $organization['capabilities'] = OrganizationCapability::query()->where('organization_id', $this->resource->id)->orderBy('type')
                ->get(['type', 'status'])
                ->map(fn (OrganizationCapability $capability): array => ['type' => $capability->type, 'status' => $capability->status])
                ->values()->all();
        }

        return $organization;
    }
}
