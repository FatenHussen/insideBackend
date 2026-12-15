<?php

namespace Modules\Investments\Infrastructure\Persistence\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * FR-INV-04 / UC-33: a deal or collective fund shown for registering interest
 * only (BR-26). There is deliberately no payment, wallet or collection data.
 *
 * @property string $id
 * @property string $publisher_type
 * @property string|null $company_organization_id
 * @property string|null $created_by_user_id
 * @property string|null $created_by_staff_id
 * @property string $kind
 * @property string $title
 * @property string $underlying_description
 * @property string|null $region_id
 * @property string $currency
 * @property string $total_cost_amount
 * @property string $minimum_participation_amount
 * @property CarbonImmutable $collection_closes_on
 * @property CarbonImmutable $investment_starts_on
 * @property string $investment_starts_precision
 * @property string $expected_return_percentage
 * @property string|null $expected_return_note
 * @property string|null $return_period
 * @property bool $return_is_estimated
 * @property CarbonImmutable $funds_return_on
 * @property int $completion_percentage
 * @property string $status
 * @property int $submission_version
 * @property string|null $last_decision_reason
 * @property CarbonImmutable|null $submitted_at
 * @property CarbonImmutable|null $published_at
 * @property CarbonImmutable|null $created_at
 */
final class Opportunity extends Model
{
    use HasUuids;

    public const PUBLISHER_COMPANY = 'company';

    public const PUBLISHER_INSIDE = 'inside';

    public const KIND_DEAL = 'deal';

    public const KIND_COLLECTIVE_FUND = 'collective_fund';

    public const KINDS = [self::KIND_DEAL, self::KIND_COLLECTIVE_FUND];

    public const STATUS_DRAFT = 'draft';

    public const STATUS_PENDING_REVIEW = 'pending_review';

    public const STATUS_PUBLISHED = 'published';

    public const STATUS_REJECTED = 'rejected';

    public const STATUS_CHANGES_REQUESTED = 'changes_requested';

    public const EDITABLE_STATUSES = [self::STATUS_DRAFT, self::STATUS_REJECTED, self::STATUS_CHANGES_REQUESTED];

    public const RETURN_PERIOD_ANNUAL = 'annual';

    public const RETURN_PERIOD_TOTAL = 'total';

    /** Whether the expected return percentage is per year or over the whole term. */
    public const RETURN_PERIODS = [self::RETURN_PERIOD_ANNUAL, self::RETURN_PERIOD_TOTAL];

    public const PRECISION_DAY = 'day';

    public const PRECISION_MONTH = 'month';

    /** How precisely `investment_starts_on` is promised; "نيسان 2027" is month precision. */
    public const START_PRECISIONS = [self::PRECISION_DAY, self::PRECISION_MONTH];

    protected $table = 'investment_opportunities';

    protected $guarded = ['id'];

    /** @return HasMany<OpportunityFile, $this> */
    public function files(): HasMany
    {
        return $this->hasMany(OpportunityFile::class, 'opportunity_id')->orderBy('kind')->orderBy('display_order');
    }

    public function isEditable(): bool
    {
        return in_array($this->status, self::EDITABLE_STATUSES, true);
    }

    protected function casts(): array
    {
        return [
            'total_cost_amount' => 'decimal:4',
            'minimum_participation_amount' => 'decimal:4',
            'expected_return_percentage' => 'decimal:2',
            'return_is_estimated' => 'boolean',
            'collection_closes_on' => 'immutable_date',
            'investment_starts_on' => 'immutable_date',
            'funds_return_on' => 'immutable_date',
            'completion_percentage' => 'integer',
            'submission_version' => 'integer',
            'submitted_at' => 'immutable_datetime',
            'published_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }
}
