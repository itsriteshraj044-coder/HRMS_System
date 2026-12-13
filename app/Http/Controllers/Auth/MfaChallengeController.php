<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\Auth\AuthArea;
use App\Services\Auth\LoginResult;
use App\Services\Auth\LoginService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class MfaChallengeController extends Controller
{
    public function __construct(private readonly LoginService $login) {}

    public function create(Request $request): View|RedirectResponse
    {
        $area = AuthArea::fromRequest($request);
        if ($this->login->pendingAccount($area, $request) === null) {
            return redirect()->to($area->route('login'));
        }

        return view('auth.mfa-challenge', ['area' => $area]);
    }

    public function store(Request $request): RedirectResponse
    {
        $area = AuthArea::fromRequest($request);
        $data = $request->validate(['code' => ['required', 'string', 'max:32']]);

        return match ($this->login->completeMfa($area, $data['code'], $request)) {
            LoginResult::Success => redirect()->to(LoginController::intended($request, $area)),
            LoginResult::Failed => $this->login->pendingAccount($area, $request)
                ? back()->withErrors(['code' => __('auth.mfa_invalid')])
                : redirect()->to($area->route('login'))->withErrors(['email' => __('auth.mfa_expired')]),
            default => redirect()->to($area->route('login'))->withErrors(['email' => __('auth.throttle_generic')]),
        };
    }
}
