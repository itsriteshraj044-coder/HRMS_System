<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\TenantMembership;
use App\Services\Tenancy\OwnershipService;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** The current owner hands ownership to another active member (password re-auth). */
class OwnershipController extends Controller
{
    public function __construct(private readonly TenantContext $context) {}

    public function edit(Request $request): View
    {
        $this->assertOwner($request);

        return view('tenant.settings.ownership', [
            'candidates' => TenantMembership::query()
                ->where('status', TenantMembership::STATUS_ACTIVE)
                ->where('is_owner', false)
                ->with('user:id,name,email')
                ->get()
                ->sortBy('user.name'),
        ]);
    }

    public function update(Request $request, OwnershipService $ownership): RedirectResponse
    {
        $this->assertOwner($request);
        $data = $request->validate([
            'membership_id' => ['required', 'integer'],
            'password' => ['required', 'string'],
        ]);
        if (! Hash::check($data['password'], $request->user()->password)) {
            throw ValidationException::withMessages(['password' => __('auth.password')]);
        }

        // Tenant-scoped lookup: a membership id from another tenant 404s.
        $membership = TenantMembership::query()->findOrFail($data['membership_id']);
        $ownership->transfer($this->context->get(), $membership);

        return redirect()->route('tenant.dashboard')->with('status', __('tenants.ownership_transferred'));
    }

    /** The permission alone is not enough: only the actual owner may transfer. */
    private function assertOwner(Request $request): void
    {
        abort_unless($request->attributes->get('hrms.membership')?->is_owner, 403);
    }
}
