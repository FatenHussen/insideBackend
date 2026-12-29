<?php

namespace Modules\Settings\Infrastructure\Persistence\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * The support channels the team edits from the dashboard (one row).
 *
 * @property string $id
 * @property string|null $phone
 * @property string|null $whatsapp
 * @property string|null $email
 * @property string|null $hours_ar
 * @property string|null $hours_en
 * @property string|null $updated_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
final class SupportContactSettings extends Model
{
    use HasUuids;

    public const SINGLETON_ID = '00000000-0000-4000-8000-000000000002';

    public const FIELDS = ['phone', 'whatsapp', 'email', 'hours_ar', 'hours_en'];

    protected $table = 'support_contact_settings';

    protected $guarded = ['id', 'created_at', 'updated_at'];

    protected function casts(): array
    {
        return ['created_at' => 'immutable_datetime', 'updated_at' => 'immutable_datetime'];
    }
}
