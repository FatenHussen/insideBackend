<?php

namespace Modules\Subscriptions\Infrastructure\Persistence\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A package identity (FR-ADM-05). Its commercial conditions live in versions,
 * so deactivating a package blocks new subscriptions only and leaves existing
 * entitlements running under their own snapshot.
 *
 * @property string $id
 * @property string $code
 * @property bool $is_active
 */
final class SubscriptionPackage extends Model
{
    use HasUuids;

    /**
     * `code` is assignable because it is set once at creation; the FormRequest
     * prohibits it on update, so it cannot be rewritten later.
     */
    protected $fillable = ['code', 'name_ar', 'name_en', 'is_active', 'display_order', 'created_by'];

    /** @return HasMany<SubscriptionPackageVersion, $this> */
    public function versions(): HasMany
    {
        return $this->hasMany(SubscriptionPackageVersion::class, 'package_id');
    }

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'display_order' => 'integer'];
    }
}
