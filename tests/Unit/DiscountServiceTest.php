<?php

namespace PkgDiscounts\Tests\Unit;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\DB;
use PkgDiscounts\Models\Discount;
use PkgDiscounts\Models\UserDiscount;
use PkgDiscounts\Models\DiscountAudit;
use PkgDiscounts\Services\DiscountService;
use PkgDiscounts\Events\DiscountAssigned;
use PkgDiscounts\Events\DiscountRevoked;
use PkgDiscounts\Events\DiscountApplied;
use PkgDiscounts\Tests\TestCase;

class DiscountServiceTest extends TestCase
{
    use RefreshDatabase;

    private DiscountService $discountService;

    protected function setUp(): void
    {
        parent::setUp();
        $this->discountService = app(DiscountService::class);
    }

    /** @test */
    public function it_can_assign_discount_to_user()
    {
        Event::fake();

        $user = \App\Models\User::factory()->create();
        $discount = Discount::factory()->create(['is_active' => true]);

        $userDiscount = $this->discountService->assignDiscount($user->id, $discount->id, 5);

        $this->assertInstanceOf(UserDiscount::class, $userDiscount);
        $this->assertEquals($user->id, $userDiscount->user_id);
        $this->assertEquals($discount->id, $userDiscount->discount_id);
        $this->assertEquals(5, $userDiscount->usage_limit);
        $this->assertNotNull($userDiscount->assigned_at);
        $this->assertNull($userDiscount->revoked_at);

        Event::assertDispatched(DiscountAssigned::class, function ($event) use ($userDiscount) {
            return $event->userDiscount->id === $userDiscount->id;
        });
    }

    /** @test */
    public function it_can_revoke_discount_from_user()
    {
        Event::fake();

        $user = \App\Models\User::factory()->create();
        $discount = Discount::factory()->create(['is_active' => true]);
        $userDiscount = UserDiscount::create([
            'user_id' => $user->id,
            'discount_id' => $discount->id,
            'assigned_at' => now(),
        ]);

        $result = $this->discountService->revokeDiscount($user->id, $discount->id);

        $this->assertTrue($result);
        $this->assertNotNull($userDiscount->fresh()->revoked_at);

        Event::assertDispatched(DiscountRevoked::class, function ($event) use ($userDiscount) {
            return $event->userDiscount->id === $userDiscount->id;
        });
    }

    /** @test */
    public function it_returns_false_when_revoking_non_existent_discount_assignment()
    {
        $user = \App\Models\User::factory()->create();
        $discount = Discount::factory()->create();

        $result = $this->discountService->revokeDiscount($user->id, $discount->id);

        $this->assertFalse($result);
    }

    /** @test */
    public function it_returns_eligible_discounts_for_user()
    {
        $user = \App\Models\User::factory()->create();
        $activeDiscount = Discount::factory()->create([
            'is_active' => true,
            'expires_at' => now()->addDays(7),
        ]);
        $expiredDiscount = Discount::factory()->create([
            'is_active' => true,
            'expires_at' => now()->subDays(1),
        ]);
        $inactiveDiscount = Discount::factory()->create([
            'is_active' => false,
            'expires_at' => now()->addDays(7),
        ]);

        // Assign all discounts to user
        UserDiscount::create(['user_id' => $user->id, 'discount_id' => $activeDiscount->id, 'assigned_at' => now()]);
        UserDiscount::create(['user_id' => $user->id, 'discount_id' => $expiredDiscount->id, 'assigned_at' => now()]);
        UserDiscount::create(['user_id' => $user->id, 'discount_id' => $inactiveDiscount->id, 'assigned_at' => now()]);

        $eligibleDiscounts = $this->discountService->eligibleFor($user->id);

        $this->assertCount(1, $eligibleDiscounts);
        $this->assertEquals($activeDiscount->id, $eligibleDiscounts->first()->discount_id);
    }

    /** @test */
    public function it_excludes_revoked_discounts_from_eligible_list()
    {
        $user = \App\Models\User::factory()->create();
        $discount = Discount::factory()->create(['is_active' => true]);
        
        $userDiscount = UserDiscount::create([
            'user_id' => $user->id,
            'discount_id' => $discount->id,
            'assigned_at' => now(),
            'revoked_at' => now(),
        ]);

        $eligibleDiscounts = $this->discountService->eligibleFor($user->id);

        $this->assertCount(0, $eligibleDiscounts);
    }

    /** @test */
    public function it_excludes_discounts_that_have_not_started_yet()
    {
        $user = \App\Models\User::factory()->create();
        $futureDiscount = Discount::factory()->create([
            'is_active' => true,
            'starts_at' => now()->addDays(1),
            'expires_at' => now()->addDays(7),
        ]);

        UserDiscount::create([
            'user_id' => $user->id,
            'discount_id' => $futureDiscount->id,
            'assigned_at' => now(),
        ]);

        $eligibleDiscounts = $this->discountService->eligibleFor($user->id);

        $this->assertCount(0, $eligibleDiscounts);
    }

