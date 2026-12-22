<?php

namespace Modules\Listings\Infrastructure\Integrations;

use App\Shared\Contracts\PaymentFulfiller;
use App\Shared\Payments\VerifiedPayment;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Modules\Listings\Domain\Exceptions\ListingException;
use Modules\Listings\Infrastructure\Persistence\Models\Listing;
use Modules\Listings\Infrastructure\Persistence\Models\ListingFeaturing;

/**
 * FR-LST-09 AC-3 / UC-20 step 7 (D2): a paid featuring starts once the gateway
 * confirmed the payment, for the duration that was priced. If the listing is
 * already featured by then, the paid window follows the current one, so the
 * payer never loses featured days. Each payment features once.
 */
final class FeaturingPaymentFulfiller implements PaymentFulfiller
{
    public function supports(string $purpose): bool
    {
        return $purpose === VerifiedPayment::PURPOSE_LISTING_FEATURING;
    }

    public function fulfill(VerifiedPayment $payment): array
    {
        return DB::transaction(function () use ($payment): array {
            $existing = ListingFeaturing::query()->where('payment_id', $payment->paymentId)->first();
            if ($existing instanceof ListingFeaturing) {
                return $this->outcome($existing);
            }

            $now = CarbonImmutable::now();
            $listing = Listing::query()->whereKey((string) ($payment->subject['listing_id'] ?? ''))->lockForUpdate()->first();
            if (! $listing instanceof Listing || $listing->archived_at !== null) {
                throw ListingException::notFeaturable();
            }
            $days = max(1, (int) ($payment->subject['featuring_days'] ?? 0));
            $latestEnd = ListingFeaturing::query()->where('listing_id', $listing->id)->whereNull('cancelled_at')
                ->where('ends_at', '>', $now)->max('ends_at');
            $startsAt = $latestEnd === null ? $now : CarbonImmutable::parse((string) $latestEnd);

            $featuring = ListingFeaturing::query()->create([
                'listing_id' => $listing->id,
                'organization_id' => $listing->organization_id,
                'subscription_id' => null,
                'payment_id' => $payment->paymentId,
                'starts_at' => $startsAt,
                'ends_at' => $startsAt->addDays($days),
            ]);
            $listing->forceFill([
                'featured_from' => $latestEnd === null ? $featuring->starts_at : ($listing->featured_from ?? $now),
                'featured_until' => $featuring->ends_at,
            ])->save();

            return $this->outcome($featuring);
        });
    }

    /** @return array{type: string, id: string, summary: array<string, scalar|null>} */
    private function outcome(ListingFeaturing $featuring): array
    {
        return [
            'type' => 'listing_featuring',
            'id' => $featuring->id,
            'summary' => [
                'listing_id' => $featuring->listing_id,
                'starts_at' => $featuring->starts_at->toISOString(),
                'ends_at' => $featuring->ends_at->toISOString(),
            ],
        ];
    }
}
