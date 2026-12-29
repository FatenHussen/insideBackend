<?php

namespace Modules\Moderation\Infrastructure\Persistence\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * FR-SRCH-09: a user's report about a listing.
 *
 * @property string $id
 * @property string $reference
 * @property int|null $reference_number
 * @property string $listing_id
 * @property string $reporter_user_id
 * @property string $reason
 * @property string|null $open_key
 * @property string|null $description
 * @property string $status
 * @property string|null $resolution
 * @property string|null $resolution_note
 * @property string|null $resolved_by
 * @property CarbonImmutable|null $resolved_at
 * @property string|null $claimed_by
 * @property CarbonImmutable|null $claim_expires_at
 * @property CarbonImmutable $created_at
 */
final class ListingReport extends Model
{
    use HasUuids;

    /** FR-SRCH-09 AC-1 reasons. */
    public const REASONS = ['unavailable', 'incorrect_price', 'images_not_matching', 'duplicate', 'suspected_fraud', 'other'];

    public const STATUS_OPEN = 'open';

    public const STATUS_RESOLVED = 'resolved';

    public const RESOLUTION_DISMISSED = 'dismissed';

    public const RESOLUTION_LISTING_HIDDEN = 'listing_hidden';

    protected $table = 'moderation_listing_reports';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['resolved_at' => 'immutable_datetime', 'claim_expires_at' => 'immutable_datetime', 'created_at' => 'immutable_datetime', 'reference_number' => 'integer'];
    }

    /**
     * Reporter, listing and reason, held only while the report is open; its
     * unique index allows one open report per triple.
     */
    public static function openKey(string $listingId, string $reporterUserId, string $reason): string
    {
        return hash('sha256', $listingId.'|'.$reporterUserId.'|'.$reason);
    }

    /** The number on the confirmation screen, e.g. RPT-0217. */
    public static function referenceFor(int $number): string
    {
        return 'RPT-'.str_pad((string) $number, 4, '0', STR_PAD_LEFT);
    }

    /**
     * The labels on the approved report sheet (Figma 1:3438).
     *
     * @return array{ar: string, en: string}
     */
    public static function reasonLabels(string $reason): array
    {
        return match ($reason) {
            'unavailable' => ['ar' => 'غير متاح', 'en' => 'Not available'],
            'incorrect_price' => ['ar' => 'سعر غير صحيح', 'en' => 'Incorrect price'],
            'images_not_matching' => ['ar' => 'صور غير مطابقة', 'en' => 'Images do not match'],
            'duplicate' => ['ar' => 'إعلان مكرر', 'en' => 'Duplicate listing'],
            'suspected_fraud' => ['ar' => 'احتيال مشتبه', 'en' => 'Suspected fraud'],
            default => ['ar' => 'أخرى', 'en' => 'Other'],
        };
    }

    /** @return array{ar: string, en: string} */
    public static function statusLabels(string $status): array
    {
        return $status === self::STATUS_RESOLVED
            ? ['ar' => 'تمت المعالجة', 'en' => 'Resolved']
            : ['ar' => 'قيد المراجعة', 'en' => 'Under review'];
    }

    /** FR-ADM-01 AC-4: the report is open with a reviewer until the claim expires. */
    public function hasLiveClaim(?CarbonImmutable $at = null): bool
    {
        $at ??= CarbonImmutable::now();

        return $this->claimed_by !== null && $this->claim_expires_at !== null && $this->claim_expires_at->greaterThan($at);
    }
}
