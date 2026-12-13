<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\LoginEvent;
use App\Models\Role;
use App\Models\TenantMembership;
use App\Services\Audit\AuditLogger;
use App\Services\Auth\AuthArea;
use App\Services\Auth\LoginEventRecorder;
use App\Services\Auth\SessionManager;
use App\Services\Tenancy\MembershipService;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class MemberController extends Controller
{
    public function __construct(
        private readonly MembershipService $members,
        private readonly TenantContext $context,
    ) {}

    public function index(Request $request): View
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'in:invited,active,suspended,revoked'],
        ]);

        $memberships = TenantMembership::query()
            ->with(['user:id,name,email,last_login_at,mfa_enabled_at', 'roles:id,name,key'])
            ->when($filters['q'] ?? null, function ($q, $term) {
                $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $term).'%';
                $q->whereHas('user', fn ($u) => $u->where('name', 'like', $like)->orWhere('email', 'like', $like));
            })
            ->when($filters['status'] ?? null, fn ($q, $s) => $q->where('status', $s))
            ->orderByDesc('is_owner')
            ->orderBy('id')
            ->paginate(25)
            ->withQueryString();

        return view('tenant.members.index', ['memberships' => $memberships, 'filters' => $filters]);
    }

    public function create(): View
    {
        return view('tenant.members.create', ['roles' => $this->assignableRoles()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:190'],
            'roles' => ['required', 'array', 'min:1'],
            'roles.*' => ['integer'],
        ]);

        $this->members->invite($this->context->get(), $data['name'], $data['email'], $data['roles'], $request->user());

        return redirect()->route('tenant.members.index')->with('status', __('users.invited', ['email' => $data['email']]));
    }

    public function edit(TenantMembership $membership): View
    {
        $membership->load(['user', 'roles']);

        return view('tenant.members.edit', [
            'membership' => $membership,
            'roles' => $this->assignableRoles(),
        ]);
    }

    public function updateRoles(Request $request, TenantMembership $membership): RedirectResponse
    {
        $data = $request->validate([
            'roles' => [$membership->is_owner ? 'nullable' : 'required', 'array'],
            'roles.*' => ['integer'],
        ]);

        $this->members->assignRoles($this->context->get(), $membership, $data['roles'] ?? []);

        return redirect()->route('tenant.members.edit', $membership)->with('status', __('users.roles_updated'));
    }

    public function suspend(Request $request, TenantMembership $membership): RedirectResponse
    {
        $this->members->suspend($this->context->get(), $membership, $request->user());

        return back()->with('status', __('users.suspended'));
    }

    public function reactivate(TenantMembership $membership): RedirectResponse
    {
        $this->members->reactivate($this->context->get(), $membership);

        return back()->with('status', __('users.reactivated'));
    }

    public function resendInvitation(Request $request, TenantMembership $membership): RedirectResponse
    {
        $this->members->resendInvitation($this->context->get(), $membership, $request->user());

        return back()->with('status', __('users.invitation_resent'));
    }

    public function revokeSessions(TenantMembership $membership, SessionManager $sessions, AuditLogger $audit, LoginEventRecorder $events, Request $request): RedirectResponse
    {
        $count = $sessions->revokeAll($membership->user);
        $audit->log('membership.sessions_revoked', $membership, new: ['count' => $count]);
        $events->record(LoginEvent::SESSION_REVOKED, AuthArea::tenant($this->context->get()), $membership->user, request: $request, metadata: ['count' => $count, 'by_admin' => true]);

        return back()->with('status', __('users.sessions_revoked', ['count' => $count]));
    }

    private function assignableRoles()
    {
        return Role::query()->where('guard', 'tenant')->where('key', '!=', 'owner')->orderByDesc('is_system')->orderBy('name')->get();
    }
}
