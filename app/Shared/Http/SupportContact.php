<?php

namespace App\Shared\Http;

use App\Shared\Contracts\SupportContactSource;

/**
 * The INSIDE support channels behind the «المساعدة والدعم» tiles and the
 * contact-support buttons (Figma 1:7327). The team sets them from the
 * dashboard; a channel left empty there comes from configuration, and an
 * unset one is null so the app hides its tile. No number is invented.
 */
final class SupportContact
{
    /** @return array{phone: string|null, whatsapp: string|null, whatsapp_url: string|null, email: string|null, hours_ar: string|null, hours_en: string|null} */
    public static function toArray(): array
    {
        $stored = app()->bound(SupportContactSource::class) ? app(SupportContactSource::class)->stored() : [];
        $value = fn (string $field, string $configKey): ?string => $stored[$field] ?? self::configured($configKey);

        $whatsapp = $value('whatsapp', 'inside.contact.whatsapp');
        $digits = $whatsapp === null ? '' : (string) preg_replace('/\D+/', '', $whatsapp);

        return [
            'phone' => $value('phone', 'inside.contact.phone'),
            'whatsapp' => $whatsapp,
            'whatsapp_url' => $digits === '' ? null : 'https://wa.me/'.$digits,
            'email' => $value('email', 'inside.contact.email'),
            'hours_ar' => $value('hours_ar', 'inside.contact.hours_ar'),
            'hours_en' => $value('hours_en', 'inside.contact.hours_en'),
        ];
    }

    private static function configured(string $key): ?string
    {
        $value = config($key);

        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }
}
