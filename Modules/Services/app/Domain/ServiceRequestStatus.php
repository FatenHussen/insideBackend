<?php

namespace Modules\Services\Domain;

/**
 * FR-SRV-02 AC-1 / STATE_TRANSITIONS "Services": new → contacted → scheduled
 * → executed, with cancellation possible from any open state. Executed and
 * cancelled are terminal.
 */
enum ServiceRequestStatus: string
{
    case New = 'new';
    case Contacted = 'contacted';
    case Scheduled = 'scheduled';
    case Executed = 'executed';
    case Cancelled = 'cancelled';

    /** @return list<self> */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::New => [self::Contacted, self::Cancelled],
            self::Contacted => [self::Scheduled, self::Cancelled],
            self::Scheduled => [self::Executed, self::Cancelled],
            self::Executed, self::Cancelled => [],
        };
    }

    public function canTransitionTo(self $target): bool
    {
        return in_array($target, $this->allowedTransitions(), true);
    }

    public function isTerminal(): bool
    {
        return $this === self::Executed || $this === self::Cancelled;
    }

    public function labelAr(): string
    {
        return match ($this) {
            self::New => 'جديد',
            self::Contacted => 'تم التواصل',
            self::Scheduled => 'مجدول',
            self::Executed => 'منفّذ',
            self::Cancelled => 'ملغى',
        };
    }

    public function labelEn(): string
    {
        return match ($this) {
            self::New => 'New',
            self::Contacted => 'Contacted',
            self::Scheduled => 'Scheduled',
            self::Executed => 'Executed',
            self::Cancelled => 'Cancelled',
        };
    }

    /** The end of the status notice title, as in «طلب تصوير احترافي أصبح مجدولاً». */
    public function noticeAr(): string
    {
        return match ($this) {
            self::New => 'وصلنا',
            self::Contacted => 'قيد التنسيق',
            self::Scheduled => 'أصبح مجدولاً',
            self::Executed => 'تم تنفيذه',
            self::Cancelled => 'أُلغي',
        };
    }

    public function noticeEn(): string
    {
        return match ($this) {
            self::New => 'was received',
            self::Contacted => 'is being arranged',
            self::Scheduled => 'is now scheduled',
            self::Executed => 'is done',
            self::Cancelled => 'was cancelled',
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(fn (self $status): string => $status->value, self::cases());
    }

    /** @return list<string> */
    public static function openValues(): array
    {
        return [self::New->value, self::Contacted->value, self::Scheduled->value];
    }
}
