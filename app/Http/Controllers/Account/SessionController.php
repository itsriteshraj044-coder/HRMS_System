<?php

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Account\Concerns\ResolvesAccount;
use App\Http\Controllers\Controller;
use App\Models\LoginEvent;
use App\Services\Auth\LoginEventRecorder;
use App\Services\Auth\SessionManager;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class SessionController extends Controller
{
    use ResolvesAccount;

    public function __construct(
        private readonly SessionManager $sessions,
        private readonly LoginEventRecorder $events,
    ) {}

    public function destroy(Request $request): RedirectResponse
    {
        [$area, $account] = $this->resolve($request);
        $id = (string) $request->route('session');

        // The current session is ended with "Sign out", not from the device list.
        abort_if($id === $request->session()->getId(), 422);

        $revoked = $this->sessions->revoke($account, $id);
        abort_unless($revoked, 404);

        $this->events->record(LoginEvent::SESSION_REVOKED, $area, $account, request: $request, metadata: ['count' => 1]);

        return back()->with('status', __('account.sessions.revoked'));
    }

    public function destroyOthers(Request $request): RedirectResponse
    {
        [$area, $account] = $this->resolve($request);
        $this->confirmPassword($request, $account);

        $count = $this->sessions->revokeOthers($account, $request->session()->getId());
        $this->events->record(LoginEvent::SESSION_REVOKED, $area, $account, request: $request, metadata: ['count' => $count]);

        return back()->with('status', __('account.sessions.revoked_others', ['count' => $count]));
    }
}
