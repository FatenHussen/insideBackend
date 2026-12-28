<?php

namespace Modules\Organizations\Http\Resources;

use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Identity\Infrastructure\Persistence\Models\StaffUser;
use Modules\Organizations\Infrastructure\Persistence\Models\VerificationRequest;

final class VerificationRequestResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var VerificationRequest $verification */
        $verification = $this->resource;

        return [
            'id' => $verification->id,
            'organization_id' => $verification->organization_id,
            'submission_version' => $verification->submission_version,
            'profile_version' => $verification->profile_version,
            'status' => $verification->status,
            'document_versions' => (object) ($verification->getAttribute('document_versions') ?? []),
            'submitted_at' => $verification->getAttribute('submitted_at')?->toISOString(),
            'decided_at' => $verification->getAttribute('decided_at')?->toISOString(),
        ];
    }

    /**
     * The staff-only review state (FR-ADM-01): who has the request open and
     * until when, whether it is read-only for the viewer, and the review
     * time. The office's own view never carries it.
     *
     * @return array{claimed_by: string|null, claim_expires_at: string|null, read_only: bool, review_seconds: int|null}
     */
    public static function reviewState(VerificationRequest $verification, StaffUser $viewer): array
    {
        $claimed = $verification->hasLiveClaim();

        return [
            'claimed_by' => $claimed ? $verification->locked_by : null,
            'claim_expires_at' => $claimed ? $verification->claimExpiresAt()?->toISOString() : null,
            'read_only' => ($claimed && $verification->locked_by !== $viewer->id) || $verification->status !== VerificationRequest::STATUS_PENDING,
            'review_seconds' => $verification->reviewSeconds(),
        ];
    }

    /**
     * A row of organization_verification_decisions in the shape every staff
     * view returns. The query builder yields the raw column text, so the time
     * is converted to ISO-8601 here like every other timestamp of the API.
     *
     * @return array{decision: string|null, reason: string|null, reviewer_id: string|null, decided_at: string|null}|null
     */
    public static function decision(?object $row): ?array
    {
        if ($row === null) {
            return null;
        }
        $decidedAt = $row->created_at ?? null;

        return [
            'decision' => $row->decision ?? null,
            'reason' => $row->reason ?? null,
            'reviewer_id' => $row->reviewer_id ?? null,
            'decided_at' => is_string($decidedAt) ? CarbonImmutable::parse($decidedAt)->toISOString() : null,
        ];
    }
}
