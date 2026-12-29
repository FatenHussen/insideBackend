<?php

namespace Modules\Notifications\Domain;

/**
 * Answers a notification carries as buttons, in the inbox list and, where the
 * platform supports it, on the push itself (FR-NTF-02 AC-1).
 *
 * - `listing.availability_question`: the key is the `answer` posted to the
 *   listing's availability endpoint.
 * - `request.continuation_question` («ما زلت تبحث؟», Figma 1:10538): `yes`
 *   posts `still_searching = true` to the request's continuation endpoint;
 *   `found` closes the request through its close endpoint with a found
 *   reason (`found_via_inside` or `found_elsewhere`, which the app asks);
 *   `close` posts `still_searching = false`, closing it as no longer
 *   searching.
 */
final class NotificationActions
{
    /** @var array<string, list<array{key: string, label_ar: string, label_en: string}>> */
    private const ACTIONS = [
        'listing.availability_question' => [
            ['key' => 'available', 'label_ar' => 'متاح', 'label_en' => 'Available'],
            ['key' => 'sold', 'label_ar' => 'بيع', 'label_en' => 'Sold'],
            ['key' => 'rented', 'label_ar' => 'أُجّر', 'label_en' => 'Rented'],
        ],
        'request.continuation_question' => [
            ['key' => 'yes', 'label_ar' => 'إي، لسا عم دوّر', 'label_en' => 'Yes, still searching'],
            ['key' => 'found', 'label_ar' => 'لقيت عقار', 'label_en' => 'I found a property'],
            ['key' => 'close', 'label_ar' => 'ما عاد بدي، سكّر الطلب', 'label_en' => 'No longer needed, close the request'],
        ],
    ];

    /** @return list<array{key: string, label_ar: string, label_en: string}> */
    public static function for(string $type): array
    {
        return self::ACTIONS[$type] ?? [];
    }
}
