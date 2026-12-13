<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Platform\TenantBrandingController;
use App\Services\Billing\Entitlements;
use App\Services\Tenancy\BrandingService;
use Illuminate\Validation\ValidationException;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Company Admin branding: only the fields the platform delegated. */
class BrandingController extends Controller
{
    public function __construct(
        private readonly BrandingService $branding,
        private readonly TenantContext $context,
    ) {}

    public function edit(): View
    {
        $tenant = $this->context->get();
        $branding = $this->branding->for($tenant);

        $licensed = app(Entitlements::class)->hasFeature($tenant, 'white_label');
        if (! $licensed) {
            session()->now('error', __('billing.feature_missing', ['feature' => __('billing.features.white_label')]));
        }

        return view('tenant.settings.branding', [
            'tenant' => $tenant,
            'branding' => $branding,
            // Without the white-label feature nothing is editable by the company.
            'editable' => $licensed ? ($branding->tenant_editable_fields ?? []) : [],
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $tenant = $this->context->get();
        $branding = $this->branding->for($tenant);
        $allowed = $branding->tenant_editable_fields ?? [];
        if (! app(Entitlements::class)->hasFeature($tenant, 'white_label')) {
            throw ValidationException::withMessages(['branding' => __('billing.feature_missing', ['feature' => __('billing.features.white_label')])]);
        }

        $request->validate(TenantBrandingController::rules());

        // Only submitted, delegated fields are passed on; the service rejects anything else.
        $input = collect($request->only(TenantBrandingController::TEXT_INPUTS))
            ->filter(fn ($v, $k) => $request->exists($k))
            ->all();

        $this->branding->update(
            $tenant,
            $input,
            TenantBrandingController::files($request),
            (array) $request->input('remove', []),
            allowed: $allowed,
        );

        return back()->with('status', __('branding.saved'));
    }
}
