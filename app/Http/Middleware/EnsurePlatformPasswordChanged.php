<?php

namespace App\Http\Middleware;

use App\Models\PlatformAdmin;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Alias "platform.password". Platform staff whose password was set by another
 * administrator must choose their own before using anything other than the
 * security page and sign-out.
 */
class EnsurePlatformPasswordChanged
{
    private const EXEMPT = ['platform.account.security', 'platform.account.password', 'platform.logout'];

    public function handle(Request $request, Closure $next): Response
    {
        $admin = Auth::guard('platform')->user();

        if ($admin instanceof PlatformAdmin
            && $admin->mustChangePassword()
            && ! in_array($request->route()?->getName(), self::EXEMPT, true)) {
            return redirect()->route('platform.account.security')->with('status', __('account.password.must_change'));
        }

        return $next($request);
    }
}
