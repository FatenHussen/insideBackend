<?php

namespace Modules\Identity\Tests\Support;

use Modules\Identity\Domain\Contracts\SmsProviderInterface;

final class FakeSmsProvider implements SmsProviderInterface
{
    /** @var array<string, string> */
    public array $codes = [];

    public function sendVerificationCode(string $phone, string $code): void
    {
        $this->codes[$phone] = $code;
    }

    public function codeFor(string $phone): string
    {
        return $this->codes[$phone];
    }
}
