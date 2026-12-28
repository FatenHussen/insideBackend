<?php

namespace Modules\Brokerage\Infrastructure\Persistence\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A numbered brokerage terms version (FR-ADM-11). Published body text and
 * version number never change, so the accepted wording stays reconstructible.
 *
 * @property string $id
 * @property int $version_number
 * @property string $title_ar
 * @property string $title_en
 * @property string $body_ar
 * @property string $body_en
 * @property string $status
 * @property string $body_hash
 * @property CarbonImmutable|null $effective_on UC-47: the day the version comes into force
 * @property CarbonImmutable|null $published_at
 * @property CarbonImmutable|null $retired_at
 */
final class BrokerageTermsVersion extends Model
{
    use HasUuids;

    public const STATUS_DRAFT = 'draft';

    public const STATUS_PUBLISHED = 'published';

    public const STATUS_RETIRED = 'retired';

    protected $guarded = ['id', 'version_number', 'body_hash', 'status', 'published_at', 'retired_at', 'created_by', 'published_by'];

    /** @return HasMany<BrokerageConsent, $this> */
    public function consents(): HasMany
    {
        return $this->hasMany(BrokerageConsent::class, 'terms_version_id');
    }

    public function isPublished(): bool
    {
        return $this->status === self::STATUS_PUBLISHED;
    }

    protected function casts(): array
    {
        return [
            'version_number' => 'integer',
            'effective_on' => 'immutable_date',
            'published_at' => 'immutable_datetime',
            'retired_at' => 'immutable_datetime',
        ];
    }
}
