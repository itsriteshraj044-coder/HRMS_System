<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\TenantMembership;
use App\Models\User;
use App\Services\Auth\AuthArea;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Sends reset links. The response is identical whether or not the account
 * exists (no enumeration). Tenant links are only sent to people with an
 * active membership in the tenant whose page was used.
 */
class PasswordResetLinkController extends Controller
{
    public function create(Request $request): View
    {
        return view('auth.forgot-password', ['area' => AuthArea::fromRequest($request)]);
    }

    public function store(Request $request): RedirectResponse
    {
        $area = AuthArea::fromRequest($request);
        $email = Str::lower(trim($request->validate(['email' => ['required', 'email', 'max:190']])['email']));

        $eligible = true;
        if ($area->isTenant()) {
            $user = User::query()->where('email', $email)->first();
            $eligible = $user !== null
                && $user->is_active
                && $user->membershipFor($area->tenant)?->status === TenantMembership::STATUS_ACTIVE;
        }

        if ($eligible) {
            // Broker throttling / unknown-user statuses are deliberately ignored.
            Password::broker($area->broker())->sendResetLink(['email' => $email]);
        }

        return back()->with('status', __('auth.reset_link_generic'));
    }
}
