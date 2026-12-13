<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Models\Coupon;
use App\Models\Invoice;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\Tenant;
use App\Services\Billing\Entitlements;
use App\Services\Billing\Pricing;
use App\Services\Billing\SubscriptionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class SubscriptionController extends Controller
{
    public function __construct(
        private readonly SubscriptionService $subscriptions,
        private readonly Entitlements $entitlements,
    ) {}

    public function show(Tenant $tenant, Pricing $pricing): View
    {
        $current = $this->entitlements->currentSubscription($tenant);

        return view('platform.tenants.subscription', [
            'tenant' => $tenant,
            'current' => $current,
            'periodAmount' => $current ? $pricing->subscriptionPeriodAmount($current) : null,
            'history' => Subscription::withoutTenancy()->with('plan')->where('tenant_id', $tenant->id)->latest('id')->limit(20)->get(),
            'invoices' => Invoice::withoutTenancy()->where('tenant_id', $tenant->id)->latest('id')->limit(20)->get(),
            'plans' => Plan::query()->where('is_active', true)->orderBy('sort_order')->orderBy('name')->get(),
            'usage' => $this->entitlements->usageReport($tenant),
        ]);
    }

    public function store(Request $request, Tenant $tenant): RedirectResponse
    {
        $v = $request->validate([
            'plan_id' => ['required', Rule::exists('plans', 'id')->where('is_active', true)],
            'trial' => ['nullable', 'boolean'],
            'trial_days' => ['nullable', 'integer', 'min:1', 'max:365'],
            'quantity' => ['nullable', 'integer', 'min:0', 'max:10000000'],
            'module_keys' => ['nullable', 'array'],
            'module_keys.*' => ['string'],
            'coupon' => ['nullable', 'string', 'max:40'],
            'auto_renew' => ['nullable', 'boolean'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);
        $plan = Plan::findOrFail($v['plan_id']);

        $this->subscriptions->subscribe($tenant, $plan, [
            'trial' => $request->boolean('trial'),
            'trial_days' => $v['trial_days'] ?? null,
            'quantity' => $v['quantity'] ?? null,
            'module_keys' => $v['module_keys'] ?? [],
            'coupon' => $this->coupon($v['coupon'] ?? null),
            'auto_renew' => $request->has('auto_renew') ? $request->boolean('auto_renew') : null,
            'notes' => $v['notes'] ?? null,
        ]);

        return redirect()->route('platform.tenants.subscription', $tenant)->with('status', __('billing.subscription.started'));
    }

    public function change(Request $request, Tenant $tenant): RedirectResponse
    {
        $sub = $this->current($tenant);
        $v = $request->validate([
            'plan_id' => ['required', Rule::exists('plans', 'id')->where('is_active', true)],
            'quantity' => ['nullable', 'integer', 'min:0', 'max:10000000'],
            'module_keys' => ['nullable', 'array'],
            'module_keys.*' => ['string'],
        ]);
        $this->subscriptions->changePlan($sub, Plan::findOrFail($v['plan_id']), array_filter([
            'quantity' => $v['quantity'] ?? null,
            'module_keys' => $request->has('module_keys') ? ($v['module_keys'] ?? []) : null,
        ], fn ($x) => $x !== null));

        $sub->refresh();

        return redirect()->route('platform.tenants.subscription', $tenant)->with('status', $sub->scheduled_plan_id ? __('billing.subscription.downgrade_scheduled') : __('billing.subscription.changed'));
    }

    public function cancel(Request $request, Tenant $tenant): RedirectResponse
    {
        $request->validate(['when' => ['required', Rule::in(['now', 'period_end'])], 'confirm' => ['required', Rule::in([$tenant->slug])]], ['confirm.in' => __('tenants.confirm_mismatch')]);
        $this->subscriptions->cancel($this->current($tenant), $request->input('when') === 'now');

        return back()->with('status', __('billing.subscription.cancelled'));
    }

    public function resume(Tenant $tenant): RedirectResponse
    {
        $this->subscriptions->resume($this->current($tenant));

        return back()->with('status', __('billing.subscription.resumed'));
    }

    public function extendTrial(Request $request, Tenant $tenant): RedirectResponse
    {
        $v = $request->validate(['days' => ['required', 'integer', 'min:1', 'max:90']]);
        $this->subscriptions->extendTrial($this->current($tenant), (int) $v['days']);

        return back()->with('status', __('billing.subscription.trial_extended'));
    }

    public function toggleAutoRenew(Tenant $tenant): RedirectResponse
    {
        $sub = $this->current($tenant);
        $sub->forceFill(['auto_renew' => ! $sub->auto_renew])->save();
        app(\App\Services\Audit\AuditLogger::class)->log('subscription.auto_renew', $sub, tenant: $tenant, new: ['auto_renew' => $sub->auto_renew]);

        return back()->with('status', __('billing.subscription.updated'));
    }

    private function current(Tenant $tenant): Subscription
    {
        return $this->entitlements->currentSubscription($tenant)
            ?? throw ValidationException::withMessages(['subscription' => __('billing.subscription.none')]);
    }

    private function coupon(?string $code): ?Coupon
    {
        if (blank($code)) {
            return null;
        }

        return Coupon::where('code', strtoupper(trim($code)))->first()
            ?? throw ValidationException::withMessages(['coupon' => __('billing.coupon.unknown')]);
    }
}
