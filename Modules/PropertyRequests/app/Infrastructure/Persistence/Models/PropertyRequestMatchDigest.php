<?php

namespace Modules\PropertyRequests\Infrastructure\Persistence\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * BR-32: the record of the one new-match digest a seeker received on a day.
 *
 * @property string $id
 * @property string $seeker_user_id
 * @property CarbonImmutable $digest_date
 * @property int $matches_count
 * @property CarbonImmutable $sent_at
 */
final class PropertyRequestMatchDigest extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $table = 'property_request_match_digests';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'digest_date' => 'immutable_date',
            'matches_count' => 'integer',
            'sent_at' => 'immutable_datetime',
        ];
    }
}
