<?php

namespace App\Http\Middleware;

use App\Models\PlatformAdmin;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Alias "platform.mfa". Platform staff must have MFA enabled before they can
 * use anything other than the enrolment screen and sign-out
 * (config hrms.security.platform_mfa_required, default true).
 */
class EnsurePlatformMfa
{
    private const EXEMPT = ['platform.account.mfa.create', 'platform.account.mfa.store', 'platform.logout'];

    public function handle(Request $request, Closure $next): Response
    {
        $admin = Auth::guard('platform')->user();

        if ($admin instanceof PlatformAdmin
            && config('hrms.security.platform_mfa_required', true)
            && ! $admin->hasMfaEnabled()
            && ! in_array($request->route()?->getName(), self::EXEMPT, true)) {
            return redirect()->route('platform.account.mfa.create')->with('status', __('account.mfa.required_platform'));
        }

        return $next($request);
    }
}
