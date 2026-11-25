<?php

namespace Modules\Identity\Domain\Contracts;

interface AuthenticationSettings
{
    /** @return array<string, int|array<int, string>> */
    public function all(): array;
}
