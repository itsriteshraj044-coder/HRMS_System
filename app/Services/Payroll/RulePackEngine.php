<?php

namespace App\Services\Payroll;

use App\Models\PayrollRulePack;
use App\Models\SalaryComponent;
use App\Support\Money;
use Illuminate\Support\Carbon;

/**
 * Applies a company-configured statutory rule pack to a payslip:
 * contributions (percent of basic / gross with base ceilings and gross
 * limits), professional tax by gross slab, and a simplified monthly income
 * tax projection (monthly taxable earnings × 12 − standard deduction,
 * progressive slabs, optional rebate and cess, ÷ 12).
 *
 * This is a calculation tool driven entirely by the values the company
 * enters. It does not know any law, does not handle previous employment,
 * declarations/investments or mid-year changes, and makes no compliance
 * claim. Amounts in the rules are major units of the pack currency.
 */
class RulePackEngine
{
    public function activeFor(string $currency, Carbon $periodEnd): ?PayrollRulePack
    {
        return PayrollRulePack::query()->where('status', 'active')->where('currency', $currency)
            ->whereDate('effective_from', '<=', $periodEnd->toDateString())->orderByDesc('effective_from')->orderByDesc('id')->first();
    }

    /**
     * @param  list<array{code:string,type:string,amount_minor:int,non_taxable?:bool,source?:string}>  $items  current payslip lines
     * @return list<array<string,mixed>> statutory lines to add
     */
    public function apply(PayrollRulePack $pack, array $items, ?int $basicMinor = null): array
    {
        $cur = $pack->currency;
        $rules = $pack->rules ?? [];
        $m = fn ($major) => $major === null || $major === '' ? null : Money::toMinor((string) $major, $cur);
        $pct = fn (int $base, $percent) => (int) round($base * ((float) $percent) / 100);

        $basicCodes = SalaryComponent::query()->where('is_basic', true)->pluck('code')->all();
        $earnings = collect($items)->where('type', 'earning');
        $gross = (int) $earnings->where('source', '!=', 'reimbursement')->sum('amount_minor');
        $basic = $basicMinor ?? (int) $earnings->whereIn('code', $basicCodes)->sum('amount_minor');
        $taxableGross = (int) $earnings->reject(fn ($i) => ! empty($i['non_taxable']))->sum('amount_minor');

        $out = [];
        $employeeContrib = 0;
        foreach ($rules['contributions'] ?? [] as $c) {
            $limit = $m($c['gross_limit'] ?? null);
            if ($limit !== null && $gross > $limit) {
                continue;
            }
            $base = match ($c['base'] ?? 'basic') { 'gross' => $gross, 'taxable_gross' => $taxableGross, default => $basic };
            $ceiling = $m($c['base_ceiling'] ?? null);
            if ($ceiling !== null) {
                $base = min($base, $ceiling);
            }
            $code = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) ($c['code'] ?? 'C'))) ?: 'C';
            $ee = $pct($base, $c['employee_percent'] ?? 0);
            $er = $pct($base, $c['employer_percent'] ?? 0);
            if ($ee > 0) {
                $out[] = ['code' => 'STAT-'.$code, 'name' => (string) ($c['name'] ?? $code), 'type' => 'deduction', 'amount_minor' => $ee, 'source' => 'statutory'];
                $employeeContrib += $ee;
            }
            if ($er > 0) {
                $out[] = ['code' => 'STAT-'.$code.'-ER', 'name' => (string) ($c['name'] ?? $code), 'type' => 'employer_contribution', 'amount_minor' => $er, 'source' => 'statutory'];
            }
        }

        $pt = $rules['professional_tax'] ?? [];
        if (! empty($pt['enabled'])) {
            $amount = $this->slabAmount($pt['slabs'] ?? [], $gross, $m);
            if ($amount > 0) {
                $out[] = ['code' => 'STAT-PT', 'name' => (string) ($pt['name'] ?? __('payroll.rule_packs.pt')), 'type' => 'deduction', 'amount_minor' => $amount, 'source' => 'statutory'];
            }
        }

        $tax = $rules['income_tax'] ?? [];
        if (! empty($tax['enabled'])) {
            $annual = $taxableGross * 12 - (int) ($m($tax['standard_deduction'] ?? 0) ?? 0);
            if (! empty($tax['deduct_employee_contributions'])) {
                $annual -= $employeeContrib * 12;
            }
            $annual = max(0, $annual);
            $annualTax = $this->progressive($tax['slabs'] ?? [], $annual, $m);
            $rebateLimit = $m($tax['rebate_limit'] ?? null);
            if ($rebateLimit !== null && $annual <= $rebateLimit) {
                $annualTax -= min($annualTax, (int) ($m($tax['rebate_max'] ?? 0) ?? 0));
            }
            $annualTax += $pct($annualTax, $tax['cess_percent'] ?? 0);
            $monthly = (int) round($annualTax / 12);
            if ($monthly > 0) {
                $out[] = ['code' => 'STAT-TAX', 'name' => (string) ($tax['name'] ?? __('payroll.rule_packs.income_tax')), 'type' => 'deduction', 'amount_minor' => $monthly, 'source' => 'statutory'];
            }
        }

        return $out;
    }

    /** Progressive tax: each slab taxes the part of income between the previous "upto" and its own. */
    public function progressive(array $slabs, int $income, callable $m): int
    {
        $tax = 0;
        $lower = 0;
        foreach ($slabs as $s) {
            $upper = $m($s['upto'] ?? null);
            $top = $upper === null ? $income : min($income, $upper);
            if ($top > $lower) {
                $tax += (int) round(($top - $lower) * ((float) ($s['rate_percent'] ?? 0)) / 100);
            }
            if ($upper === null || $income <= $upper) {
                break;
            }
            $lower = $upper;
        }

        return $tax;
    }

    /** Flat amount for the slab the value falls into. */
    private function slabAmount(array $slabs, int $value, callable $m): int
    {
        foreach ($slabs as $s) {
            $upper = $m($s['upto'] ?? null);
            if ($upper === null || $value <= $upper) {
                return (int) ($m($s['amount'] ?? 0) ?? 0);
            }
        }

        return 0;
    }

    /** Starting templates. Values are examples to edit, not authoritative statutory rates. */
    public static function templates(): array
    {
        return [
            'blank' => ['income_tax' => ['enabled' => false, 'slabs' => []], 'contributions' => [], 'professional_tax' => ['enabled' => false, 'slabs' => []]],
            'india_sample' => [
                'income_tax' => ['enabled' => true, 'name' => 'Income tax (TDS)', 'standard_deduction' => '75000', 'cess_percent' => '4', 'rebate_limit' => '1200000', 'rebate_max' => '60000',
                    'deduct_employee_contributions' => false,
                    'slabs' => [['upto' => '400000', 'rate_percent' => '0'], ['upto' => '800000', 'rate_percent' => '5'], ['upto' => '1200000', 'rate_percent' => '10'],
                        ['upto' => '1600000', 'rate_percent' => '15'], ['upto' => '2000000', 'rate_percent' => '20'], ['upto' => '2400000', 'rate_percent' => '25'], ['upto' => null, 'rate_percent' => '30']]],
                'contributions' => [
                    ['code' => 'PF', 'name' => 'Provident Fund', 'base' => 'basic', 'employee_percent' => '12', 'employer_percent' => '12', 'base_ceiling' => '15000', 'gross_limit' => null],
                    ['code' => 'ESI', 'name' => 'ESI', 'base' => 'gross', 'employee_percent' => '0.75', 'employer_percent' => '3.25', 'base_ceiling' => null, 'gross_limit' => '21000'],
                ],
                'professional_tax' => ['enabled' => true, 'name' => 'Professional tax', 'slabs' => [['upto' => '15000', 'amount' => '0'], ['upto' => null, 'amount' => '200']]],
            ],
        ];
    }
}
