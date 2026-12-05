<?php

namespace Modules\Listings\Infrastructure\Persistence\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A seeker's saved listing (FR-SRCH-04). Unique per seeker and listing, so
 * repeating the action cannot create duplicates.
 *
 * @property string $id
 * @property string $user_id
 * @property string $listing_id
 * @property CarbonImmutable $favorited_at
 */
final class ListingFavorite extends Model
{
    use HasUuids;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['favorited_at' => 'immutable_datetime'];
    }
}
