<?php

namespace Modules\Brokerage\Infrastructure\Persistence\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An owner acceptance of one terms version (UC-17). Consent is append-only: a
 * later version never rewrites it, so the stored version number and body hash
 * remain the evidence of what was accepted.
 *
 * @property string $id
 * @property string $terms_version_id
 * @property string $user_id
 * @property int $version_number
 * @property string $accepted_body_hash
 * @property CarbonImmutable $accepted_at
 */
final class BrokerageConsent extends Model
{
    use HasUuids;

    protected $guarded = ['id'];

    /** @return BelongsTo<BrokerageTermsVersion, $this> */
    public function termsVersion(): BelongsTo
    {
        return $this->belongsTo(BrokerageTermsVersion::class, 'terms_version_id');
    }

    protected function casts(): array
    {
        return ['version_number' => 'integer', 'accepted_at' => 'immutable_datetime'];
    }
}
