<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\Auth\AuthArea;
use App\Services\Auth\LoginResult;
use App\Services\Auth\LoginService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class LoginController extends Controller
{
    public function __construct(private readonly LoginService $login) {}

    public function create(Request $request): View
    {
        return view('auth.login', ['area' => AuthArea::fromRequest($request)]);
    }

    public function store(Request $request): RedirectResponse
    {
        $area = AuthArea::fromRequest($request);
        $data = $request->validate([
            'email' => ['required', 'string', 'email', 'max:190'],
            'password' => ['required', 'string', 'max:500'],
        ]);

        return match ($this->login->attempt($area, $data['email'], $data['password'], $request)) {
            LoginResult::Success => redirect()->to($this->intended($request, $area)),
            LoginResult::MfaRequired => redirect()->to($area->route('mfa.challenge')),
            LoginResult::Throttled => back()->withInput($request->only('email'))->withErrors(['email' => __('auth.throttle_generic')]),
            LoginResult::Failed => back()->withInput($request->only('email'))->withErrors(['email' => __('auth.failed')]),
        };
    }

    public function destroy(Request $request): RedirectResponse
    {
        $area = AuthArea::fromRequest($request);
        $this->login->logout($area, $request);

        return redirect()->to($area->route('login'))->with('status', __('auth.signed_out'));
    }

    /** Only follow an intended URL that belongs to the same area (and tenant). */
    public static function intended(Request $request, AuthArea $area): string
    {
        $intended = (string) $request->session()->pull('url.intended', '');
        $base = $area->isTenant()
            ? url(config('hrms.tenant_path_prefix').'/'.$area->tenant->slug).'/'
            : url('platform').'/';

        return $intended !== '' && str_starts_with($intended, $base) ? $intended : $area->homeRoute();
    }
}
