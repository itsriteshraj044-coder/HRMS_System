<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\SupportAccessGrant;
use Illuminate\View\View;

/** Company security page: platform support-access requests and approvals. */
class SecuritySettingsController extends Controller
{
    public function edit(): View
    {
        return view('tenant.settings.security', [
            // Tenant-scoped automatically; platform staff shown by name so the company knows who asks.
            'grants' => SupportAccessGrant::query()
                ->with(['platformAdmin:id,name,email', 'decidedBy:id,name'])
                ->latest('id')
                ->limit(20)
                ->get(),
        ]);
    }
}
