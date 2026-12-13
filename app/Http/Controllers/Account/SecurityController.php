<?php

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Account\Concerns\ResolvesAccount;
use App\Http\Controllers\Controller;
use App\Models\LoginEvent;
use App\Services\Audit\AuditLogger;
use App\Services\Auth\LoginEventRecorder;
use App\Services\Auth\MfaManager;
use App\Services\Auth\SessionManager;
use App\Services\Tenancy\TenantSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** "My account → Security": password, MFA status, devices, sign-in history. */
class SecurityController extends Controller
{
    use ResolvesAccount;

    public function __construct(
        private readonly SessionManager $sessions,
        private readonly LoginEventRecorder $events,
        private readonly MfaManager $mfa,
        private readonly AuditLogger $audit,
        private readonly TenantSettings $settings,
    ) {}

    public function show(Request $request): View
    {
        [$area, $account] = $this->resolve($request);

        return view('account.security', [
            'area' => $area,
            'layout' => $this->layout($area),
            'account' => $account,
            'sessions' => $this->sessions->forAccount($account, $request->session()->getId()),
            'sessionsSupported' => $this->sessions->supported(),
            'history' => $this->events->recentFor($area->guard(), $account),
            'recoveryRemaining' => $this->mfa->remainingRecoveryCodes($account),
            'mfaMandatory' => $area->isPlatform()
                ? (bool) config('hrms.security.platform_mfa_required', true)
                : $this->settings->requiresMfa($area->tenant),
        ]);
    }

    public function updatePassword(Request $request): RedirectResponse
    {
        [$area, $account] = $this->resolve($request);

        $data = $request->validate([
            'current_password' => ['required', 'string', 'max:500'],
            'password' => ['required', 'confirmed', PasswordRule::defaults()],
        ]);

        if (! Hash::check($data['current_password'], $account->password)) {
            throw ValidationException::withMessages(['current_password' => __('auth.password')]);
        }
        if (Hash::check($data['password'], $account->password)) {
            throw ValidationException::withMessages(['password' => __('account.password.same')]);
        }

        $account->forceFill(['password' => $data['password'], 'password_changed_at' => now()])->save();

        $request->session()->regenerate();
        $revoked = $this->sessions->revokeOthers($account, $request->session()->getId());

        $this->events->record(LoginEvent::PASSWORD_CHANGED, $area, $account, request: $request, metadata: ['other_sessions_revoked' => $revoked]);
        $this->audit->log('auth.password_changed', $account, tenant: $area->tenant);

        return back()->with('status', __('account.password.updated'));
    }
}
