<?php

namespace App\Http\Middleware;

use App\Models\TenantMembership;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

/**
 * Alias "api.token". Runs after "tenant" and "auth:sanctum".
 * The token must belong to this workspace, the account and membership must
 * be active, and the member must still hold api.access. "write" routes also
 * require the token's write ability.
 */
class EnsureApiToken
{
    public function __construct(private readonly TenantContext $context) {}

    public function handle(Request $request, Closure $next, string $ability = 'read'): Response
    {
        $tenant = $this->context->get();
        $user = $request->user();
        $token = $user?->currentAccessToken();
        $deny = fn (int $status, string $key) => response()->json(['message' => __('api.errors.'.$key)], $status);

        if (! $user instanceof User || ! $tenant || ! $token || (int) $token->tenant_id !== (int) $tenant->getKey()) {
            return $deny(401, 'token');
        }
        $membership = $user->membershipFor($tenant);
        if (! $user->is_active || $membership?->status !== TenantMembership::STATUS_ACTIVE) {
            return $deny(401, 'membership');
        }
        // The rest of the app (Gate, RecordScope) reads the default guard's user.
        Auth::shouldUse('sanctum');
        if (! Gate::forUser($user)->allows('api.access')) {
            return $deny(403, 'no_access');
        }
        if (! $token->can($ability)) {
            return $deny(403, 'ability');
        }
        $request->attributes->set('hrms.membership', $membership);

        return $next($request);
    }
}
