<?php

namespace Modules\Identity\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Identity\Infrastructure\Persistence\Models\User;

/** @extends Factory<User> */
class UserFactory extends Factory
{
    protected $model = User::class;

    public function definition(): array
    {
        return [
            'phone' => '+963944'.fake()->unique()->numerify('######'),
            'display_name' => fake()->name(), 'email' => null, 'preferred_language' => 'ar',
            'status' => 'active', 'requested_account_types' => ['individual'],
            'marketing_opt_in' => false, 'phone_verified_at' => now(),
        ];
    }
}
