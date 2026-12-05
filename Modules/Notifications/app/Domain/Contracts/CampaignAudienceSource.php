<?php

namespace Modules\Notifications\Domain\Contracts;

use Illuminate\Database\Query\Builder;

/**
 * FR-ADM-09 segment criteria owned by other modules (region, purpose and
 * property type interest). Implementations are tagged
 * `inside.campaign_audience_sources`; their user-id subqueries are united.
 */
interface CampaignAudienceSource
{
    /**
     * A query selecting a single `user_id` column for customers matching the
     * criteria, or null when this source has no data for these criteria.
     *
     * @param  array{region_ids?: list<string>, purpose_ids?: list<string>, property_type_ids?: list<string>}  $criteria
     */
    public function userIdsMatching(array $criteria): ?Builder;
}
