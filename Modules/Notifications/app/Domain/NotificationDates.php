<?php

namespace Modules\Notifications\Domain;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Dates as the approved notification screens write them: «31 كانون الأول»,
 * with the Levantine month names the app uses, and the year only when it is
 * not the current one.
 */
final class NotificationDates
{
    private const MONTHS_AR = [
        1 => 'كانون الثاني', 2 => 'شباط', 3 => 'آذار', 4 => 'نيسان', 5 => 'أيار', 6 => 'حزيران',
        7 => 'تموز', 8 => 'آب', 9 => 'أيلول', 10 => 'تشرين الأول', 11 => 'تشرين الثاني', 12 => 'كانون الأول',
    ];

    /** @return array{ar: string, en: string} */
    public static function dayMonth(CarbonInterface $date, ?CarbonInterface $now = null): array
    {
        $withYear = $date->year !== ($now ?? CarbonImmutable::now())->year;

        return [
            'ar' => $date->day.' '.self::MONTHS_AR[$date->month].($withYear ? ' '.$date->year : ''),
            'en' => $date->day.' '.$date->copy()->locale('en')->monthName.($withYear ? ' '.$date->year : ''),
        ];
    }
}
