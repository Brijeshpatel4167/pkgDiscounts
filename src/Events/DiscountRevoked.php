<?php

namespace PkgDiscounts\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use PkgDiscounts\Models\UserDiscount;

class DiscountRevoked
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public UserDiscount $userDiscount
    ) {}
}