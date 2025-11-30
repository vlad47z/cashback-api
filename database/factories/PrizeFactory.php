<?php

namespace Database\Factories;

use App\Models\Partner;
use App\Models\Prize;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Prize>
 */
class PrizeFactory extends Factory
{
    protected $model = Prize::class;

    public function definition(): array
    {
        return [
            'partner_id' => Partner::factory(),
            'name' => fake()->words(3, true),
            'description' => fake()->sentence(),
            'code' => fake()->unique()->regexify('[A-Z]{3}-[0-9]{3}'),
            'is_claimed' => false,
        ];
    }

    public function claimed(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_claimed' => true,
        ]);
    }
}
