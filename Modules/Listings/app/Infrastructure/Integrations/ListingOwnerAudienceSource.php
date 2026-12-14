<?php

namespace Modules\Listings\Infrastructure\Integrations;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Modules\Notifications\Domain\Contracts\CampaignAudienceSource;

/** FR-ADM-09 segment: publishers with non-archived listings matching the criteria. */
final class ListingOwnerAudienceSource implements CampaignAudienceSource
{
    public function userIdsMatching(array $criteria): Builder
    {
        $query = DB::table('listings')->select('owner_user_id as user_id')->whereNull('archived_at');

        foreach (['region_ids' => 'region_id', 'purpose_ids' => 'purpose_id', 'property_type_ids' => 'property_type_id'] as $key => $column) {
            if (! empty($criteria[$key])) {
                $query->whereIn($column, $criteria[$key]);
            }
        }

        return $query;
    }
}
