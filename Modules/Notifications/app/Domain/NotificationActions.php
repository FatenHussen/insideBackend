<?php

namespace Modules\Notifications\Domain;

/**
 * Answers a notification carries as buttons, in the inbox list and, where the
 * platform supports it, on the push itself (FR-NTF-02 AC-1).
 *
 * - `listing.availability_question`: the key is the `answer` posted to the
 *   listing's availability endpoint.
 * - `request.continuation_question`: the app posts `still_searching = true`
 *   for `yes` and `false` for `no` to the request's continuation endpoint;
 *   `no` closes the request.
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
            ['key' => 'yes', 'label_ar' => 'نعم، ما زلت أبحث', 'label_en' => 'Yes, still searching'],
            ['key' => 'no', 'label_ar' => 'لا، أغلق الطلب', 'label_en' => 'No, close the request'],
        ],
    ];

    /** @return list<array{key: string, label_ar: string, label_en: string}> */
    public static function for(string $type): array
    {
        return self::ACTIONS[$type] ?? [];
    }
}
