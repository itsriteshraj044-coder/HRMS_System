<?php

namespace App\Http\Middleware;

use App\Enums\TenantStatus;
use App\Support\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Post-expiry restrictions for workspaces whose subscription expired or was
 * cancelled. Data is never deleted; access is limited per
 * config('billing.expired_access'):
 *   read_only    — pages stay visible, every change is blocked
 *   billing_only — only billing, account and sign-out remain
 */
class EnforceSubscriptionAccess
{
    private const ALWAYS_ALLOWED = ['tenant.logout', 'tenant.account.*', 'tenant.billing.*'];

    public function __construct(private readonly TenantContext $context) {}

    public function handle(Request $request, Closure $next): Response
    {
        $tenant = $this->context->get();
        if ($tenant === null || $tenant->status !== TenantStatus::Expired || $request->routeIs(...self::ALWAYS_ALLOWED)) {
            return $next($request);
        }

        if (config('billing.expired_access') === 'billing_only') {
            return $request->expectsJson()
                ? response()->json(['message' => __('billing.expired.billing_only')], 402)
                : redirect()->route('tenant.billing.index')->with('error', __('billing.expired.billing_only'));
        }

        if (! $request->isMethodSafe()) {
            return $request->expectsJson()
                ? response()->json(['message' => __('billing.expired.read_only')], 402)
                : back()->with('error', __('billing.expired.read_only'));
        }

        return $next($request);
    }
}
