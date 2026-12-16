<?php

namespace App\Http\Middleware;

use App\Support\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Alias "platform.context". Platform panel requests operate across tenants,
 * so the tenant scope is explicitly bypassed for the request (including
 * route-model binding of tenant-owned models, which must use
 * ->scopeBindings() so a child always belongs to the {tenant} in the URL).
 *
 * Runs only after auth:platform + platform.password, so it never applies to a
 * request that is not an authenticated platform staff member.
 */
class PlatformContext
{
    public function __construct(private readonly TenantContext $context) {}

    public function handle(Request $request, Closure $next): Response
    {
        $this->context->forget();

        return $this->context->bypass(fn () => $next($request));
    }
}
