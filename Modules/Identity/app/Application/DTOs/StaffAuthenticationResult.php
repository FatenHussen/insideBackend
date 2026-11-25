<?php

namespace Modules\Identity\Application\DTOs;

use LogicException;
use Modules\Identity\Infrastructure\Persistence\Models\StaffUser;

final readonly class StaffAuthenticationResult
{
    /** @param array<int, string> $recoveryCodes */
    private function __construct(public ?StaffUser $identity, public bool $invalid, public ?int $retryAfter, public array $recoveryCodes = []) {}

    public static function locked(int $retryAfter): self
    {
        return new self(null, false, $retryAfter);
    }

    public static function failed(?StaffUser $identity = null): self
    {
        return new self($identity, true, null);
    }

    /** @param array<int, string> $recoveryCodes */
    public static function verified(StaffUser $identity, array $recoveryCodes = []): self
    {
        return new self($identity, false, null, $recoveryCodes);
    }

    public function staff(): StaffUser
    {
        if ($this->identity === null || $this->invalid || $this->retryAfter !== null) {
            throw new LogicException('Authentication result is not verified.');
        }

        return $this->identity;
    }
}
