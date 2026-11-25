<?php

namespace Modules\Identity\Application\Services;

use Illuminate\Validation\ValidationException;
use libphonenumber\NumberParseException;
use libphonenumber\PhoneNumberFormat;
use libphonenumber\PhoneNumberUtil;

final class PhoneNormalizer
{
    public function normalize(string $input): string
    {
        try {
            $utility = PhoneNumberUtil::getInstance();
            $number = $utility->parse($input, 'SY');
            if (! $utility->isValidNumber($number) || $number->hasExtension()) {
                throw ValidationException::withMessages(['phone' => 'A valid international phone number is required.']);
            }

            return $utility->format($number, PhoneNumberFormat::E164);
        } catch (NumberParseException) {
            throw ValidationException::withMessages(['phone' => 'A valid international phone number is required.']);
        }
    }
}
