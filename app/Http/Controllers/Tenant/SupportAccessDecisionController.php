<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\SupportAccessGrant;
use App\Services\Support\SupportAccessService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Company administrators approve, deny or revoke platform support access. */
class SupportAccessDecisionController extends Controller
{
    public function __construct(private readonly SupportAccessService $support) {}

    public function approve(Request $request, SupportAccessGrant $grant): RedirectResponse
    {
        $this->support->approve($grant, $request->user());

        return back()->with('status', __('support.approved'));
    }

    public function deny(Request $request, SupportAccessGrant $grant): RedirectResponse
    {
        $this->support->deny($grant, $request->user());

        return back()->with('status', __('support.denied'));
    }

    public function revoke(SupportAccessGrant $grant): RedirectResponse
    {
        $this->support->revoke($grant);

        return back()->with('status', __('support.revoked'));
    }
}
