<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\PayrollRulePack;
use App\Models\PayrollRun;
use App\Services\Audit\AuditLogger;
use App\Services\Hr\EmployeeImporter;
use App\Services\Payroll\JournalExporter;
use App\Services\Payroll\RulePackEngine;
use App\Support\Money;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class RulePackController extends Controller
{
    public function __construct(private readonly TenantContext $context, private readonly AuditLogger $audit) {}

    public function index(JournalExporter $journal): View
    {
        return view('tenant.payroll.rule-packs', [
            'packs' => PayrollRulePack::query()->orderByDesc('effective_from')->get(),
            'accounts' => $journal->accounts(),
            'currency' => $this->context->get()->currency,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $v = $request->validate([
            'name' => ['required', 'string', 'max:120'], 'country_code' => ['nullable', 'string', 'size:2', 'alpha'],
            'currency' => ['required', 'string', 'size:3', 'alpha'], 'effective_from' => ['required', 'date'],
            'template' => ['required', Rule::in(array_keys(RulePackEngine::templates()))],
        ]);
        $pack = PayrollRulePack::create(['name' => $v['name'], 'country_code' => isset($v['country_code']) ? strtoupper($v['country_code']) : null,
            'currency' => strtoupper($v['currency']), 'effective_from' => $v['effective_from'], 'rules' => RulePackEngine::templates()[$v['template']]]);
        $this->audit->log('payroll.rule_pack_created', $pack, new: ['name' => $pack->name, 'template' => $v['template']]);

        return redirect()->route('tenant.payroll.rule-packs.edit', $pack->id)->with('status', __('payroll.rule_packs.saved'));
    }

    public function edit(int $id): View
    {
        return view('tenant.payroll.rule-pack', ['pack' => PayrollRulePack::query()->findOrFail($id), 'preview' => session('rule_preview')]);
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        $pack = PayrollRulePack::query()->findOrFail($id);
        $money = ['nullable', 'regex:/^\d{1,12}(\.\d{1,3})?$/'];
        $percent = ['nullable', 'numeric', 'between:0,100'];
        $v = $request->validate([
            'name' => ['required', 'string', 'max:120'], 'effective_from' => ['required', 'date'], 'status' => ['required', Rule::in(PayrollRulePack::STATUSES)],
            'notes' => ['nullable', 'string', 'max:2000'],
            'tax.standard_deduction' => $money, 'tax.cess_percent' => $percent, 'tax.rebate_limit' => $money, 'tax.rebate_max' => $money, 'tax.name' => ['nullable', 'string', 'max:60'],
            'tax.slabs' => ['nullable', 'array', 'max:20'], 'tax.slabs.*.upto' => $money, 'tax.slabs.*.rate_percent' => ['required', 'numeric', 'between:0,100'],
            'contributions' => ['nullable', 'array', 'max:20'],
            'contributions.*.code' => ['required', 'string', 'max:12', 'regex:/^[A-Za-z0-9]+$/'], 'contributions.*.name' => ['required', 'string', 'max:60'],
            'contributions.*.base' => ['required', Rule::in(['basic', 'gross', 'taxable_gross'])],
            'contributions.*.employee_percent' => $percent, 'contributions.*.employer_percent' => $percent,
            'contributions.*.base_ceiling' => $money, 'contributions.*.gross_limit' => $money,
            'pt.name' => ['nullable', 'string', 'max:60'], 'pt.slabs' => ['nullable', 'array', 'max:20'], 'pt.slabs.*.upto' => $money, 'pt.slabs.*.amount' => ['required', 'regex:/^\d{1,12}(\.\d{1,3})?$/'],
        ]);
        $slabs = fn (array $rows, string $valueKey) => collect($rows)->map(fn ($r) => ['upto' => ($r['upto'] ?? '') === '' ? null : (string) $r['upto'], $valueKey => (string) $r[$valueKey]])
            ->sortBy(fn ($r) => $r['upto'] === null ? PHP_FLOAT_MAX : (float) $r['upto'])->values()->all();
        if (collect($request->input('contributions', []))->pluck('code')->map(fn ($c) => strtoupper((string) $c))->duplicates()->isNotEmpty()) {
            throw ValidationException::withMessages(['contributions' => __('validation.distinct', ['attribute' => __('payroll.rule_packs.code')])]);
        }
        $rules = [
            'income_tax' => [
                'enabled' => $request->boolean('tax.enabled'), 'name' => $v['tax']['name'] ?? null, 'standard_deduction' => $v['tax']['standard_deduction'] ?? null,
                'cess_percent' => $v['tax']['cess_percent'] ?? null, 'rebate_limit' => $v['tax']['rebate_limit'] ?? null, 'rebate_max' => $v['tax']['rebate_max'] ?? null,
                'deduct_employee_contributions' => $request->boolean('tax.deduct_employee_contributions'), 'slabs' => $slabs($v['tax']['slabs'] ?? [], 'rate_percent'),
            ],
            'contributions' => array_values(array_map(fn ($c) => [
                'code' => strtoupper($c['code']), 'name' => $c['name'], 'base' => $c['base'], 'employee_percent' => (string) ($c['employee_percent'] ?? '0'),
                'employer_percent' => (string) ($c['employer_percent'] ?? '0'), 'base_ceiling' => ($c['base_ceiling'] ?? '') === '' ? null : $c['base_ceiling'],
                'gross_limit' => ($c['gross_limit'] ?? '') === '' ? null : $c['gross_limit'],
            ], $v['contributions'] ?? [])),
            'professional_tax' => ['enabled' => $request->boolean('pt.enabled'), 'name' => $v['pt']['name'] ?? null, 'slabs' => $slabs($v['pt']['slabs'] ?? [], 'amount')],
        ];
        if ($v['status'] === 'active' && PayrollRulePack::query()->whereKeyNot($pack->id)->where('status', 'active')->where('currency', $pack->currency)->whereDate('effective_from', $v['effective_from'])->exists()) {
            throw ValidationException::withMessages(['status' => __('payroll.rule_packs.one_active')]);
        }
        $pack->update(['name' => $v['name'], 'effective_from' => $v['effective_from'], 'status' => $v['status'], 'notes' => $v['notes'] ?? null, 'rules' => $rules]);
        $this->audit->log('payroll.rule_pack_updated', $pack, new: ['status' => $pack->status]);

        return back()->with('status', __('payroll.rule_packs.saved'));
    }

    public function preview(Request $request, int $id, RulePackEngine $engine): RedirectResponse
    {
        $pack = PayrollRulePack::query()->findOrFail($id);
        $v = $request->validate(['basic' => ['required', 'regex:/^\d{1,12}(\.\d{1,3})?$/'], 'gross' => ['required', 'regex:/^\d{1,12}(\.\d{1,3})?$/']]);
        $basicMinor = Money::toMinor($v['basic'], $pack->currency);
        $grossMinor = max($basicMinor, Money::toMinor($v['gross'], $pack->currency));
        $items = [['code' => '__PREVIEW__', 'type' => 'earning', 'amount_minor' => $grossMinor, 'source' => 'salary']];
        $lines = $engine->apply($pack, $items, $basicMinor);

        return back()->withInput()->with('rule_preview', array_map(fn ($l) => ['name' => $l['name'], 'type' => $l['type'], 'amount' => money($l['amount_minor'], $pack->currency)], $lines));
    }

    public function saveAccounts(Request $request, JournalExporter $journal): RedirectResponse
    {
        $rules = [];
        foreach (JournalExporter::ACCOUNT_KEYS as $k) {
            $rules[$k] = ['required', 'string', 'max:40', 'regex:/^[A-Za-z0-9._-]+$/'];
        }
        $journal->saveAccounts($request->validate($rules));

        return back()->with('status', __('payroll.journal.saved'));
    }

    public function journal(PayrollRun $run, JournalExporter $journal): StreamedResponse
    {
        abort_if(in_array($run->status, ['draft', 'cancelled'], true), 404);
        $this->audit->log('payroll.journal_exported', $run);
        $tenant = $this->context->get();

        return response()->streamDownload(function () use ($run, $journal, $tenant) {
            $this->context->runAs($tenant, function () use ($run, $journal) {
                $out = fopen('php://output', 'w');
                foreach ($journal->csvRows($run) as $row) {
                    fputcsv($out, array_map(fn ($v) => EmployeeImporter::csvSafe((string) $v), $row));
                }
                fclose($out);
            });
        }, 'payroll-'.$run->period.'-journal.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
