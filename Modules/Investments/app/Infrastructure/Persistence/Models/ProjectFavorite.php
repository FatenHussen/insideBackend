<?php

namespace Modules\Investments\Infrastructure\Persistence\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A project a customer saved with the heart on the project screen.
 *
 * @property string $id
 * @property string $user_id
 * @property string $project_id
 * @property CarbonImmutable $favorited_at
 */
final class ProjectFavorite extends Model
{
    use HasUuids;

    protected $table = 'investment_project_favorites';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['favorited_at' => 'immutable_datetime', 'created_at' => 'immutable_datetime', 'updated_at' => 'immutable_datetime'];
    }
}
