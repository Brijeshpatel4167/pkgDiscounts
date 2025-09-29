<?php

namespace PkgDiscounts\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use PkgDiscounts\Models\DiscountAudit;

class DiscountApplied
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public DiscountAudit $audit
    ) {}
}