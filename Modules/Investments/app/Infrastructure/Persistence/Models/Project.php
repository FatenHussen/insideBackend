<?php

namespace Modules\Investments\Infrastructure\Persistence\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * FR-INV-02 / UC-31: a real-estate development project. Public only once
 * published (after review, or published by INSIDE). After publication the
 * project content is fixed; progress moves only through reviewed progress
 * updates, so `completion_percentage` is always the approved value.
 *
 * @property string $id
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
 * @property int $completion_percentage
 * @property CarbonImmutable $delivery_date
 * @property string $payment_method
 * @property string $status
 * @property int $submission_version
 * @property string|null $last_decision_reason
 * @property CarbonImmutable|null $submitted_at
 * @property CarbonImmutable|null $published_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
final class Project extends Model
{
    use HasUuids;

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
        ];
    }
}
