<?php

namespace Modules\Payments\Domain;

/**
 * What the provider says about one payment, from a callback or a status
 * query. `status` is normalised to succeeded, failed, cancelled or pending;
 * `payload` is the verified notification as received, without secrets.
 */
final readonly class GatewayReport
{
    public const SUCCEEDED = 'succeeded';

    public const FAILED = 'failed';

    public const CANCELLED = 'cancelled';

    public const PENDING = 'pending';

    /** @param array<string, mixed> $payload */
    public function __construct(
        public string $gatewayReference,
        public string $status,
        public ?string $amount,
        public ?string $currency,
        public array $payload,
        public ?string $failureReason = null,
    ) {}
}
