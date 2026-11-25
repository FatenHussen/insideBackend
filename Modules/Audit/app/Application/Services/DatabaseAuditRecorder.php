<?php

namespace Modules\Audit\Application\Services;

use App\Shared\Contracts\AuditRecorder;
use App\Shared\Http\ApiResponse;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Modules\Audit\Infrastructure\Persistence\Models\AuditLog;

final class DatabaseAuditRecorder implements AuditRecorder
{
    public function __construct(private readonly AuditSanitizer $sanitizer) {}

    public function record(string $event, ?Authenticatable $actor = null, ?string $targetType = null, ?string $targetId = null, array $metadata = [], array $before = [], array $after = []): void
    {
        if (! preg_match('/^[a-zA-Z][a-zA-Z0-9_.:-]{0,119}$/', $event)) {
            throw new InvalidArgumentException('Invalid audit event identifier.');
        }

        $actorId = $actor?->getAuthIdentifier();

        if ($actorId !== null && ! Str::isUuid((string) $actorId)) {
            throw new InvalidArgumentException('Audit actors require UUID identifiers.');
        }

        if ($targetId !== null && ! Str::isUuid($targetId)) {
            throw new InvalidArgumentException('Audit targets require UUID identifiers.');
        }

        $actorType = $actor instanceof Model ? $actor->getMorphClass() : ($actor !== null ? $actor::class : null);

        $record = new AuditLog;
        $record->forceFill([
            'event_type' => $event,
            'actor_type' => $actorType,
            'actor_id' => $actorId,
            'target_type' => $targetType,
            'target_id' => $targetId,
            'request_id' => app()->runningInConsole() && ! app()->runningUnitTests() ? null : ApiResponse::requestId(request()),
            'metadata' => $this->sanitizer->sanitize($metadata),
            'before_values' => $this->sanitizer->sanitize($before),
            'after_values' => $this->sanitizer->sanitize($after),
            'occurred_at' => now(),
        ])->save();
    }
}
