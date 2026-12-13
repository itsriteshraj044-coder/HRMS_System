<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\TenantInvitation;
use App\Models\TenantMembership;
use App\Services\Audit\AuditLogger;
use App\Services\Auth\AuthArea;
use App\Services\Auth\LoginResult;
use App\Services\Auth\LoginService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\View\View;

/**
 * Accept an invitation to a workspace.
 *
 * - New people choose their password (this also verifies their email,
 *   since the token was delivered to it).
 * - People who already have an account elsewhere confirm with their
 *   existing password instead; their password is not replaced.
 * - Invitations are looked up inside the tenant scope, so a token can only
 *   be used on the workspace that issued it.
 */
class InvitationController extends Controller
{
    public function __construct(
        private readonly LoginService $login,
        private readonly AuditLogger $audit,
    ) {}

    public function show(Request $request): View|Response
    {
        $area = AuthArea::fromRequest($request);
        $invitation = $this->find((string) $request->route('token'));

        if ($invitation === null || ! $invitation->isUsable() || $invitation->membership->status !== TenantMembership::STATUS_INVITED) {
            return response()->view('auth.invitation-invalid', ['area' => $area], 410);
        }

        return view('auth.invitation', [
            'area' => $area,
            'invitation' => $invitation,
            'user' => $invitation->membership->user,
            'token' => (string) $request->route('token'),
        ]);
    }

    public function store(Request $request): RedirectResponse|Response
    {
        $area = AuthArea::fromRequest($request);
        $token = (string) $request->route('token');
        $invitation = $this->find($token);

        if ($invitation === null || ! $invitation->isUsable() || $invitation->membership->status !== TenantMembership::STATUS_INVITED) {
            return response()->view('auth.invitation-invalid', ['area' => $area], 410);
        }

        $user = $invitation->membership->user;
        $existingAccount = $user->hasChosenPassword();

        $data = $request->validate($existingAccount
            ? ['current_password' => ['required', 'string', 'max:500']]
            : [
                'name' => ['required', 'string', 'max:120'],
                'password' => ['required', 'confirmed', PasswordRule::defaults()],
            ]);

        if ($existingAccount && ! Hash::check($data['current_password'], $user->password)) {
            return back()->withErrors(['current_password' => __('auth.password')]);
        }

        $accepted = DB::transaction(function () use ($invitation, $user, $existingAccount, $data) {
            /** @var TenantInvitation $locked */
            $locked = TenantInvitation::query()->whereKey($invitation->getKey())->lockForUpdate()->first();
            if (! $locked->isUsable()) {
                return false;
            }

            if (! $existingAccount) {
                $user->forceFill([
                    'name' => $data['name'],
                    'password' => $data['password'],
                    'password_changed_at' => now(),
                ]);
            }
            $user->forceFill(['email_verified_at' => $user->email_verified_at ?? now()])->save();

            $invitation->membership->forceFill([
                'status' => TenantMembership::STATUS_ACTIVE,
                'joined_at' => now(),
            ])->save();
            $locked->forceFill(['accepted_at' => now()])->save();

            return true;
        });

        if (! $accepted) {
            return response()->view('auth.invitation-invalid', ['area' => $area], 410);
        }

        $this->audit->log('membership.invitation_accepted', $invitation->membership, tenant: $area->tenant, new: ['email' => $user->email]);

        $result = $this->login->startSession($area, $user->fresh(), $request);

        return $result === LoginResult::MfaRequired
            ? redirect()->to($area->route('mfa.challenge'))
            : redirect()->to($area->homeRoute())->with('status', __('auth.invitation_welcome', ['company' => $area->tenant->name]));
    }

    private function find(string $token): ?TenantInvitation
    {
        if ($token === '' || strlen($token) > 200) {
            return null;
        }

        return TenantInvitation::query()
            ->with('membership.user')
            ->where('token_hash', TenantInvitation::hashToken($token))
            ->first();
    }
}
