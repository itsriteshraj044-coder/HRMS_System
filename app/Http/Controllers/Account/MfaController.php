<?php

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Account\Concerns\ResolvesAccount;
use App\Http\Controllers\Controller;
use App\Services\Audit\AuditLogger;
use App\Services\Auth\MfaManager;
use App\Services\Tenancy\TenantSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * MFA enrolment and management. Recovery codes are rendered directly in the
 * POST response (never flashed into the session) and are shown only once.
 */
class MfaController extends Controller
{
    use ResolvesAccount;

    public function __construct(
        private readonly MfaManager $mfa,
        private readonly AuditLogger $audit,
        private readonly TenantSettings $settings,
    ) {}

    public function create(Request $request): View|RedirectResponse
    {
        [$area, $account] = $this->resolve($request);

        if ($account->hasMfaEnabled()) {
            return redirect()->to($area->route('account.security'));
        }

        $secret = $this->mfa->beginSetup($account, $request->session());
        $issuer = $area->isTenant()
            ? ($area->tenant->branding?->product_name ?? $area->tenant->name)
            : config('hrms.product_name');
        $uri = $this->mfa->provisioningUri($account, $secret, $issuer);

        return view('account.mfa-setup', [
            'area' => $area,
            'layout' => $this->layout($area),
            'secret' => trim(chunk_split($secret, 4, ' ')),
            'qr' => $this->mfa->qrSvg($uri),
        ]);
    }

    public function store(Request $request): View|RedirectResponse
    {
        [$area, $account] = $this->resolve($request);
        $code = $request->validate(['code' => ['required', 'string', 'max:16']])['code'];

        if ($account->hasMfaEnabled()) {
            return redirect()->to($area->route('account.security'));
        }

        $codes = $this->mfa->confirmSetup($account, $code, $request->session());
        if ($codes === null) {
            throw ValidationException::withMessages(['code' => __('account.mfa.invalid_code')]);
        }

        $this->audit->log('auth.mfa_enabled', $account, tenant: $area->tenant);

        return view('account.recovery-codes', [
            'area' => $area,
            'layout' => $this->layout($area),
            'codes' => $codes,
            'justEnabled' => true,
        ]);
    }

    public function destroy(Request $request): RedirectResponse
    {
        [$area, $account] = $this->resolve($request);
        $this->confirmPassword($request, $account);

        $mandatory = $area->isPlatform()
            ? (bool) config('hrms.security.platform_mfa_required', true)
            : $this->settings->requiresMfa($area->tenant);
        if ($mandatory) {
            throw ValidationException::withMessages(['password' => __('account.mfa.cannot_disable')]);
        }

        $this->mfa->disable($account);
        $this->audit->log('auth.mfa_disabled', $account, tenant: $area->tenant);

        return redirect()->to($area->route('account.security'))->with('status', __('account.mfa.disabled'));
    }

    public function regenerate(Request $request): View
    {
        [$area, $account] = $this->resolve($request);
        abort_unless($account->hasMfaEnabled(), 404);
        $this->confirmPassword($request, $account);

        $codes = $this->mfa->regenerateRecoveryCodes($account);
        $this->audit->log('auth.mfa_recovery_regenerated', $account, tenant: $area->tenant);

        return view('account.recovery-codes', [
            'area' => $area,
            'layout' => $this->layout($area),
            'codes' => $codes,
            'justEnabled' => false,
        ]);
    }
}
