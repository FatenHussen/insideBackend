<?php

namespace Modules\Audit\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Audit\Infrastructure\Persistence\Models\AuditLog;

/** @extends Factory<AuditLog> */
class AuditLogFactory extends Factory
{
    protected $model = AuditLog::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'event_type' => 'staff.login.success',
            'actor_type' => 'staff',
            'actor_id' => fake()->uuid(),
            'target_type' => null,
            'target_id' => null,
            'request_id' => fake()->uuid(),
            'metadata' => [],
            'before_values' => [],
            'after_values' => [],
            'occurred_at' => now(),
        ];
    }
}