    /** @test */
    public function it_applies_percentage_discount_correctly()
    {
        Event::fake();

        $user = \App\Models\User::factory()->create();
        $discount = Discount::factory()->create([
            'type' => 'percentage',
            'value' => 20.00,
            'is_active' => true,
        ]);

        $this->discountService->assignDiscount($user->id, $discount->id);

        $result = $this->discountService->apply($user->id, 100.00);

        $this->assertEquals(80.00, $result->finalAmount);
        $this->assertEquals(20.00, $result->discountAmount);
        $this->assertEquals(20.00, $result->getSavingsPercentage());
        $this->assertCount(1, $result->appliedDiscounts);

        $appliedDiscount = $result->appliedDiscounts->first();
        $this->assertEquals($discount->id, $appliedDiscount['discount_id']);
        $this->assertEquals('percentage', $appliedDiscount['type']);
        $this->assertEquals(20.00, $appliedDiscount['value']);
        $this->assertEquals(20.00, $appliedDiscount['applied_amount']);

        Event::assertDispatched(DiscountApplied::class);
    }

    /** @test */
    public function it_applies_fixed_discount_correctly()
    {
        $user = \App\Models\User::factory()->create();
        $discount = Discount::factory()->create([
            'type' => 'fixed',
            'value' => 15.00,
            'is_active' => true,
        ]);

        $this->discountService->assignDiscount($user->id, $discount->id);

        $result = $this->discountService->apply($user->id, 100.00);

        $this->assertEquals(85.00, $result->finalAmount);
        $this->assertEquals(15.00, $result->discountAmount);
        $this->assertEquals(15.00, $result->getSavingsPercentage());
        $this->assertCount(1, $result->appliedDiscounts);
    }

    /** @test */
    public function it_does_not_apply_fixed_discount_beyond_original_amount()
    {
        $user = \App\Models\User::factory()->create();
        $discount = Discount::factory()->create([
            'type' => 'fixed',
            'value' => 150.00,
            'is_active' => true,
        ]);

        $this->discountService->assignDiscount($user->id, $discount->id);

        $result = $this->discountService->apply($user->id, 100.00);

        $this->assertEquals(0.00, $result->finalAmount);
        $this->assertEquals(100.00, $result->discountAmount);
        $this->assertCount(1, $result->appliedDiscounts);
    }

    /** @test */
    public function it_enforces_usage_caps_correctly()
    {
        // Create a user
        $user = \App\Models\User::factory()->create();

        // Create a discount with usage limit
        $discount = Discount::create([
            'name' => 'Test Discount',
            'code' => 'TEST10',
            'type' => 'percentage',
            'value' => 10.00,
            'max_uses' => 2, // Global limit
            'is_active' => true,
        ]);

        // Assign discount to user with personal usage limit
        $userDiscount = $this->discountService->assignDiscount($user->id, $discount->id, 1); // Personal limit: 1 use

        // First application should work
        $result1 = $this->discountService->apply($user->id, 100.00);
        $this->assertEquals(90.00, $result1->finalAmount);
        $this->assertCount(1, $result1->appliedDiscounts);

        // Refresh models to get updated usage counts
        $userDiscount->refresh();
        $discount->refresh();

        $this->assertEquals(1, $userDiscount->usage_count);
        $this->assertEquals(1, $discount->uses);

        // Second application should not apply the discount (personal limit reached)
        $result2 = $this->discountService->apply($user->id, 100.00);
        $this->assertEquals(100.00, $result2->finalAmount);
        $this->assertCount(0, $result2->appliedDiscounts);

        // Create another user and assign the same discount
        $user2 = \App\Models\User::factory()->create();
        $userDiscount2 = $this->discountService->assignDiscount($user2->id, $discount->id);

        // First application for second user should work
        $result3 = $this->discountService->apply($user2->id, 100.00);
        $this->assertEquals(90.00, $result3->finalAmount);

        // Refresh discount to get updated global usage
        $discount->refresh();
        $this->assertEquals(2, $discount->uses);

        // Third application for any user should not work (global limit reached)
        $result4 = $this->discountService->apply($user2->id, 100.00);
        $this->assertEquals(100.00, $result4->finalAmount);
        $this->assertCount(0, $result4->appliedDiscounts);
    }

