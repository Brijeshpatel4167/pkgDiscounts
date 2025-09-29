<?php

namespace PkgDiscounts\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use PkgDiscounts\Models\UserDiscount;

class UserDiscountFactory extends Factory
{
    protected $model = UserDiscount::class;

    public function definition(): array
    {
        return [
            'user_id' => \App\Models\User::factory(),
            'discount_id' => \PkgDiscounts\Models\Discount::factory(),
            'usage_count' => 0,
            'usage_limit' => $this->faker->numberBetween(1, 10),
            'assigned_at' => now(),
            'revoked_at' => null,
        ];
    }

    public function revoked(): self
    {
        return $this->state([
            'revoked_at' => now(),
        ]);
    }
}