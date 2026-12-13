<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
<meta charset="utf-8">
<title>{{ __('payroll.payslips.for', ['period' => $payslip->run->period]) }}</title>
<style>
    * { font-family: DejaVu Sans, sans-serif; }
    body { font-size: 11px; color: #0f172a; }
    h1 { font-size: 18px; margin: 0; }
    .muted { color: #64748b; }
    table { width: 100%; border-collapse: collapse; }
    td, th { padding: 5px 4px; }
    .grid td { vertical-align: top; width: 50%; }
    .lines td { border-bottom: 1px solid #e2e8f0; }
    .r { text-align: right; }
    .box { border: 1px solid #cbd5e1; padding: 10px; margin-top: 14px; }
    .total { font-weight: bold; font-size: 13px; }
</style>
</head>
<body>
@php
    $fmt = fn (int $m) => $payslip->currency.' '.number_format((float) \App\Support\Money::toDecimal($m, $payslip->currency), \App\Support\Money::decimals($payslip->currency));
    $items = collect($payslip->items);
    $s = $payslip->employee_snapshot;
@endphp
<table class="grid"><tr>
    <td><h1>{{ $tenant->legal_name ?: $tenant->name }}</h1><span class="muted">{{ $tenant->address }}</span></td>
    <td class="r"><strong>{{ __('payroll.payslips.for', ['period' => $payslip->run->period]) }}</strong></td>
</tr></table>
<div class="box">
    <table class="grid"><tr>
        <td>{{ $s['name'] }} ({{ $s['code'] }})<br><span class="muted">{{ $s['designation'] ?? '' }} {{ ! empty($s['department']) ? '· '.$s['department'] : '' }}</span></td>
        <td class="r">{{ __('payroll.payslips.working_days') }}: {{ $payslip->working_days }} · {{ __('payroll.payslips.payable_days') }}: {{ $payslip->payable_days }} · {{ __('payroll.payslips.lop_days') }}: {{ $payslip->lop_days }}<br>
            <span class="muted">{{ __('employees.fields.bank_account_number') }}: {{ $s['account'] ?? '—' }}</span></td>
    </tr></table>
</div>
<table class="grid" style="margin-top: 14px;"><tr>
    @foreach (['earning' => 'earnings', 'deduction' => 'deductions'] as $type => $label)
        <td>
            <strong>{{ __('payroll.payslips.'.$label) }}</strong>
            <table class="lines">
                @foreach ($items->where('type', $type) as $i)
                    <tr><td>{{ $i['name'] }}</td><td class="r">{{ $fmt($i['amount_minor']) }}</td></tr>
                @endforeach
            </table>
        </td>
    @endforeach
</tr></table>
<div class="box">
    <table><tr>
        <td>{{ __('payroll.payslips.gross') }}: {{ $fmt($payslip->gross_minor) }}</td>
        <td>{{ __('payroll.payslips.total_deductions') }}: {{ $fmt($payslip->deductions_minor) }}</td>
        <td class="r total">{{ __('payroll.payslips.net') }}: {{ $fmt($payslip->net_minor) }}</td>
    </tr></table>
</div>
<p class="muted" style="margin-top: 20px;">{{ __('payroll.payslips.generated') }}</p>
</body>
</html>
