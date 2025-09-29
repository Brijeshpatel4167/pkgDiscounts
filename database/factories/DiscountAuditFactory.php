<?php

namespace PkgDiscounts\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use PkgDiscounts\Models\DiscountAudit;

class DiscountAuditFactory extends Factory
{
    protected $model = DiscountAudit::class;

    public function definition(): array
    {
        return [
            'user_id' => \App\Models\User::factory(),
            'discount_id' => \PkgDiscounts\Models\Discount::factory(),
            'original_amount' => $this->faker->randomFloat(2, 10, 1000),
            'discount_amount' => $this->faker->randomFloat(2, 1, 100),
            'final_amount' => $this->faker->randomFloat(2, 1, 1000),
            'transaction_id' => $this->faker->uuid,
            'applied_discounts' => [],
            'applied_at' => now(),
        ];
    }
}