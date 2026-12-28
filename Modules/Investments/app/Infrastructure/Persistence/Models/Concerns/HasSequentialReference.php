<?php

namespace Modules\Investments\Infrastructure\Persistence\Models\Concerns;

/**
 * The short sequential number shown on the screens («PRJ-0031», «OPP-0014»,
 * «INT-0387»), assigned as the report numbers are: the highest number so far
 * plus one, read under a lock inside the creating transaction. Deleted rows
 * keep their number, so it is never reused.
 *
 * The using model defines `REFERENCE_PREFIX`.
 */
trait HasSequentialReference
{
    public static function referenceFor(int $number): string
    {
        return static::REFERENCE_PREFIX.str_pad((string) $number, 4, '0', STR_PAD_LEFT);
    }

    /**
     * Call inside a transaction, before the row is saved.
     *
     * @return array{reference_number: int, reference: string}
     */
    public static function nextReference(): array
    {
        $number = ((int) static::query()->withoutGlobalScopes()->lockForUpdate()->max('reference_number')) + 1;

        return ['reference_number' => $number, 'reference' => static::referenceFor($number)];
    }
}
