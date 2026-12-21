<?php

namespace App\Shared\Http;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Every dashboard list accepts `per_page` (1–100); a list keeps its own
 * default page size when the client sends none.
 */
final class PageSize
{
    public const MAX = 100;

    /** @throws ValidationException */
    public static function from(Request $request, int $default): int
    {
        /** @var array{per_page?: int|string} $validated */
        $validated = Validator::make($request->query(), [
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:'.self::MAX],
        ])->validate();

        return (int) ($validated['per_page'] ?? $default);
    }
}
