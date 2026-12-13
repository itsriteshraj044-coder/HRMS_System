<?php

namespace App\Services\Payroll;

use App\Models\Payslip;
use App\Models\PayrollRun;
use App\Models\SalaryComponent;
use App\Models\TenantSetting;
use App\Support\Money;

/**
 * Accounting journal for a payroll run (one balanced entry):
 *   Dr earnings (component GL or salary expense), Dr employer contributions expense
 *   Cr deductions (component GL / statutory payable / loans receivable / other deductions),
 *   Cr employer contributions payable, Cr net salary payable.
 * GL codes are configured by the company; this exporter just aggregates.
 */
class JournalExporter
{
    public const ACCOUNT_KEYS = ['salary_expense', 'employer_expense', 'net_payable', 'statutory_payable', 'employer_payable', 'loans_receivable', 'reimbursement_expense', 'other_deductions'];

    /** @return array<string,string> */
    public function accounts(): array
    {
        $stored = (array) (TenantSetting::query()->where('group', 'payroll')->where('key', 'gl_accounts')->value('value') ?? []);
        $defaults = ['salary_expense' => '5000', 'employer_expense' => '5100', 'net_payable' => '2100', 'statutory_payable' => '2200', 'employer_payable' => '2210',
            'loans_receivable' => '1300', 'reimbursement_expense' => '5200', 'other_deductions' => '2300'];

        return array_merge($defaults, array_intersect_key(array_filter($stored, fn ($v) => $v !== null && $v !== ''), $defaults));
    }

    public function saveAccounts(array $values): void
    {
        $row = TenantSetting::query()->firstOrNew(['group' => 'payroll', 'key' => 'gl_accounts']);
        $row->value = array_intersect_key($values, array_flip(self::ACCOUNT_KEYS));
        $row->save();
    }

    /** @return list<array{account:string, description:string, debit_minor:int, credit_minor:int}> */
    public function lines(PayrollRun $run): array
    {
        $acc = $this->accounts();
        $componentGl = SalaryComponent::query()->whereNotNull('gl_account')->pluck('gl_account', 'code')->all();
        $dr = [];
        $cr = [];
        $add = function (array &$side, string $account, string $label, int $amount) {
            $key = $account.'|'.$label;
            $side[$key] = ($side[$key] ?? 0) + $amount;
        };
        $net = 0;
        foreach (Payslip::query()->where('payroll_run_id', $run->id)->cursor() as $slip) {
            $net += $slip->net_minor;
            foreach ($slip->items as $i) {
                $amount = (int) $i['amount_minor'];
                $source = $i['source'] ?? 'salary';
                $label = (string) $i['name'];
                switch ($i['type']) {
                    case 'earning':
                        $account = $componentGl[$i['code']] ?? ($source === 'reimbursement' ? $acc['reimbursement_expense'] : $acc['salary_expense']);
                        $add($dr, $account, $source === 'reimbursement' ? __('payroll.journal.reimbursements') : $label, $amount);
                        break;
                    case 'deduction':
                        $account = $componentGl[$i['code']] ?? match ($source) {
                            'statutory' => $acc['statutory_payable'], 'loan' => $acc['loans_receivable'], default => $acc['other_deductions'],
                        };
                        $add($cr, $account, $source === 'loan' ? __('payroll.journal.loans') : $label, $amount);
                        break;
                    case 'employer_contribution':
                        $add($dr, $acc['employer_expense'], $label, $amount);
                        $add($cr, $componentGl[$i['code']] ?? $acc['employer_payable'], $label, $amount);
                        break;
                }
            }
        }
        if ($net !== 0) {
            $add($cr, $acc['net_payable'], __('payroll.journal.net_pay'), $net);
        }
        $out = [];
        foreach ($dr as $k => $v) {
            [$a, $l] = explode('|', $k, 2);
            $out[] = ['account' => $a, 'description' => $l, 'debit_minor' => $v, 'credit_minor' => 0];
        }
        foreach ($cr as $k => $v) {
            [$a, $l] = explode('|', $k, 2);
            $out[] = ['account' => $a, 'description' => $l, 'debit_minor' => 0, 'credit_minor' => $v];
        }

        return $out;
    }

    /** CSV rows (header first) with decimal amounts. */
    public function csvRows(PayrollRun $run): array
    {
        $rows = [['date', 'reference', 'account', 'description', 'debit', 'credit', 'currency']];
        $date = $run->period_end->toDateString();
        foreach ($this->lines($run) as $l) {
            $rows[] = [$date, 'PAYROLL-'.$run->period, $l['account'], $l['description'],
                $l['debit_minor'] ? Money::toDecimal($l['debit_minor'], $run->currency) : '', $l['credit_minor'] ? Money::toDecimal($l['credit_minor'], $run->currency) : '', $run->currency];
        }

        return $rows;
    }
}
