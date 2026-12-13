<?php

namespace App\Services\Billing;

use App\Models\Plan;
use App\Models\Subscription;
use App\Services\Modules\ModuleManager;
use App\Support\Money;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * Pure pricing maths: period charges per billing model, period boundaries,
 * proration and invoice totals (discount + inclusive/exclusive tax).
 */
class Pricing
{
    /**
     * Line items for one full billing period.
     *
     * @param  list<string>  $moduleKeys  purchased modules (module-based plans)
     * @return list<array{type:string,description:string,quantity:int,unit_minor:int,amount_minor:int}>
     */
    public function periodItems(Plan $plan, int $quantity = 0, array $moduleKeys = [], ?array $snapshot = null): array
    {
        $price = $snapshot['price_minor'] ?? $plan->price_minor;
        $perEmployee = $snapshot['per_employee_minor'] ?? $plan->per_employee_minor;
        $included = $snapshot['included_employees'] ?? $plan->included_employees;
        $interval = __('billing.intervals.'.$plan->billing_interval);

        $items = [];
        if ($price > 0 || in_array($plan->billing_model, ['fixed', 'custom', 'lifetime'], true)) {
            $items[] = $this->item('plan', __('billing.items.plan', ['plan' => $plan->name, 'interval' => $interval]), 1, $price);
        }

        if ($plan->billing_model === 'per_employee' && $perEmployee > 0) {
            $billable = max(0, $quantity - $included);
            if ($billable > 0) {
                $items[] = $this->item('seats', __('billing.items.seats', ['included' => $included]), $billable, $perEmployee);
            }
        }

        if ($plan->billing_model === 'module_based') {
            foreach ($moduleKeys as $key) {
                $unit = (int) ($plan->module_prices[$key] ?? 0);
                if ($unit > 0) {
                    $items[] = $this->item('module', __('billing.items.module', ['module' => app(ModuleManager::class)->catalogue()->get($key)?->name ?? $key]), 1, $unit);
                }
            }
        }

        return $items;
    }

    public function periodAmount(Plan $plan, int $quantity = 0, array $moduleKeys = [], ?array $snapshot = null): int
    {
        return array_sum(array_column($this->periodItems($plan, $quantity, $moduleKeys, $snapshot), 'amount_minor'));
    }

    public function subscriptionPeriodAmount(Subscription $sub): int
    {
        return $this->periodAmount($sub->plan, $sub->quantity, $sub->module_keys ?? [], $sub->only(['price_minor', 'per_employee_minor', 'included_employees']));
    }

    /** End of a period starting at $start (null for lifetime plans). Month-end safe. */
    public function periodEnd(Plan $plan, CarbonInterface $start): ?Carbon
    {
        $months = $plan->intervalMonths();

        return $months === 0 ? null : Carbon::instance($start)->addMonthsNoOverflow($months);
    }

    /**
     * Unused fraction of the current period as [remainingSeconds, totalSeconds].
     *
     * @return array{0:int,1:int}
     */
    public function remainingFraction(Subscription $sub, CarbonInterface $at): array
    {
        $start = $sub->current_period_start;
        $end = $sub->current_period_end;
        if ($start === null || $end === null || $end->lessThanOrEqualTo($at)) {
            return [0, 1];
        }
        $total = max(1, $end->getTimestamp() - $start->getTimestamp());
        $remaining = max(0, min($total, $end->getTimestamp() - Carbon::instance($at)->getTimestamp()));

        return [$remaining, $total];
    }

    /** Monthly-normalised recurring revenue for a subscription (minor units). */
    public function monthlyRecurring(Subscription $sub): int
    {
        $months = $sub->plan->intervalMonths();

        return $months === 0 ? 0 : Money::ratio($this->subscriptionPeriodAmount($sub), 1, $months);
    }

    /**
     * Totals for a list of line items.
     *
     * @param  list<array{amount_minor:int}>  $items
     * @param  array{type:string,value:int}|null  $discount  percent (basis points) or fixed (minor)
     * @return array{subtotal:int,discount:int,tax:int,total:int}
     */
    public function totals(array $items, ?array $discount = null, int $taxBp = 0, bool $taxInclusive = false): array
    {
        $subtotal = array_sum(array_column($items, 'amount_minor'));
        $base = max(0, $subtotal);

        $discountMinor = 0;
        if ($discount !== null) {
            $discountMinor = $discount['type'] === 'percent'
                ? Money::basisPoints($base, min(10000, $discount['value']))
                : min($base, $discount['value']);
        }

        $taxable = max(0, $subtotal - $discountMinor);
        if ($taxBp <= 0) {
            return ['subtotal' => $subtotal, 'discount' => $discountMinor, 'tax' => 0, 'total' => $taxable];
        }

        if ($taxInclusive) {
            $net = Money::ratio($taxable, 10000, 10000 + $taxBp);

            return ['subtotal' => $subtotal, 'discount' => $discountMinor, 'tax' => $taxable - $net, 'total' => $taxable];
        }

        $tax = Money::basisPoints($taxable, $taxBp);

        return ['subtotal' => $subtotal, 'discount' => $discountMinor, 'tax' => $tax, 'total' => $taxable + $tax];
    }

    public function item(string $type, string $description, int $quantity, int $unitMinor): array
    {
        return ['type' => $type, 'description' => $description, 'quantity' => $quantity, 'unit_minor' => $unitMinor, 'amount_minor' => $quantity * $unitMinor];
    }
}
