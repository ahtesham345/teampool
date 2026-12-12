<?php

declare(strict_types=1);

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<\App\Models\Pool> */
class PoolFactory extends Factory
{
    public function definition(): array
    {
        return ['name' => fake()->city().' Rowing Club'];
    }
}
