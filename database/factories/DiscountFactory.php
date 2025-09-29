<?php

namespace PkgDiscounts\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use PkgDiscounts\Models\Discount;

class DiscountFactory extends Factory
{
    protected $model = Discount::class;

    public function definition(): array
    {
        return [
            'name' => $this->faker->words(3, true),
            'code' => $this->faker->unique()->regexify('[A-Z0-9]{8}'),
            'type' => $this->faker->randomElement(['percentage', 'fixed']),
            'value' => $this->faker->randomFloat(2, 1, 50),
            'max_uses' => $this->faker->numberBetween(10, 100),
            'uses' => 0,
            'starts_at' => now()->subDays(1),
            'expires_at' => now()->addDays(30),
            'is_active' => true,
            'metadata' => null,
        ];
    }

    public function percentage(): self
    {
        return $this->state([
            'type' => 'percentage',
            'value' => $this->faker->randomFloat(2, 1, 100),
        ]);
    }

    public function fixed(): self
    {
        return $this->state([
            'type' => 'fixed',
            'value' => $this->faker->randomFloat(2, 1, 100),
        ]);
    }

    public function inactive(): self
    {
        return $this->state([
            'is_active' => false,
        ]);
    }

    public function expired(): self
    {
        return $this->state([
            'expires_at' => now()->subDays(1),
        ]);
    }

    public function future(): self
    {
        return $this->state([
            'starts_at' => now()->addDays(1),
        ]);
    }
}