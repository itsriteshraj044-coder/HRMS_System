<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Models\PlatformAdmin;
use App\Services\Platform\PlatformStaffService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\View\View;

class StaffController extends Controller
{
    public function __construct(private readonly PlatformStaffService $staff) {}

    public function index(): View
    {
        return view('platform.staff.index', [
            'admins' => PlatformAdmin::query()->with('roles:id,key,name')->orderBy('name')->get(),
            'roles' => $this->staff->roles(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:190'],
            'role' => ['required', 'string'],
            'password' => ['required', 'confirmed', PasswordRule::defaults()],
        ]);
        $this->staff->create($data['name'], $data['email'], $data['role'], $data['password']);

        return back()->with('status', __('staff.created', ['email' => $data['email']]));
    }

    public function updateRole(Request $request, PlatformAdmin $admin): RedirectResponse
    {
        $this->staff->changeRole($admin, (string) $request->validate(['role' => ['required', 'string']])['role'], $request->user('platform'));

        return back()->with('status', __('staff.role_changed'));
    }

    public function deactivate(Request $request, PlatformAdmin $admin): RedirectResponse
    {
        $this->staff->deactivate($admin, $request->user('platform'));

        return back()->with('status', __('staff.deactivated'));
    }

    public function reactivate(Request $request, PlatformAdmin $admin): RedirectResponse
    {
        $this->staff->reactivate($admin, $request->user('platform'));

        return back()->with('status', __('staff.reactivated'));
    }

    public function resetPassword(Request $request, PlatformAdmin $admin): RedirectResponse
    {
        $data = $request->validate(['password' => ['required', 'confirmed', PasswordRule::defaults()]]);
        $this->staff->resetPassword($admin, $data['password'], $request->user('platform'));

        return back()->with('status', __('staff.password_reset'));
    }
}
