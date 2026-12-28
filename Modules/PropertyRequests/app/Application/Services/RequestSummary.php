<?php

namespace Modules\PropertyRequests\Application\Services;

use Modules\PropertyRequests\Infrastructure\Persistence\Models\PropertyRequest;

/**
 * The request's title as the approved screens write it: «شقة للشراء في
 * المزة» on the request cards and inside the offer, rejection and "still
 * searching?" notifications. It reads type, then «للشراء» or «للإيجار», then
 * «في» and the region (not the neighborhood). Missing catalog rows are left
 * out, and with nothing left the title is «طلب عقار».
 *
 * Labels come from the request-scoped {@see CatalogLabels}, so a primed list
 * costs no extra query per row.
 */
final class RequestSummary
{
    public function __construct(private CatalogLabels $labels) {}

    /** @return array{ar: string, en: string} */
    public function for(PropertyRequest $request): array
    {
        $labels = $this->labels->for($request);
        $purposeCode = $labels['purpose']['code'] ?? null;

        return [
            'ar' => self::compose(
                $labels['property_type']['name_ar'] ?? null,
                match ($purposeCode) {
                    'sale' => 'للشراء',
                    'rent' => 'للإيجار',
                    default => $labels['purpose']['name_ar'] ?? null,
                },
                $labels['region']['name_ar'] ?? null,
                'في',
                'طلب عقار',
            ),
            'en' => self::compose(
                $labels['property_type']['name_en'] ?? null,
                match ($purposeCode) {
                    'sale' => 'to buy',
                    'rent' => 'to rent',
                    default => $labels['purpose']['name_en'] ?? null,
                },
                $labels['region']['name_en'] ?? null,
                'in',
                'Property request',
            ),
        ];
    }

    /**
     * The notification data keys that carry the title.
     *
     * @return array{summary_ar: string, summary_en: string}
     */
    public function notificationData(PropertyRequest $request): array
    {
        $summary = $this->for($request);

        return ['summary_ar' => $summary['ar'], 'summary_en' => $summary['en']];
    }

    private static function compose(?string $type, ?string $purpose, ?string $region, string $in, string $fallback): string
    {
        $text = implode(' ', array_filter([$type, $purpose], static fn (?string $part): bool => $part !== null && $part !== ''));
        if ($region !== null && $region !== '') {
            $text = trim($text.' '.$in.' '.$region);
        }

        return $text === '' ? $fallback : $text;
    }
}
