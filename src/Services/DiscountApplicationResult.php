<?php

namespace PkgDiscounts\Services;

use Illuminate\Support\Collection;

class DiscountApplicationResult
{
    public function __construct(
        public float $originalAmount,
        public float $finalAmount,
        public float $discountAmount,
        public Collection $appliedDiscounts
    ) {}

    public function getSavingsPercentage(): float
    {
        if ($this->originalAmount === 0.0) {
            return 0.0;
        }

        return ($this->discountAmount / $this->originalAmount) * 100;
    }
}