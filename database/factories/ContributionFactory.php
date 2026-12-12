<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\ContributionStatus;
use App\Models\Pool;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<\App\Models\Contribution> */
class ContributionFactory extends Factory
{
    public function definition(): array
    {
        return [
            'reference' => 'c_'.Str::lower(Str::random(16)),
            'pool_id' => Pool::factory(),
            'user_id' => User::factory(),
            'amount_cents' => fake()->numberBetween(100, 10000),
            'status' => ContributionStatus::Pending,
        ];
    }

    public function paid(): static
    {
        return $this->state(['status' => ContributionStatus::Paid, 'paid_at' => now()]);
    }

    public function refunded(): static
    {
        return $this->state(['status' => ContributionStatus::Refunded, 'refunded_at' => now()]);
    }
}
