<?php

namespace Modules\Investments\Infrastructure\Persistence\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * One viewer's view of a public project or opportunity detail on one day.
 * The viewer key is a hash, never a customer id, address or user agent.
 *
 * @property string $id
 * @property string $subject_type
 * @property string $subject_id
 * @property string $viewer_key
 * @property CarbonImmutable $viewed_on
 * @property CarbonImmutable $created_at
 */
final class InvestmentView extends Model
{
    use HasUuids;

    public const SUBJECT_PROJECT = 'project';

    public const SUBJECT_OPPORTUNITY = 'opportunity';

    public const UPDATED_AT = null;

    protected $table = 'investment_views';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['viewed_on' => 'immutable_date', 'created_at' => 'immutable_datetime'];
    }
}
