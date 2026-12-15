<?php

namespace Modules\Brokerage\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Brokerage\Infrastructure\Persistence\Models\BrokerageCommission;
use Modules\Brokerage\Infrastructure\Persistence\Models\BrokerageDeal;
use Modules\Brokerage\Infrastructure\Persistence\Models\BrokerageInquiry;
use Modules\Brokerage\Infrastructure\Persistence\Models\BrokerageInquiryActivity;
use Modules\Identity\Infrastructure\Persistence\Models\StaffUser;
use Modules\Identity\Infrastructure\Persistence\Models\User;

/**
 * An inquiry as the INSIDE team sees it (UC-39 step 1). Seeker and owner
 * numbers are always masked here; the full number is released only through
 * the separately logged reveal endpoints (BR-34).
 */
final class StaffInquiryResource extends JsonResource
{
    private ?User $owner = null;

    /** Include the listing owner (masked) in this representation. */
    public function withOwner(?User $owner): self
    {
        $this->owner = $owner;

        return $this;
    }

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var BrokerageInquiry $inquiry */
        $inquiry = $this->resource;
        $seeker = $inquiry->relationLoaded('seeker') ? $inquiry->seeker : null;
        $assignee = $inquiry->relationLoaded('assignedStaff') ? $inquiry->assignedStaff : null;
        $deal = $inquiry->relationLoaded('deal') ? $inquiry->deal : null;
        $commission = $inquiry->relationLoaded('commission') ? $inquiry->commission : null;
        $owner = $this->owner;

        return [
            'id' => $inquiry->id,
            'listing' => ['id' => $inquiry->listing_id, 'reference' => $inquiry->listing_reference],
            'seeker' => $seeker instanceof User ? $this->person($seeker) : ['id' => $inquiry->seeker_user_id],
            'owner' => $this->when($owner instanceof User, fn (): ?array => $owner instanceof User ? $this->person($owner) : null),
            'channel' => $inquiry->channel,
            'stage' => $inquiry->stage,
            'next_stage' => $inquiry->nextStage() === BrokerageInquiry::STAGE_DEAL ? null : $inquiry->nextStage(),
            'can_record_deal' => $inquiry->stage === BrokerageInquiry::STAGE_NEGOTIATION,
            'assigned_staff' => $assignee instanceof StaffUser ? ['id' => $assignee->id, 'full_name' => $assignee->full_name] : null,
            'assigned_at' => $inquiry->assigned_at?->toISOString(),
            'contact_count' => $inquiry->contact_count,
            'last_contacted_at' => $inquiry->last_contacted_at->toISOString(),
            'stage_changed_at' => $inquiry->stage_changed_at->toISOString(),
            'closed_at' => $inquiry->closed_at?->toISOString(),
            'close_reason' => $inquiry->close_reason,
            'created_at' => $inquiry->created_at->toISOString(),
            'deal' => $this->when($inquiry->relationLoaded('deal'), fn (): ?array => $deal instanceof BrokerageDeal ? (new DealResource($deal))->resolve($request) : null),
            'commission' => $this->when($inquiry->relationLoaded('commission'), fn (): ?array => $commission instanceof BrokerageCommission ? (new CommissionResource($commission))->resolve($request) : null),
            'timeline' => $this->when($inquiry->relationLoaded('activities'), fn (): array => $inquiry->activities
                ->map(fn (BrokerageInquiryActivity $activity): array => (new InquiryActivityResource($activity))->resolve($request))
                ->all()),
        ];
    }

    /** Last three digits only, so the team can tell numbers apart without seeing them. */
    public static function maskPhone(string $phone): string
    {
        return str_repeat('*', max(0, strlen($phone) - 3)).substr($phone, -3);
    }

    /** @return array{id: string, display_name: string|null, phone_masked: string} */
    private function person(User $user): array
    {
        return ['id' => $user->id, 'display_name' => $user->display_name, 'phone_masked' => self::maskPhone($user->phone)];
    }
}
