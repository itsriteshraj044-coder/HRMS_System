<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Models\Coupon;
use App\Models\Invoice;
use App\Models\Plan;
use App\Models\TaxRate;
use App\Services\Audit\AuditLogger;
use App\Services\Billing\Gateways\GatewayRegistry;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Coupons, tax rates and gateway status. */
class BillingSettingsController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function index(GatewayRegistry $gateways): View
    {
        return view('platform.billing.settings', [
            'coupons' => Coupon::query()->latest()->get(),
            'taxRates' => TaxRate::query()->orderBy('country_code')->orderBy('name')->get(),
            'plans' => Plan::query()->orderBy('name')->get(['key', 'name']),
            'gateways' => collect(GatewayRegistry::KEYS)->mapWithKeys(fn ($k) => [$k => $gateways->get($k)->isEnabled()]),
        ]);
    }

    public function storeCoupon(Request $request): RedirectResponse
    {
        $v = $request->validate([
            'code' => ['required', 'string', 'max:40', 'regex:/^[A-Za-z0-9_-]+$/', Rule::unique('coupons', 'code')->where(fn ($q) => $q)],
            'description' => ['nullable', 'string', 'max:255'],
            'type' => ['required', Rule::in(['percent', 'fixed'])],
            'value' => ['required', 'regex:/^\d{1,12}(\.\d{1,3})?$/'],
            'currency' => ['nullable', 'required_if:type,fixed', 'string', 'size:3', 'alpha'],
            'max_redemptions' => ['nullable', 'integer', 'min:1'],
            'valid_from' => ['nullable', 'date'],
            'valid_until' => ['nullable', 'date', 'after_or_equal:valid_from'],
            'plan_keys' => ['nullable', 'array'],
            'plan_keys.*' => [Rule::exists('plans', 'key')],
        ]);
        if (Coupon::where('code', strtoupper($v['code']))->exists()) {
            throw ValidationException::withMessages(['code' => __('validation.unique', ['attribute' => 'code'])]);
        }

        if ($v['type'] === 'percent') {
            $bp = (int) bcmul($v['value'], '100', 0);
            if ($bp < 1 || $bp > 10000) {
                throw ValidationException::withMessages(['value' => __('billing.coupon.percent_range')]);
            }
            $value = $bp;
            $currency = null;
        } else {
            $currency = strtoupper($v['currency']);
            $value = Money::toMinor($v['value'], $currency);
        }

        $coupon = Coupon::create([
            'code' => $v['code'], 'description' => $v['description'] ?? null, 'type' => $v['type'],
            'value' => $value, 'currency' => $currency, 'max_redemptions' => $v['max_redemptions'] ?? null,
            'valid_from' => $v['valid_from'] ?? null, 'valid_until' => isset($v['valid_until']) ? \Illuminate\Support\Carbon::parse($v['valid_until'])->endOfDay() : null,
            'plan_keys' => $v['plan_keys'] ?? null,
        ]);
        $this->audit->log('coupon.created', $coupon, new: ['code' => $coupon->code]);

        return back()->with('status', __('billing.coupon.saved'));
    }

    public function toggleCoupon(Coupon $coupon): RedirectResponse
    {
        $coupon->update(['is_active' => ! $coupon->is_active]);
        $this->audit->log('coupon.toggled', $coupon, new: ['is_active' => $coupon->is_active]);

        return back()->with('status', __('billing.coupon.updated'));
    }

    public function destroyCoupon(Coupon $coupon): RedirectResponse
    {
        if (Invoice::withoutTenancy()->where('coupon_id', $coupon->id)->exists()) {
            return back()->withErrors(['coupon' => __('billing.coupon.in_use')]);
        }
        $this->audit->log('coupon.deleted', $coupon, old: ['code' => $coupon->code]);
        $coupon->delete();

        return back()->with('status', __('billing.coupon.deleted'));
    }

    public function storeTax(Request $request): RedirectResponse
    {
        $v = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'rate' => ['required', 'regex:/^\d{1,2}(\.\d{1,2})?$|^100(\.0{1,2})?$/'],
            'country_code' => ['nullable', 'string', 'size:2', 'alpha'],
            'is_inclusive' => ['nullable', 'boolean'],
            'is_default' => ['nullable', 'boolean'],
        ]);
        if ($request->boolean('is_default')) {
            TaxRate::query()->update(['is_default' => false]);
        }
        $tax = TaxRate::create([
            'name' => $v['name'],
            'rate_bp' => (int) bcmul($v['rate'], '100', 0),
            'country_code' => isset($v['country_code']) ? strtoupper($v['country_code']) : null,
            'is_inclusive' => $request->boolean('is_inclusive'),
            'is_default' => $request->boolean('is_default'),
        ]);
        $this->audit->log('tax_rate.created', $tax, new: ['name' => $tax->name, 'rate_bp' => $tax->rate_bp]);

        return back()->with('status', __('billing.tax.saved'));
    }

    public function toggleTax(TaxRate $taxRate): RedirectResponse
    {
        $taxRate->update(['is_active' => ! $taxRate->is_active]);
        $this->audit->log('tax_rate.toggled', $taxRate, new: ['is_active' => $taxRate->is_active]);

        return back()->with('status', __('billing.tax.updated'));
    }

    public function destroyTax(TaxRate $taxRate): RedirectResponse
    {
        // Invoices snapshot the name and rate, so deleting a rate never alters history.
        $this->audit->log('tax_rate.deleted', $taxRate, old: ['name' => $taxRate->name]);
        $taxRate->delete();

        return back()->with('status', __('billing.tax.deleted'));
    }
}
