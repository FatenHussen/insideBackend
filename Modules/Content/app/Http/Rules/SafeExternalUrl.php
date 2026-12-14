<?php

namespace Modules\Content\Http\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * An external banner link must be an absolute https URL with a host and no
 * embedded credentials. Every other scheme (javascript:, data:, http:, file:,
 * intent: and so on), protocol-relative URLs and control characters are
 * rejected, so a banner can never run script or downgrade to plain http.
 */
final class SafeExternalUrl implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || $value === '' || preg_match('/[\x00-\x20\x7F]/', $value) === 1) {
            $fail('The :attribute must be a valid https URL.');

            return;
        }

        $parts = parse_url($value);

        if ($parts === false
            || strtolower($parts['scheme'] ?? '') !== 'https'
            || ! str_starts_with(strtolower($value), 'https://')
            || ($parts['host'] ?? '') === ''
            || isset($parts['user'])
            || isset($parts['pass'])
            || filter_var($value, FILTER_VALIDATE_URL) === false) {
            $fail('The :attribute must be a valid https URL.');
        }
    }
}
