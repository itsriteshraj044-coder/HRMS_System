<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Models\Module;
use App\Models\Plan;
use App\Models\Subscription;
use App\Services\Audit\AuditLogger;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class PlanController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function index(): View
    {
        $plans = Plan::query()->withCount(['subscriptions as active_subscriptions_count' => fn ($q) => $q->withoutGlobalScopes()->whereNull('ended_at')])
            ->orderBy('sort_order')->orderBy('name')->get();

        return view('platform.billing.plans.index', ['plans' => $plans]);
    }

    public function create(): View
    {
        return view('platform.billing.plans.form', ['plan' => new Plan(['currency' => 'USD', 'billing_model' => 'fixed', 'billing_interval' => 'monthly', 'grace_days' => 7, 'is_active' => true, 'is_public' => true, 'modules' => [], 'features' => []]), 'modules' => $this->modules()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request, null);
        $plan = Plan::create($data);
        $this->audit->log('plan.created', $plan, new: ['key' => $plan->key]);

        return redirect()->route('platform.plans.index')->with('status', __('billing.plans.saved'));
    }

    public function edit(Plan $plan): View
    {
        return view('platform.billing.plans.form', ['plan' => $plan, 'modules' => $this->modules()]);
    }

    public function update(Request $request, Plan $plan): RedirectResponse
    {
        $data = $this->validated($request, $plan);
        $old = $plan->only(array_keys($data));
        $plan->update($data);
        $this->audit->log('plan.updated', $plan, old: $old, new: $plan->only(array_keys($data)));

        return redirect()->route('platform.plans.index')->with('status', __('billing.plans.saved_existing'));
    }

    public function destroy(Plan $plan): RedirectResponse
    {
        $used = Subscription::withoutTenancy()->where('plan_id', $plan->id)->orWhere('scheduled_plan_id', $plan->id)->exists();
        if ($used) {
            return back()->withErrors(['plan' => __('billing.plans.in_use')]);
        }
        $this->audit->log('plan.deleted', $plan, old: ['key' => $plan->key]);
        $plan->delete();

        return redirect()->route('platform.plans.index')->with('status', __('billing.plans.deleted'));
    }

    private function modules()
    {
        return Module::query()->orderBy('sort_order')->get();
    }

    private function validated(Request $request, ?Plan $plan): array
    {
        $moduleKeys = Module::query()->pluck('key')->all();
        $money = ['nullable', 'regex:/^\d{1,12}(\.\d{1,3})?$/'];

        $v = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'key' => $plan ? ['prohibited'] : ['nullable', 'string', 'max:64', 'regex:/^[a-z0-9_]+$/', Rule::unique('plans', 'key')],
            'description' => ['nullable', 'string', 'max:1000'],
            'billing_model' => ['required', Rule::in(Plan::MODELS)],
            'billing_interval' => ['required', Rule::in(Plan::INTERVALS)],
            'currency' => ['required', 'string', 'size:3', 'alpha'],
            'price' => $money,
            'per_employee_price' => $money,
            'included_employees' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'setup_fee' => $money,
            'trial_days' => ['nullable', 'integer', 'min:0', 'max:365'],
            'grace_days' => ['nullable', 'integer', 'min:0', 'max:90'],
            'max_employees' => ['nullable', 'integer', 'min:1', 'max:10000000'],
            'max_admins' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'max_branches' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'storage_limit_mb' => ['nullable', 'integer', 'min:1', 'max:100000000'],
            'modules' => ['nullable', 'array'],
            'modules.*' => [Rule::in($moduleKeys)],
            'module_prices' => ['nullable', 'array'],
            'module_prices.*' => $money,
            'features' => ['nullable', 'array'],
            'features.*' => [Rule::in(Plan::FEATURES)],
            'is_public' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:10000'],
        ]);

        // Lifetime model ⇔ lifetime interval.
        if (($v['billing_model'] === 'lifetime') !== ($v['billing_interval'] === 'lifetime')) {
            throw \Illuminate\Validation\ValidationException::withMessages(['billing_interval' => __('billing.plans.lifetime_pair')]);
        }
        $currency = strtoupper($v['currency']);
        if ($plan !== null && $plan->currency !== $currency && Subscription::withoutTenancy()->where('plan_id', $plan->id)->exists()) {
            throw \Illuminate\Validation\ValidationException::withMessages(['currency' => __('billing.plans.currency_locked')]);
        }

        $modulePrices = [];
        if ($v['billing_model'] === 'module_based') {
            foreach ($v['module_prices'] ?? [] as $key => $price) {
                if ($price !== null && $price !== '' && in_array($key, $moduleKeys, true)) {
                    $modulePrices[$key] = Money::toMinor($price, $currency);
                }
            }
            if ($modulePrices === []) {
                throw \Illuminate\Validation\ValidationException::withMessages(['module_prices' => __('billing.plans.module_prices_required')]);
            }
        }

        $data = [
            'name' => $v['name'],
            'description' => $v['description'] ?? null,
            'billing_model' => $v['billing_model'],
            'billing_interval' => $v['billing_interval'],
            'currency' => $currency,
            'price_minor' => Money::toMinor($v['price'] ?? '0', $currency),
            'per_employee_minor' => $v['billing_model'] === 'per_employee' ? Money::toMinor($v['per_employee_price'] ?? '0', $currency) : 0,
            'included_employees' => (int) ($v['included_employees'] ?? 0),
            'setup_fee_minor' => Money::toMinor($v['setup_fee'] ?? '0', $currency),
            'trial_days' => (int) ($v['trial_days'] ?? 0),
            'grace_days' => (int) ($v['grace_days'] ?? 7),
            'modules' => array_values(array_unique($v['modules'] ?? [])),
            'module_prices' => $modulePrices ?: null,
            'features' => collect(Plan::FEATURES)->mapWithKeys(fn ($f) => [$f => in_array($f, $v['features'] ?? [], true)])->all(),
            'is_public' => $request->boolean('is_public'),
            'is_active' => $request->boolean('is_active'),
            'sort_order' => (int) ($v['sort_order'] ?? 0),
        ];
        foreach (Plan::LIMITS as $limit) {
            $data[$limit] = isset($v[$limit]) && $v[$limit] !== '' ? (int) $v[$limit] : null;
        }
        if ($plan === null) {
            $data['key'] = $v['key'] ?? Str::slug($v['name'], '_');
            if (Plan::where('key', $data['key'])->exists()) {
                $data['key'] .= '_'.Str::lower(Str::random(4));
            }
        }

        return $data;
    }
}
