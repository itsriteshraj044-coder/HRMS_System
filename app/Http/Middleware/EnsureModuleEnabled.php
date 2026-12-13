<?php

namespace App\Http\Middleware;

use App\Services\Modules\ModuleManager;
use App\Support\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Usage: ->middleware('module:attendance')
 *
 * Blocks direct URL / API access to modules the tenant is not entitled to,
 * independent of whether navigation hides them.
 */
class EnsureModuleEnabled
{
    public function __construct(
        private readonly ModuleManager $modules,
        private readonly TenantContext $context,
    ) {}

    public function handle(Request $request, Closure $next, string ...$keys): Response
    {
        $tenant = $this->context->get();
        abort_if($tenant === null, 404);

        foreach ($keys as $key) {
            if (! $this->modules->isUsable($key, $tenant)) {
                if ($request->expectsJson()) {
                    return response()->json(['message' => __('modules.not_enabled'), 'module' => $key], 403);
                }
                abort(403, __('modules.not_enabled'));
            }
        }

        return $next($request);
    }
}
