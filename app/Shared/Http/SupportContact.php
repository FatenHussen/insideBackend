<?php

namespace App\Shared\Http;

/**
 * The INSIDE support channels behind the «المساعدة والدعم» tiles and the
 * contact-support buttons (Figma 1:7327). Values come from configuration;
 * an unset one is null and the app hides its tile. No number is invented.
 */
final class SupportContact
{
    /** @return array{phone: string|null, whatsapp: string|null, whatsapp_url: string|null, email: string|null, hours_ar: string|null, hours_en: string|null} */
    public static function toArray(): array
    {
        $phone = self::configured('inside.contact.phone');
        $whatsapp = self::configured('inside.contact.whatsapp');
        $digits = $whatsapp === null ? '' : (string) preg_replace('/\D+/', '', $whatsapp);

        return [
            'phone' => $phone,
            'whatsapp' => $whatsapp,
            'whatsapp_url' => $digits === '' ? null : 'https://wa.me/'.$digits,
            'email' => self::configured('inside.contact.email'),
            'hours_ar' => self::configured('inside.contact.hours_ar'),
            'hours_en' => self::configured('inside.contact.hours_en'),
        ];
    }

    private static function configured(string $key): ?string
    {
        $value = config($key);

        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }
}
