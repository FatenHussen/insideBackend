<?php

namespace Modules\Services\Infrastructure\Persistence\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Catalog\Infrastructure\Persistence\Models\Region;
use Modules\Identity\Infrastructure\Persistence\Models\StaffUser;
use Modules\Identity\Infrastructure\Persistence\Models\User;
use Modules\Listings\Infrastructure\Persistence\Models\Listing;
use Modules\Services\Domain\ServiceRequestStatus;

/**
 * A customer's request for a value-added service (FR-SRV-01) and its
 * follow-up by support (FR-ADM-08, UC-44).
 *
 * @property string $id
 * @property string $reference
 * @property string $requester_user_id
 * @property string $service_type_id
 * @property string|null $listing_id
 * @property string $region_id
 * @property string|null $note
 * @property string|null $preferred_contact_time
 * @property ServiceRequestStatus $status
 * @property string|null $assigned_staff_id
 * @property CarbonImmutable|null $assigned_at
 * @property CarbonImmutable|null $contacted_at
 * @property CarbonImmutable|null $scheduled_at
 * @property CarbonImmutable|null $executed_at
 * @property CarbonImmutable|null $cancelled_at
 * @property string|null $cancelled_by_type
 * @property string|null $cancellation_reason
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read ServiceType $serviceType
 * @property-read Region $region
 * @property-read Listing|null $listing
 * @property-read User $requester
 * @property-read StaffUser|null $assignee
 * @property-read Collection<int, ServiceRequestStatusChange> $history
 * @property-read Collection<int, ServiceRequestNote> $notes
 */
final class ServiceRequest extends Model
{
    use HasUuids;

    public const ACTOR_CUSTOMER = 'customer';

    public const ACTOR_STAFF = 'staff';

    protected $table = 'service_requests';

    protected $guarded = ['*'];

    /** @return BelongsTo<ServiceType, $this> */
    public function serviceType(): BelongsTo
    {
        return $this->belongsTo(ServiceType::class, 'service_type_id');
    }

    /** @return BelongsTo<Region, $this> */
    public function region(): BelongsTo
    {
        return $this->belongsTo(Region::class, 'region_id');
    }

    /**
     * The property the service is for, when the customer picked one.
     *
     * @return BelongsTo<Listing, $this>
     */
    public function listing(): BelongsTo
    {
        return $this->belongsTo(Listing::class, 'listing_id');
    }

    /** @return BelongsTo<User, $this> */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requester_user_id');
    }

    /** @return BelongsTo<StaffUser, $this> */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(StaffUser::class, 'assigned_staff_id');
    }

    /** @return HasMany<ServiceRequestStatusChange, $this> */
    public function history(): HasMany
    {
        return $this->hasMany(ServiceRequestStatusChange::class, 'service_request_id')->orderBy('occurred_at')->orderBy('id');
    }

    /** @return HasMany<ServiceRequestNote, $this> */
    public function notes(): HasMany
    {
        return $this->hasMany(ServiceRequestNote::class, 'service_request_id')->orderBy('created_at')->orderBy('id');
    }

    protected function casts(): array
    {
        return [
            'status' => ServiceRequestStatus::class,
            'assigned_at' => 'immutable_datetime',
            'contacted_at' => 'immutable_datetime',
            'scheduled_at' => 'immutable_datetime',
            'executed_at' => 'immutable_datetime',
            'cancelled_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
