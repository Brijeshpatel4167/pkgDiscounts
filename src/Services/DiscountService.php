<?php

namespace PkgDiscounts\Services;

use Illuminate\Database\DatabaseManager;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use PkgDiscounts\Events\DiscountApplied;
use PkgDiscounts\Models\Discount;
use PkgDiscounts\Models\DiscountAudit;
use PkgDiscounts\Models\UserDiscount;

class DiscountService
{
    public function __construct(
        private DatabaseManager $database
    ) {}

    public function assignDiscount(int $userId, int $discountId, ?int $usageLimit = null): UserDiscount
    {
        $userDiscount = UserDiscount::create([
            'user_id' => $userId,
            'discount_id' => $discountId,
            'usage_limit' => $usageLimit,
            'assigned_at' => now(),
        ]);

        event(new \PkgDiscounts\Events\DiscountAssigned($userDiscount));

        return $userDiscount;
    }

    public function revokeDiscount(int $userId, int $discountId): bool
    {
        $userDiscount = UserDiscount::where('user_id', $userId)
            ->where('discount_id', $discountId)
            ->whereNull('revoked_at')
            ->first();

        if (!$userDiscount) {
            return false;
        }

        $userDiscount->update([
            'revoked_at' => now(),
        ]);

        event(new \PkgDiscounts\Events\DiscountRevoked($userDiscount));

        return true;
    }

    public function eligibleFor(int $userId): Collection
    {
        return UserDiscount::with('discount')
            ->where('user_id', $userId)
            ->whereNull('revoked_at')
            ->whereHas('discount', function ($query) {
                $query->where('is_active', true)
                    ->where(function ($q) {
                        $q->whereNull('expires_at')
                            ->orWhere('expires_at', '>', now());
                    })
                    ->where(function ($q) {
                        $q->whereNull('starts_at')
                            ->orWhere('starts_at', '<=', now());
                    });
            })
            ->get()
            ->filter(function (UserDiscount $userDiscount) {
                return $userDiscount->canUse() && 
                       $userDiscount->discount->isActive() &&
                       !$userDiscount->discount->hasReachedUsageLimit();
            });
    }

    public function apply(int $userId, float $originalAmount, ?string $transactionId = null): DiscountApplicationResult
    {
        return $this->database->transaction(function () use ($userId, $originalAmount, $transactionId) {
            $eligibleDiscounts = $this->eligibleFor($userId);
            
            if ($eligibleDiscounts->isEmpty()) {
                return new DiscountApplicationResult(
                    originalAmount: $originalAmount,
                    finalAmount: $originalAmount,
                    discountAmount: 0.0,
                    appliedDiscounts: collect()
                );
            }

            $sortedDiscounts = $this->sortDiscountsForStacking($eligibleDiscounts);
            $applicationResult = $this->calculateDiscounts($originalAmount, $sortedDiscounts);

            // Lock and update usage counts
            $this->updateUsageCounts($eligibleDiscounts->pluck('id'));

            // Create audit record
            $audit = DiscountAudit::create([
                'user_id' => $userId,
                'discount_id' => $sortedDiscounts->first()->discount_id ?? null,
                'original_amount' => $originalAmount,
                'discount_amount' => $applicationResult->discountAmount,
                'final_amount' => $applicationResult->finalAmount,
                'transaction_id' => $transactionId,
                'applied_discounts' => $applicationResult->appliedDiscounts->toArray(),
                'applied_at' => now(),
            ]);

            event(new DiscountApplied($audit));

            return $applicationResult;
        });
    }

    private function sortDiscountsForStacking(Collection $discounts): Collection
    {
        $stackingOrder = config('discounts.stacking.order', 'percentage_first');

        return match ($stackingOrder) {
            'percentage_first' => $discounts->sortByDesc(function (UserDiscount $userDiscount) {
                return $userDiscount->discount->type === 'percentage' ? 1 : 0;
            }),
            'fixed_first' => $discounts->sortBy(function (UserDiscount $userDiscount) {
                return $userDiscount->discount->type === 'percentage' ? 1 : 0;
            }),
            default => $discounts,
        };
    }

    private function calculateDiscounts(float $originalAmount, Collection $discounts): DiscountApplicationResult
    {
        $currentAmount = $originalAmount;
        $appliedDiscounts = collect();
        $totalDiscount = 0.0;
        $maxPercentageCap = config('discounts.stacking.max_percentage_cap', 80);

        foreach ($discounts as $userDiscount) {
            $discount = $userDiscount->discount;
            $discountValue = $this->calculateSingleDiscount($currentAmount, $discount);

            // Apply percentage cap
            if ($discount->type === 'percentage') {
                $currentPercentageDiscount = ($totalDiscount + $discountValue) / $originalAmount * 100;
                if ($currentPercentageDiscount > $maxPercentageCap) {
                    $discountValue = ($maxPercentageCap / 100 * $originalAmount) - $totalDiscount;
                    if ($discountValue <= 0) {
                        continue;
                    }
                }
            }

            $currentAmount -= $discountValue;
            $totalDiscount += $discountValue;

            $appliedDiscounts->push([
                'discount_id' => $discount->id,
                'discount_code' => $discount->code,
                'type' => $discount->type,
                'value' => $discount->value,
                'applied_amount' => $discountValue,
            ]);

            if ($currentAmount <= 0) {
                $currentAmount = 0;
                break;
            }
        }

        $currentAmount = $this->roundAmount($currentAmount);

        return new DiscountApplicationResult(
            originalAmount: $originalAmount,
            finalAmount: $currentAmount,
            discountAmount: $totalDiscount,
            appliedDiscounts: $appliedDiscounts
        );
    }

    private function calculateSingleDiscount(float $amount, Discount $discount): float
    {
        return match ($discount->type) {
            'percentage' => $this->roundAmount($amount * ($discount->value / 100)),
            'fixed' => min($discount->value, $amount),
            default => 0.0,
        };
    }

    private function roundAmount(float $amount): float
    {
        $precision = config('discounts.rounding.precision', 2);
        $mode = config('discounts.rounding.mode', 'nearest');

        return match ($mode) {
            'up' => ceil($amount * pow(10, $precision)) / pow(10, $precision),
            'down' => floor($amount * pow(10, $precision)) / pow(10, $precision),
            default => round($amount, $precision),
        };
    }

    private function updateUsageCounts(Collection $userDiscountIds): void
    {
        if ($userDiscountIds->isEmpty()) {
            return;
        }

        // Lock and increment usage counts
        UserDiscount::whereIn('id', $userDiscountIds)
            ->lockForUpdate()
            ->get()
            ->each(function (UserDiscount $userDiscount) {
                $userDiscount->incrementUsage();
                $userDiscount->discount->incrementUsage();
            });
    }
}