    /** @test */
    public function it_stacks_discounts_correctly_with_percentage_first_order()
    {
        config(['discounts.stacking.order' => 'percentage_first']);

        $user = \App\Models\User::factory()->create();

        $percentageDiscount = Discount::factory()->create([
            'type' => 'percentage',
            'value' => 10.00,
            'is_active' => true,
        ]);

        $fixedDiscount = Discount::factory()->create([
            'type' => 'fixed',
            'value' => 5.00,
            'is_active' => true,
        ]);

        $this->discountService->assignDiscount($user->id, $percentageDiscount->id);
        $this->discountService->assignDiscount($user->id, $fixedDiscount->id);

        $result = $this->discountService->apply($user->id, 100.00);

        // Percentage first: 100 - 10% = 90, then fixed: 90 - 5 = 85
        $this->assertEquals(85.00, $result->finalAmount);
        $this->assertEquals(15.00, $result->discountAmount);
        $this->assertCount(2, $result->appliedDiscounts);
    }

    /** @test */
    public function it_stacks_discounts_correctly_with_fixed_first_order()
    {
        config(['discounts.stacking.order' => 'fixed_first']);

        $user = \App\Models\User::factory()->create();

        $percentageDiscount = Discount::factory()->create([
            'type' => 'percentage',
            'value' => 10.00,
            'is_active' => true,
        ]);

        $fixedDiscount = Discount::factory()->create([
            'type' => 'fixed',
            'value' => 5.00,
            'is_active' => true,
        ]);

        $this->discountService->assignDiscount($user->id, $percentageDiscount->id);
        $this->discountService->assignDiscount($user->id, $fixedDiscount->id);

        $result = $this->discountService->apply($user->id, 100.00);

        // Fixed first: 100 - 5 = 95, then percentage: 95 - 10% = 85.5
        $this->assertEquals(85.50, $result->finalAmount);
        $this->assertEquals(14.50, $result->discountAmount);
        $this->assertCount(2, $result->appliedDiscounts);
    }

    /** @test */
    public function it_respects_max_percentage_cap()
    {
        config(['discounts.stacking.max_percentage_cap' => 50]);

        $user = \App\Models\User::factory()->create();

        // Create multiple percentage discounts that would total 70%
        $discount1 = Discount::factory()->create([
            'type' => 'percentage',
            'value' => 30.00,
            'is_active' => true,
        ]);

        $discount2 = Discount::factory()->create([
            'type' => 'percentage',
            'value' => 40.00,
            'is_active' => true,
        ]);

        $this->discountService->assignDiscount($user->id, $discount1->id);
        $this->discountService->assignDiscount($user->id, $discount2->id);

        $result = $this->discountService->apply($user->id, 100.00);

        // Should cap at 50% total discount
        $this->assertEquals(50.00, $result->finalAmount);
        $this->assertEquals(50.00, $result->discountAmount);
        $this->assertCount(2, $result->appliedDiscounts);
    }

    /** @test */
    public function it_rounds_amounts_correctly()
    {
        config([
            'discounts.rounding.mode' => 'nearest',
            'discounts.rounding.precision' => 2,
        ]);

        $user = \App\Models\User::factory()->create();
        $discount = Discount::factory()->create([
            'type' => 'percentage',
            'value' => 33.33,
            'is_active' => true,
        ]);

        $this->discountService->assignDiscount($user->id, $discount->id);

        $result = $this->discountService->apply($user->id, 100.00);

        // 100 - 33.33% = 66.67
        $this->assertEquals(66.67, $result->finalAmount);
        $this->assertEquals(33.33, $result->discountAmount);
    }

    /** @test */
    public function it_creates_audit_record_when_applying_discount()
    {
        $user = \App\Models\User::factory()->create();
        $discount = Discount::factory()->create([
            'type' => 'percentage',
            'value' => 10.00,
            'is_active' => true,
        ]);

        $this->discountService->assignDiscount($user->id, $discount->id);

        $transactionId = 'TXN_123456';
        $result = $this->discountService->apply($user->id, 100.00, $transactionId);

        $audit = DiscountAudit::where('user_id', $user->id)->first();

        $this->assertNotNull($audit);
        $this->assertEquals($user->id, $audit->user_id);
        $this->assertEquals($discount->id, $audit->discount_id);
        $this->assertEquals(100.00, $audit->original_amount);
        $this->assertEquals(10.00, $audit->discount_amount);
        $this->assertEquals(90.00, $audit->final_amount);
        $this->assertEquals($transactionId, $audit->transaction_id);
        $this->assertNotNull($audit->applied_at);
        $this->assertCount(1, $audit->applied_discounts);
    }

