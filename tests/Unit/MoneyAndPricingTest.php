<?php

namespace Tests\Unit;

use App\Models\Plan;
use App\Services\Billing\Pricing;
use App\Support\Money;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Tests\TestCase;

class MoneyAndPricingTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    public function test_major_to_minor_is_exact_and_respects_currency_decimals(): void
    {
        $this->assertSame(123450, Money::toMinor('1234.5', 'INR'));
        $this->assertSame(1999, Money::toMinor('19.99', 'USD'));
        $this->assertSame(30, Money::toMinor('0.295', 'USD')); // half up
        $this->assertSame(5000, Money::toMinor('5000', 'JPY'));
        $this->assertSame(1235, Money::toMinor('1.2345', 'KWD'));
        // 0.1 + 0.2 style float traps cannot occur
        $this->assertSame(30, Money::toMinor('0.1', 'USD') + Money::toMinor('0.2', 'USD'));
        $this->assertSame('1234.50', Money::toDecimal(123450, 'INR'));
        $this->assertSame('₹1,234.50', Money::format(123450, 'INR'));
        $this->assertSame('-$5.00', Money::format(-500, 'USD'));
        $this->assertSame('¥5,000', Money::format(5000, 'JPY'));
    }

    public function test_invalid_amounts_are_rejected(): void
    {
        foreach (['1e5', '12,50', 'abc', '', '1.2.3'] as $bad) {
            try {
                Money::toMinor($bad, 'USD');
                $this->fail("Accepted [{$bad}]");
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_ratio_rounds_half_away_from_zero(): void
    {
        $this->assertSame(333, Money::ratio(1000, 1, 3));
        $this->assertSame(667, Money::ratio(1000, 2, 3));
        $this->assertSame(-667, Money::ratio(-1000, 2, 3));
        $this->assertSame(180, Money::basisPoints(1000, 1800));
        $this->assertSame(1, Money::basisPoints(5, 1800)); // 0.9 → 1
    }

    public function test_totals_with_exclusive_tax_and_percent_coupon(): void
    {
        $p = new Pricing;
        $items = [['amount_minor' => 10000], ['amount_minor' => 2550]];
        $t = $p->totals($items, ['type' => 'percent', 'value' => 1000], 1800, false);
        $this->assertSame(['subtotal' => 12550, 'discount' => 1255, 'tax' => 2033, 'total' => 13328], $t);
    }

    public function test_totals_with_inclusive_tax_extracts_the_tax_part(): void
    {
        $t = (new Pricing)->totals([['amount_minor' => 11800]], null, 1800, true);
        $this->assertSame(['subtotal' => 11800, 'discount' => 0, 'tax' => 1800, 'total' => 11800], $t);
    }

    public function test_fixed_coupon_never_exceeds_subtotal_and_credits_floor_at_zero(): void
    {
        $p = new Pricing;
        $this->assertSame(0, $p->totals([['amount_minor' => 500]], ['type' => 'fixed', 'value' => 900])['total']);
        $this->assertSame(0, $p->totals([['amount_minor' => 500], ['amount_minor' => -800]], null, 1800)['total']);
    }

    public function test_period_items_per_billing_model(): void
    {
        $p = new Pricing;
        $perEmployee = new Plan(['name' => 'Seats', 'billing_model' => 'per_employee', 'billing_interval' => 'monthly', 'price_minor' => 5000, 'per_employee_minor' => 300, 'included_employees' => 10, 'module_prices' => []]);
        $this->assertSame(5000 + 15 * 300, $p->periodAmount($perEmployee, 25));
        $this->assertSame(5000, $p->periodAmount($perEmployee, 4));

        $modular = new Plan(['name' => 'Mods', 'billing_model' => 'module_based', 'billing_interval' => 'monthly', 'price_minor' => 0, 'module_prices' => ['payroll' => 4000, 'recruitment' => 2500]]);
        $this->assertSame(6500, $p->periodAmount($modular, 0, ['payroll', 'recruitment']));
        $this->assertSame(4000, $p->periodAmount($modular, 0, ['payroll']));
    }

    public function test_period_end_is_month_end_safe(): void
    {
        $plan = new Plan(['billing_interval' => 'monthly', 'billing_model' => 'fixed']);
        $end = (new Pricing)->periodEnd($plan, \Illuminate\Support\Carbon::parse('2026-01-31 10:00:00'));
        $this->assertSame('2026-02-28', $end->toDateString());
        $this->assertNull((new Pricing)->periodEnd(new Plan(['billing_interval' => 'lifetime', 'billing_model' => 'lifetime']), now()));
    }
}
