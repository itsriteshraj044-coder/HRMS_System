<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\Permission;
use App\Models\Role;
use App\Services\Access\DataScope;
use App\Services\Access\RoleManager;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Roles list + visual permission matrix (tenant permissions only). */
class RoleController extends Controller
{
    public function __construct(
        private readonly RoleManager $roles,
        private readonly TenantContext $context,
    ) {}

    public function index(): View
    {
        $roles = Role::query()
            ->where('guard', Permission::GUARD_TENANT)
            ->withCount(['memberships', 'permissions'])
            ->orderByDesc('is_system')
            ->orderBy('name')
            ->get();

        return view('tenant.roles.index', ['roles' => $roles, 'manager' => $this->roles]);
    }

    public function show(Role $role): View
    {
        return view('tenant.roles.form', $this->formData($role, readOnly: true));
    }

    public function create(): View
    {
        return view('tenant.roles.form', $this->formData(null));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request, null);
        $role = $this->roles->create($this->context->get(), $data['name'], $data['description'] ?? null, $this->grants($data));

        return redirect()->route('tenant.roles.show', $role)->with('status', __('roles.created'));
    }

    public function edit(Role $role): View|RedirectResponse
    {
        if (! $this->roles->isEditable($role)) {
            return redirect()->route('tenant.roles.show', $role)->with('status', __('roles.errors.owner_immutable'));
        }

        return view('tenant.roles.form', $this->formData($role));
    }

    public function update(Request $request, Role $role): RedirectResponse
    {
        abort_unless($this->roles->isEditable($role), 403, __('roles.errors.owner_immutable'));
        $data = $this->validated($request, $role);
        $this->roles->update($role, $data['name'], $data['description'] ?? null, $this->grants($data));

        return redirect()->route('tenant.roles.show', $role)->with('status', __('roles.updated'));
    }

    public function destroy(Role $role): RedirectResponse
    {
        $this->roles->delete($role);

        return redirect()->route('tenant.roles.index')->with('status', __('roles.deleted'));
    }

    private function validated(Request $request, ?Role $role): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:80', Rule::unique('roles', 'name')
                ->where('tenant_id', $this->context->id())
                ->where('guard', Permission::GUARD_TENANT)
                ->ignore($role?->getKey())],
            'description' => ['nullable', 'string', 'max:500'],
            'permissions' => ['nullable', 'array'],
            'permissions.*.enabled' => ['nullable', 'boolean'],
            'permissions.*.scope' => ['nullable', Rule::in(DataScope::ORDER)],
        ]);
    }

    /** @return array<int,string> permission id => scope (RoleManager re-validates guard + scope) */
    private function grants(array $data): array
    {
        $grants = [];
        foreach ($data['permissions'] ?? [] as $id => $row) {
            if (! empty($row['enabled'])) {
                $grants[(int) $id] = $row['scope'] ?? DataScope::ALL;
            }
        }

        return $grants;
    }

    private function formData(?Role $role, bool $readOnly = false): array
    {
        $granted = $role
            ? $role->permissions()->get()->mapWithKeys(fn ($p) => [$p->id => $p->pivot->scope])->all()
            : [];

        return [
            'role' => $role,
            'readOnly' => $readOnly || ($role && ! $this->roles->isEditable($role)),
            'groups' => Permission::query()->where('guard', Permission::GUARD_TENANT)->orderBy('group')->orderBy('key')->get()->groupBy('group'),
            'granted' => $granted,
            'scopes' => DataScope::ORDER,
        ];
    }
}
