<?php

namespace Tests\Feature\Payroll;

use App\Models\PayrollRulePack;
use App\Models\PayrollRun;
use App\Models\Payslip;
use App\Models\SalaryComponent;
use App\Models\Shift;
use App\Services\Payroll\RulePackEngine;
use App\Support\Money;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\EmployeeHelpers;
use Tests\TestCase;

class RulePackTest extends TestCase
{
    use EmployeeHelpers, RefreshDatabase;

    protected bool $seed = true;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->travelTo(Carbon::parse('2026-06-10 10:00:00'));
    }

    private function setupPayroll(): array
    {
        $result = $this->provision(['slug' => 'acme', 'currency' => 'INR', 'timezone' => 'UTC', 'industry_key' => 'other']);
        $tenant = $result->tenant;
        app(\App\Services\Modules\ModuleManager::class)->enable($tenant, ['payroll', 'leave', 'attendance']);
        $this->asTenant($tenant, function () {
            Shift::query()->update(['is_default' => false]);
            Shift::create(['name' => 'Day', 'code' => 'DAY', 'start_time' => '09:00', 'end_time' => '18:00', 'weekly_off' => [6, 7], 'is_default' => true]);
            SalaryComponent::create(['name' => 'Basic', 'code' => 'BASIC', 'type' => 'earning', 'calculation' => 'fixed', 'is_basic' => true, 'sort_order' => 1, 'gl_account' => '5010']);
            SalaryComponent::create(['name' => 'Special', 'code' => 'SPL', 'type' => 'earning', 'calculation' => 'fixed', 'sort_order' => 2]);
        });

        return [$result, $tenant, $this->owner($result)];
    }

    public function test_progressive_slabs(): void
    {
        $engine = new RulePackEngine;
        $m = fn ($v) => $v === null || $v === '' ? null : Money::toMinor((string) $v, 'INR');
        $slabs = [['upto' => '400000', 'rate_percent' => '0'], ['upto' => '800000', 'rate_percent' => '5'], ['upto' => null, 'rate_percent' => '10']];
        // 10,00,000 → 0 + 20,000 + 20,000 = 40,000
        $this->assertSame(Money::toMinor('40000', 'INR'), $engine->progressive($slabs, Money::toMinor('1000000', 'INR'), $m));
        $this->assertSame(0, $engine->progressive($slabs, Money::toMinor('300000', 'INR'), $m));
    }

    public function test_rule_pack_applies_to_payroll_and_journal_balances(): void
    {
        [, $tenant, $owner] = $this->setupPayroll();
        $emp = $this->employee($tenant, ['first_name' => 'Asha', 'date_of_joining' => '2025-01-01']);
        $c = $this->asTenant($tenant, fn () => SalaryComponent::pluck('id', 'code')->all());
        $this->actingAsMember($owner, $tenant)->post("/t/acme/payroll/salaries/{$emp->public_id}", ['currency' => 'INR', 'effective_from' => '2026-01-01',
            'amounts' => [$c['BASIC'] => '50000', $c['SPL'] => '50000']])->assertSessionHasNoErrors();

        // Create from the example template, then activate.
        $this->post('/t/acme/payroll/rule-packs', ['name' => 'India FY26', 'country_code' => 'IN', 'currency' => 'INR', 'effective_from' => '2026-04-01', 'template' => 'india_sample'])->assertRedirect();
        $pack = $this->asTenant($tenant, fn () => PayrollRulePack::firstOrFail());
        $this->get('/t/acme/payroll/rule-packs/'.$pack->id)->assertOk()->assertSee(__('payroll.rule_packs.disclaimer'));
        $rules = $pack->rules;
        $payload = ['name' => 'India FY26', 'effective_from' => '2026-04-01', 'status' => 'active',
            'tax' => $rules['income_tax'] + ['enabled' => '1'],
            'contributions' => $rules['contributions'], 'pt' => $rules['professional_tax'] + ['enabled' => '1']];
        $payload['tax']['slabs'] = array_map(fn ($s) => ['upto' => $s['upto'] ?? '', 'rate_percent' => $s['rate_percent']], $payload['tax']['slabs']);
        $payload['pt']['slabs'] = array_map(fn ($s) => ['upto' => $s['upto'] ?? '', 'amount' => $s['amount']], $payload['pt']['slabs']);
        unset($payload['tax']['deduct_employee_contributions']);
        $this->put('/t/acme/payroll/rule-packs/'.$pack->id, $payload)->assertSessionHasNoErrors();
        $this->assertSame('active', $pack->fresh()->status);

        // Preview: basic 50,000 / gross 1,00,000 → PF 12% of 15,000 ceiling = 1,800; ESI skipped (gross > 21,000); PT 200.
        $this->post('/t/acme/payroll/rule-packs/'.$pack->id.'/preview', ['basic' => '50000', 'gross' => '100000'])->assertSessionHas('rule_preview');
        $preview = collect(session('rule_preview'))->pluck('amount', 'name');
        $this->assertSame(money(180000, 'INR'), $preview['Provident Fund']);
        $this->assertArrayNotHasKey('ESI', $preview->all());

        $this->post('/t/acme/payroll/runs', ['period' => '2026-06', 'currency' => 'INR'])->assertRedirect();
        $run = $this->asTenant($tenant, fn () => PayrollRun::firstOrFail());
        $this->post("/t/acme/payroll/runs/{$run->public_id}/action", ['action' => 'process'])->assertSessionHasNoErrors();
        $slip = $this->asTenant($tenant, fn () => Payslip::firstOrFail());
        $lines = collect($slip->items)->keyBy('code');
        $this->assertSame(180000, $lines['STAT-PF']['amount_minor']);
        $this->assertSame(180000, $lines['STAT-PF-ER']['amount_minor']);
        $this->assertSame(20000, $lines['STAT-PT']['amount_minor']);
        $this->assertFalse($lines->has('STAT-ESI'));
        // Tax: 1,00,000 × 12 = 12,00,000 − 75,000 = 11,25,000 → slabs: 20,000 + 32,500 = 52,500; rebate (≤ 12 L) wipes it.
        $this->assertFalse($lines->has('STAT-TAX'));
        $this->assertSame(10000000 - 180000 - 20000, $slip->net_minor);

        // Journal: balanced, uses the component GL and the defaults.
        $csv = $this->get("/t/acme/payroll/runs/{$run->public_id}/journal")->streamedContent();
        $rows = array_map('str_getcsv', array_filter(explode("\n", trim($csv))));
        array_shift($rows);
        $debit = array_sum(array_map(fn ($r) => (float) $r[4], $rows));
        $credit = array_sum(array_map(fn ($r) => (float) $r[5], $rows));
        $this->assertEqualsWithDelta($debit, $credit, 0.001);
        $this->assertContains('5010', array_column($rows, 2));
        $this->assertContains('2100', array_column($rows, 2));
    }

    public function test_income_tax_above_rebate_and_one_active_pack(): void
    {
        [, $tenant] = $this->setupPayroll();
        $this->asTenant($tenant, function () {
            $pack = PayrollRulePack::create(['name' => 'T', 'currency' => 'INR', 'effective_from' => '2026-04-01', 'status' => 'active', 'rules' => RulePackEngine::templates()['india_sample']]);
            $basic = SalaryComponent::where('code', 'BASIC')->value('code');
            // Monthly taxable 1,50,000 → annual 18,00,000 − 75,000 = 17,25,000
            // slabs: 0 + 20,000 + 40,000 + 60,000 + (1,25,000 × 20% = 25,000) = 1,45,000; +4% cess = 1,50,800 → 12,567/month
            $lines = collect(app(RulePackEngine::class)->apply($pack, [['code' => $basic, 'type' => 'earning', 'amount_minor' => 15000000, 'source' => 'salary']]))->keyBy('code');
            $this->assertSame(1256667, $lines['STAT-TAX']['amount_minor']);
        });
    }
}
