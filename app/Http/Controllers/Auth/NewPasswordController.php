<?php

namespace App\Http\Controllers\Auth;

use App\Contracts\SecuredAccount;
use App\Http\Controllers\Controller;
use App\Models\LoginEvent;
use App\Services\Audit\AuditLogger;
use App\Services\Auth\AuthArea;
use App\Services\Auth\LoginEventRecorder;
use App\Services\Auth\LoginService;
use App\Services\Auth\SessionManager;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\View\View;

class NewPasswordController extends Controller
{
    public function __construct(
        private readonly LoginService $login,
        private readonly SessionManager $sessions,
        private readonly LoginEventRecorder $events,
        private readonly AuditLogger $audit,
    ) {}

    public function create(Request $request): View
    {
        return view('auth.reset-password', [
            'area' => AuthArea::fromRequest($request),
            'token' => (string) $request->route('token'),
            'email' => (string) $request->query('email', ''),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $area = AuthArea::fromRequest($request);
        $data = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'email', 'max:190'],
            'password' => ['required', 'confirmed', PasswordRule::defaults()],
        ]);
        $data['email'] = Str::lower(trim($data['email']));

        $status = Password::broker($area->broker())->reset(
            $data,
            function (SecuredAccount $account, string $password) use ($area, $request) {
                if (! $this->login->hasAreaAccess($area, $account)) {
                    return; // no membership in this tenant: token is consumed, nothing changes
                }

                $account->forceFill([
                    'password' => $password,
                    'password_changed_at' => now(),
                    'failed_login_attempts' => 0,
                    'locked_until' => null,
                    'remember_token' => Str::random(60),
                ])->save();

                $this->sessions->revokeAll($account);
                $this->events->record(LoginEvent::PASSWORD_RESET, $area, $account, request: $request);
                $this->audit->log('auth.password_reset', $account, tenant: $area->tenant);
                event(new PasswordReset($account));
            },
        );

        if ($status === Password::PASSWORD_RESET) {
            return redirect()->to($area->route('login'))->with('status', __('auth.password_reset_done'));
        }

        return back()->withInput($request->only('email'))->withErrors(['email' => __('auth.reset_invalid')]);
    }
}
