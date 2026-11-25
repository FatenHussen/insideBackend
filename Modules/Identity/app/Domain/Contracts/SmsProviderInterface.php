<?php

namespace Modules\Identity\Domain\Contracts;

interface SmsProviderInterface
{
    public function sendVerificationCode(string $phone, string $code): void;
}