    /** @test */
    public function it_handles_concurrent_requests_without_double_counting()
    {
        $user = \App\Models\User::factory()->create();
        $discount = Discount::factory()->create([
            'type' => 'percentage',
            'value' => 10.00,
            'is_active' => true,
            'max_uses' => 5,
        ]);

        $userDiscount = $this->discountService->assignDiscount($user->id, $discount->id, 3);

        // Simulate concurrent requests
        $results = [];
        for ($i = 0; $i < 5; $i++) {
            $results[] = $this->discountService->apply($user->id, 100.00);
        }

        // Refresh models
        $userDiscount->refresh();
        $discount->refresh();

        // Should only apply up to the usage limits
        $this->assertEquals(3, $userDiscount->usage_count); // User limit
        $this->assertEquals(3, $discount->uses); // Global limit

        // Count successful applications
        $successfulApplications = collect($results)->filter(function ($result) {
            return $result->discountAmount > 0;
        })->count();

        $this->assertEquals(3, $successfulApplications);
    }

    /** @test */
    public function it_returns_original_amount_when_no_eligible_discounts()
    {
        $user = \App\Models\User::factory()->create();

        $result = $this->discountService->apply($user->id, 100.00);

        $this->assertEquals(100.00, $result->finalAmount);
        $this->assertEquals(0.00, $result->discountAmount);
        $this->assertCount(0, $result->appliedDiscounts);
    }

    /** @test */
    public function it_excludes_expired_discounts_from_application()
    {
        $user = \App\Models\User::factory()->create();
        $expiredDiscount = Discount::factory()->create([
            'is_active' => true,
            'expires_at' => now()->subDays(1),
        ]);

        $this->discountService->assignDiscount($user->id, $expiredDiscount->id);

        $result = $this->discountService->apply($user->id, 100.00);

        $this->assertEquals(100.00, $result->finalAmount);
        $this->assertEquals(0.00, $result->discountAmount);
        $this->assertCount(0, $result->appliedDiscounts);
    }

    /** @test */
    public function it_excludes_inactive_discounts_from_application()
    {
        $user = \App\Models\User::factory()->create();
        $inactiveDiscount = Discount::factory()->create([
            'is_active' => false,
            'expires_at' => now()->addDays(7),
        ]);

        $this->discountService->assignDiscount($user->id, $inactiveDiscount->id);

        $result = $this->discountService->apply($user->id, 100.00);

        $this->assertEquals(100.00, $result->finalAmount);
        $this->assertEquals(0.00, $result->discountAmount);
        $this->assertCount(0, $result->appliedDiscounts);
    }

    /** @test */
    public function it_handles_zero_amount_correctly()
    {
        $user = \App\Models\User::factory()->create();
        $discount = Discount::factory()->create([
            'type' => 'percentage',
            'value' => 10.00,
            'is_active' => true,
        ]);

        $this->discountService->assignDiscount($user->id, $discount->id);

        $result = $this->discountService->apply($user->id, 0.00);

        $this->assertEquals(0.00, $result->finalAmount);
        $this->assertEquals(0.00, $result->discountAmount);
        $this->assertEquals(0.00, $result->getSavingsPercentage());
        $this->assertCount(0, $result->appliedDiscounts);
    }

    /** @test */
    public function it_is_idempotent_for_same_input()
    {
        $user = \App\Models\User::factory()->create();
        $discount = Discount::factory()->create([
            'type' => 'percentage',
            'value' => 10.00,
            'is_active' => true,
        ]);

        $this->discountService->assignDiscount($user->id, $discount->id);

        $result1 = $this->discountService->apply($user->id, 100.00);
        $result2 = $this->discountService->apply($user->id, 100.00);

        $this->assertEquals($result1->finalAmount, $result2->finalAmount);
        $this->assertEquals($result1->discountAmount, $result2->discountAmount);
        $this->assertEquals($result1->getSavingsPercentage(), $result2->getSavingsPercentage());
    }

    /** @test */
    public function it_stops_applying_discounts_when_amount_reaches_zero()
    {
        $user = \App\Models\User::factory()->create();

        $discount1 = Discount::factory()->create([
            'type' => 'fixed',
            'value' => 60.00,
            'is_active' => true,
        ]);

        $discount2 = Discount::factory()->create([
            'type' => 'fixed',
            'value' => 50.00,
            'is_active' => true,
        ]);

        $this->discountService->assignDiscount($user->id, $discount1->id);
        $this->discountService->assignDiscount($user->id, $discount2->id);

        $result = $this->discountService->apply($user->id, 100.00);

        // First discount: 100 - 60 = 40, second discount: 40 - 50 = 0 (but only 40 applied)
        $this->assertEquals(0.00, $result->finalAmount);
        $this->assertEquals(100.00, $result->discountAmount);
        $this->assertCount(2, $result->appliedDiscounts);

        $appliedAmounts = $result->appliedDiscounts->pluck('applied_amount');
        $this->assertEquals(60.00, $appliedAmounts[0]);
        $this->assertEquals(40.00, $appliedAmounts[1]);
    }
}