<?php

namespace Modules\PropertyRequests\Infrastructure\Audience;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Modules\Notifications\Domain\Contracts\CampaignAudienceSource;
use Modules\PropertyRequests\Infrastructure\Persistence\Models\PropertyRequest;

/**
 * FR-ADM-09 segment: seekers whose open requests show interest in a region,
 * purpose or property type. A governorate in the criteria also covers the
 * regions inside it. Criteria are combined with AND, matching how the
 * campaign screen narrows an audience.
 */
final class RequestInterestAudienceSource implements CampaignAudienceSource
{
    public function userIdsMatching(array $criteria): ?Builder
    {
        $regionIds = $criteria['region_ids'] ?? [];
        $purposeIds = $criteria['purpose_ids'] ?? [];
        $typeIds = $criteria['property_type_ids'] ?? [];

        if ($regionIds === [] && $purposeIds === [] && $typeIds === []) {
            return null;
        }

        $query = DB::table('property_requests')
            ->select('seeker_user_id as user_id')
            ->whereIn('status', PropertyRequest::OPEN_STATUSES);

        if ($regionIds !== []) {
            $query->where(function (Builder $region) use ($regionIds): void {
                $region->whereIn('region_id', $regionIds)
                    ->orWhereIn('region_id', DB::table('catalog_regions')->select('id')->whereIn('parent_id', $regionIds));
            });
        }
        if ($purposeIds !== []) {
            $query->whereIn('purpose_id', $purposeIds);
        }
        if ($typeIds !== []) {
            $query->whereIn('property_type_id', $typeIds);
        }

        return $query;
    }
}
