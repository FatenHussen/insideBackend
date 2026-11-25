<?php

namespace Modules\Identity\Infrastructure\Integrations;

use Modules\Identity\Domain\Contracts\SmsProviderInterface;
use RuntimeException;

final class UnavailableSmsProvider implements SmsProviderInterface
{
    public function sendVerificationCode(string $phone, string $code): void
    {
        throw new RuntimeException('SMS provider has not been configured');
    }
}
