<?php

namespace Modules\Audit\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Audit\Infrastructure\Persistence\Models\SensitiveAccessLog;

/** @extends Factory<SensitiveAccessLog> */
class SensitiveAccessLogFactory extends Factory
{
    protected $model = SensitiveAccessLog::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'actor_type' => 'staff',
            'actor_id' => fake()->uuid(),
            'target_type' => 'customer',
            'target_id' => fake()->uuid(),
            'field' => 'phone',
            'purpose' => 'Authorized assigned follow-up',
            'request_id' => fake()->uuid(),
            'metadata' => [],
            'occurred_at' => now(),
        ];
    }
}
