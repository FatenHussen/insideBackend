<?php

namespace Modules\Notifications\Domain\Contracts;

/**
 * Push provider boundary. Firebase Cloud Messaging is bound only when
 * `notifications.push` selects it and its credentials parse (GAP-008);
 * otherwise the default binding reports that nothing was sent rather than
 * pretending delivery succeeded.
 */
interface PushGateway
{
    public function isConfigured(): bool;

    /**
     * @param  list<array{platform: string, token: string}>  $devices
     * @param  array<string, scalar|null>  $data
     * @return array{sent: bool, reference: string|null, error: string|null}
     */
    public function send(array $devices, string $title, string $body, array $data): array;
}
