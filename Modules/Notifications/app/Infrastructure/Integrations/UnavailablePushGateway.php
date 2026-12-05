<?php

namespace Modules\Notifications\Infrastructure\Integrations;

use Modules\Notifications\Domain\Contracts\PushGateway;

/**
 * Default push binding until an official provider is integrated (GAP-008).
 * The inbox notification still exists; only the push channel is skipped.
 */
final class UnavailablePushGateway implements PushGateway
{
    public function isConfigured(): bool
    {
        return false;
    }

    public function send(array $devices, string $title, string $body, array $data): array
    {
        return ['sent' => false, 'reference' => null, 'error' => 'provider_not_configured'];
    }
}
