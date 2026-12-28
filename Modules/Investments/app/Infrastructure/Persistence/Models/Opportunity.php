<?php

namespace Modules\Investments\Infrastructure\Persistence\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Investments\Infrastructure\Persistence\Models\Concerns\HasSequentialReference;

/**
 * FR-INV-04 / UC-33: a deal or collective fund shown for registering interest
 * only (BR-26). There is deliberately no payment, wallet or collection data.
 *
 * @property string $id
 * @property string|null $reference
 * @property int|null $reference_number
 * @property string $publisher_type
 * @property string|null $company_organization_id
 * @property string|null $created_by_user_id
 * @property string|null $created_by_staff_id
 * @property string $kind
 * @property string|null $sector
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
 * @property string|null $expected_return_max_percentage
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
 * @property CarbonImmutable|null $closed_at
 * @property string|null $close_reason
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $deleted_at
 */
final class Opportunity extends Model
{
    use HasSequentialReference;
    use HasUuids;
    use SoftDeletes;

    public const REFERENCE_PREFIX = 'OPP-';

    public const PUBLISHER_COMPANY = 'company';

    public const PUBLISHER_INSIDE = 'inside';

    public const KIND_DEAL = 'deal';

    public const KIND_COLLECTIVE_FUND = 'collective_fund';

    public const KINDS = [self::KIND_DEAL, self::KIND_COLLECTIVE_FUND];

    /** The optional sector chip on the cards («سكني», «تجاري», «زراعي», «سياحي»). */
    public const SECTORS = ['residential', 'commercial', 'agricultural', 'tourism'];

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

    /** @return HasMany<OpportunityCompletionUpdate, $this> */
    public function completionUpdates(): HasMany
    {
        return $this->hasMany(OpportunityCompletionUpdate::class, 'opportunity_id');
    }

    public function isEditable(): bool
    {
        return in_array($this->status, self::EDITABLE_STATUSES, true);
    }

    /**
     * Whether new registrations of interest are taken: the company has not
     * closed it by hand and collection has not closed (at the end of its
     * closing day, as the interest registry has always checked).
     */
    public function isOpen(): bool
    {
        return $this->closed_at === null && ! $this->collection_closes_on->endOfDay()->isPast();
    }

    /**
     * The only opportunities a public caller may read: published, and either
     * published by INSIDE or by a company whose organization is active.
     * Closed opportunities stay visible and read as closed.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopePubliclyVisible(Builder $query): Builder
    {
        return $query->where('investment_opportunities.status', self::STATUS_PUBLISHED)
            ->where(function (Builder $publisher): void {
                $publisher->where('investment_opportunities.publisher_type', self::PUBLISHER_INSIDE)
                    ->orWhereExists(function ($organizations): void {
                        $organizations->selectRaw('1')->from('organizations')
                            ->whereColumn('organizations.id', 'investment_opportunities.company_organization_id')
                            ->where('organizations.account_status', 'active');
                    });
            });
    }

    /**
     * Still taking registrations: not closed by hand, closing day not over.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeOpenForInterest(Builder $query): Builder
    {
        return $query->whereNull('investment_opportunities.closed_at')
            ->whereDate('investment_opportunities.collection_closes_on', '>=', CarbonImmutable::now()->toDateString());
    }

    /**
     * No longer taking registrations: closed by hand or past its closing day.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeClosedForInterest(Builder $query): Builder
    {
        return $query->where(fn (Builder $closed) => $closed->whereNotNull('investment_opportunities.closed_at')
            ->orWhereDate('investment_opportunities.collection_closes_on', '<', CarbonImmutable::now()->toDateString()));
    }

    protected function casts(): array
    {
        return [
            'total_cost_amount' => 'decimal:4',
            'minimum_participation_amount' => 'decimal:4',
            'expected_return_percentage' => 'decimal:2',
            'expected_return_max_percentage' => 'decimal:2',
            'return_is_estimated' => 'boolean',
            'collection_closes_on' => 'immutable_date',
            'investment_starts_on' => 'immutable_date',
            'funds_return_on' => 'immutable_date',
            'completion_percentage' => 'integer',
            'submission_version' => 'integer',
            'submitted_at' => 'immutable_datetime',
            'published_at' => 'immutable_datetime',
            'closed_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'deleted_at' => 'immutable_datetime',
            'reference_number' => 'integer',
        ];
    }
}
