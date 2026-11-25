<?php

namespace Modules\Identity\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<\Modules\Identity\Infrastructure\Persistence\Models\StaffUser> */
class StaffUserFactory extends Factory
{
    /**
     * The name of the factory's corresponding model.
     */
    protected $model = \Modules\Identity\Infrastructure\Persistence\Models\StaffUser::class;

    /**
     * Define the model's default state.
     */
    public function definition(): array
    {
        return [
            'username' => fake()->unique()->userName(),
            'full_name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'password' => 'Testing-Staff-Password-42!',
            'status' => 'active',
        ];
    }
}

