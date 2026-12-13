<?php

namespace App\Http\Middleware;

use App\Services\Auth\AuthArea;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/** Alias "area.guest": send already-signed-in people from login pages to their home. */
class RedirectIfAuthenticatedInArea
{
    public function handle(Request $request, Closure $next): Response
    {
        $area = AuthArea::fromRequest($request);

        $signedIn = $area->isTenant()
            ? Auth::guard('web')->check()
                && (int) $request->session()->get(AuthArea::SESSION_TENANT_KEY) === $area->tenant->getKey()
            : Auth::guard('platform')->check();

        return $signedIn ? redirect()->to($area->homeRoute()) : $next($request);
    }
}
