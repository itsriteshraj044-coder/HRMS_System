<?php

namespace App\Http\Middleware;

use App\Models\TenantMembership;
use App\Models\User;
use App\Services\Auth\AuthArea;
use App\Support\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Alias "tenant.member". Runs after "tenant" + "auth".
 *
 * - The web login must have been made in THIS tenant (session binding):
 *   being signed in to company A never grants a session in company B.
 * - The membership must still be active and the account enabled; otherwise
 *   the user is signed out of this tenant immediately.
 * - People still using a password an administrator set are sent to choose their own first.
 */
class EnsureTenantMember
{
    /** Routes reachable while a password change is pending. */
    private const PASSWORD_EXEMPT = ['tenant.account.security', 'tenant.account.password', 'tenant.logout'];

    public function __construct(
        private readonly TenantContext $context,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $tenant = $this->context->get();
        $user = Auth::guard('web')->user();
        abort_if($tenant === null, 404);

        $loginUrl = route('tenant.login', ['tenant' => $tenant->slug]);

        if (! $user instanceof User || (int) $request->session()->get(AuthArea::SESSION_TENANT_KEY) !== $tenant->getKey()) {
            return $this->deny($request, $loginUrl);
        }

        $membership = $user->membershipFor($tenant);
        if (! $user->is_active || $membership?->status !== TenantMembership::STATUS_ACTIVE) {
            Auth::guard('web')->logout();
            $request->session()->forget(AuthArea::SESSION_TENANT_KEY);

            return $this->deny($request, $loginUrl, __('auth.access_revoked'));
        }

        $request->attributes->set('hrms.membership', $membership);

        // A member's own language preference overrides the workspace default.
        if ($user->locale && array_key_exists($user->locale, (array) config('hrms.locales'))) {
            app()->setLocale($user->locale);
        }

        if ($user->mustChangePassword()
            && ! $request->expectsJson()
            && ! in_array($request->route()?->getName(), self::PASSWORD_EXEMPT, true)) {
            return redirect()->route('tenant.account.security', ['tenant' => $tenant->slug])
                ->with('status', __('account.password.must_change'));
        }

        return $next($request);
    }

    private function deny(Request $request, string $loginUrl, ?string $message = null): Response
    {
        if ($request->expectsJson()) {
            return response()->json(['message' => $message ?? __('auth.unauthenticated')], 401);
        }

        if ($request->isMethod('GET')) {
            $request->session()->put('url.intended', $request->fullUrl());
        }

        return redirect()->to($loginUrl)->with('status', $message);
    }
}
