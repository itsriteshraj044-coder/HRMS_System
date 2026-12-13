<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Support\Tenancy\TenantContext;
use Illuminate\View\View;

/** Branded workspace entry page for a tenant. */
class WorkspaceHomeController extends Controller
{
    public function __invoke(TenantContext $context): View
    {
        $tenant = $context->get();
        $tenant->loadMissing('branding');

        return view('tenant.home', [
            'tenant' => $tenant,
            'branding' => $tenant->branding,
        ]);
    }
}
