<?php

namespace Modules\Organizations\Infrastructure\Persistence\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * One capability an organization holds or requested (GAP-004): the office,
 * a property developer, or an investment company. A single organization may
 * hold several, each with its own lifecycle.
 *
 * @property string $id
 * @property string $organization_id
 * @property string $type
 * @property string $status
 */
final class OrganizationCapability extends Model
{
    use HasUuids;

    public const TYPE_OFFICE = 'real_estate_office';

    public const TYPE_DEVELOPER = 'property_developer';

    public const TYPE_INVESTMENT_COMPANY = 'investment_company';

    /** Capability types verified through the D3 capability flow (FR-INV-01). */
    public const VERIFIABLE_TYPES = [self::TYPE_DEVELOPER, self::TYPE_INVESTMENT_COMPANY];

    /** Every type an organization may be registered as. */
    public const TYPES = [self::TYPE_OFFICE, self::TYPE_DEVELOPER, self::TYPE_INVESTMENT_COMPANY];

    /**
     * The customer profile's account type for each capability, in the
     * vocabulary of `requested_account_types`.
     */
    public const ACCOUNT_TYPES = [
        self::TYPE_OFFICE => 'office',
        self::TYPE_DEVELOPER => 'developer',
        self::TYPE_INVESTMENT_COMPANY => 'investment_company',
    ];

    /** Requested; evidence is being collected. */
    public const STATUS_INACTIVE = 'inactive';

    public const STATUS_PENDING = 'pending';

    public const STATUS_ACTIVE = 'active';

    public const STATUS_REJECTED = 'rejected';

    public const STATUS_CHANGES_REQUESTED = 'changes_requested';

    /** States in which the owner may change evidence and submit. */
    public const EDITABLE_STATUSES = [self::STATUS_INACTIVE, self::STATUS_REJECTED, self::STATUS_CHANGES_REQUESTED];

    protected $table = 'organization_capabilities';

    protected $guarded = ['id'];
}
