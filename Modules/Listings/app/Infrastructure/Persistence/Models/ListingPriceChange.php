<?php

namespace Modules\Listings\Infrastructure\Persistence\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * FR-LST-05 AC-2: an approved price change in the listing's history.
 *
 * @property string $id
 * @property string $listing_id
 * @property string $revision_id
 * @property string|null $old_amount
 * @property string|null $old_currency
 * @property string $new_amount
 * @property string $new_currency
 * @property CarbonImmutable $changed_at
 */
final class ListingPriceChange extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['old_amount' => 'decimal:4', 'new_amount' => 'decimal:4', 'changed_at' => 'immutable_datetime'];
    }
}
