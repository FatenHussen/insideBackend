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
 * FR-INV-02 / UC-31: a real-estate development project. Public only once
 * published (after review, or published by INSIDE). After publication the
 * project content is fixed; progress moves only through reviewed progress
 * updates, so `completion_percentage` is always the approved value.
 *
 * @property string $id
 * @property string|null $reference
 * @property int|null $reference_number
 * @property string $publisher_type
 * @property string|null $developer_organization_id
 * @property string|null $created_by_user_id
 * @property string|null $created_by_staff_id
 * @property string $name
 * @property string|null $description
 * @property string $region_id
 * @property string|null $neighborhood_id
 * @property string|null $address_line
 * @property string|null $current_status_note
 * @property string|null $construction_status
 * @property int $completion_percentage
 * @property CarbonImmutable $delivery_date
 * @property string $delivery_precision
 * @property string $payment_method
 * @property string $status
 * @property int $submission_version
 * @property string|null $last_decision_reason
 * @property CarbonImmutable|null $submitted_at
 * @property CarbonImmutable|null $published_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property CarbonImmutable|null $deleted_at
 */
final class Project extends Model
{
    use HasSequentialReference;
    use HasUuids;
    use SoftDeletes;

    public const REFERENCE_PREFIX = 'PRJ-';

    public const PUBLISHER_DEVELOPER = 'developer';

    public const PUBLISHER_INSIDE = 'inside';

    public const STATUS_DRAFT = 'draft';

    public const STATUS_PENDING_REVIEW = 'pending_review';

    public const STATUS_PUBLISHED = 'published';

    public const STATUS_REJECTED = 'rejected';

    public const STATUS_CHANGES_REQUESTED = 'changes_requested';

    /** States in which the publisher may edit and (re)submit. */
    public const EDITABLE_STATUSES = [self::STATUS_DRAFT, self::STATUS_REJECTED, self::STATUS_CHANGES_REQUESTED];

    public const PAYMENT_CASH = 'cash';

    public const PAYMENT_INSTALLMENTS = 'installments';

    public const PAYMENT_BOTH = 'both';

    public const PAYMENT_METHODS = [self::PAYMENT_CASH, self::PAYMENT_INSTALLMENTS, self::PAYMENT_BOTH];

    public const CONSTRUCTION_PLANNED = 'planned';

    public const CONSTRUCTION_UNDER_CONSTRUCTION = 'under_construction';

    public const CONSTRUCTION_FINISHING = 'finishing';

    public const CONSTRUCTION_COMPLETED = 'completed';

    /** The construction stage shown as the project's status badge. */
    public const CONSTRUCTION_STATUSES = [
        self::CONSTRUCTION_PLANNED, self::CONSTRUCTION_UNDER_CONSTRUCTION, self::CONSTRUCTION_FINISHING, self::CONSTRUCTION_COMPLETED,
    ];

    public const PRECISION_DAY = 'day';

    public const PRECISION_MONTH = 'month';

    public const PRECISION_QUARTER = 'quarter';

    public const PRECISION_YEAR = 'year';

    /** How precisely `delivery_date` is promised; the app renders the date at this precision ("Q4 2027"). */
    public const DELIVERY_PRECISIONS = [self::PRECISION_DAY, self::PRECISION_MONTH, self::PRECISION_QUARTER, self::PRECISION_YEAR];

    protected $table = 'investment_projects';

    protected $guarded = ['id'];

    /** @return HasMany<ProjectUnit, $this> */
    public function units(): HasMany
    {
        return $this->hasMany(ProjectUnit::class, 'project_id')->orderBy('display_order')->orderBy('id');
    }

    /** @return HasMany<ProjectPriceRange, $this> */
    public function priceRanges(): HasMany
    {
        return $this->hasMany(ProjectPriceRange::class, 'project_id')->orderBy('currency');
    }

    /**
     * Project media that is not part of a progress update.
     *
     * @return HasMany<ProjectMedia, $this>
     */
    public function media(): HasMany
    {
        return $this->hasMany(ProjectMedia::class, 'project_id')->whereNull('progress_update_id')->orderBy('kind')->orderBy('display_order');
    }

    public function isEditable(): bool
    {
        return in_array($this->status, self::EDITABLE_STATUSES, true);
    }

    /**
     * The only projects a public caller may read: published, and either
     * published by INSIDE or by a developer whose organization is active. A
     * suspended developer's projects disappear until the account returns, as
     * a suspended office's listings do.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopePubliclyVisible(Builder $query): Builder
    {
        return $query->where('investment_projects.status', self::STATUS_PUBLISHED)
            ->where(function (Builder $publisher): void {
                $publisher->where('investment_projects.publisher_type', self::PUBLISHER_INSIDE)
                    ->orWhereExists(function ($organizations): void {
                        $organizations->selectRaw('1')->from('organizations')
                            ->whereColumn('organizations.id', 'investment_projects.developer_organization_id')
                            ->where('organizations.account_status', 'active');
                    });
            });
    }

    protected function casts(): array
    {
        return [
            'completion_percentage' => 'integer',
            'delivery_date' => 'immutable_date',
            'submission_version' => 'integer',
            'submitted_at' => 'immutable_datetime',
            'published_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
            'deleted_at' => 'immutable_datetime',
            'reference_number' => 'integer',
        ];
    }
}
