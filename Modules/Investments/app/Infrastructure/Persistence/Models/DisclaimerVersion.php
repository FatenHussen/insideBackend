<?php

namespace Modules\Investments\Infrastructure\Persistence\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * FR-INV-06: one published, immutable version of the mandatory disclaimer. The
 * highest version number is in force and is attached to every public project
 * and opportunity; publishers have no route that can change it.
 *
 * @property string $id
 * @property int $version_number
 * @property string $body_ar
 * @property string $body_en
 * @property string|null $published_by
 * @property CarbonImmutable $published_at
 */
final class DisclaimerVersion extends Model
{
    use HasUuids;

    protected $table = 'investment_disclaimer_versions';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['version_number' => 'integer', 'published_at' => 'immutable_datetime'];
    }
}
