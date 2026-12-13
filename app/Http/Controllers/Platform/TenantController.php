<?php

namespace App\Http\Controllers\Platform;

use App\Enums\TenantStatus;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Industry;
use App\Models\SupportAccessGrant;
use App\Models\Tenant;
use App\Models\TenantMembership;
use App\Notifications\TenantInvitationNotification;
use App\Services\Audit\AuditLogger;
use App\Services\Modules\ModuleManager;
use App\Services\Support\SupportAccessService;
use App\Services\Tenancy\OwnershipService;
use App\Services\Tenancy\TenantExporter;
use App\Services\Tenancy\TenantLifecycle;
use App\Services\Tenancy\TenantProvisioner;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TenantController extends Controller
{
    public function __construct(private readonly TenantLifecycle $lifecycle) {}

    public function index(Request $request): View
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in(array_column(TenantStatus::cases(), 'value'))],
            'industry' => ['nullable', 'integer'],
        ]);

        $tenants = Tenant::query()
            ->with('industry:id,name')
            ->withCount(['memberships as members_count' => fn ($q) => $q->withoutGlobalScopes()->where('status', 'active')])
            ->when($filters['q'] ?? null, function ($q, $term) {
                $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $term).'%';
                $q->where(fn ($w) => $w->where('name', 'like', $like)->orWhere('slug', 'like', $like)->orWhere('legal_name', 'like', $like));
            })
            ->when($filters['status'] ?? null, fn ($q, $s) => $q->where('status', $s))
            ->when($filters['industry'] ?? null, fn ($q, $i) => $q->where('industry_id', $i))
            ->latest('id')
            ->paginate(20)
            ->withQueryString();

        return view('platform.tenants.index', [
            'tenants' => $tenants,
            'filters' => $filters,
            'industries' => Industry::query()->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function show(Request $request, Tenant $tenant, ModuleManager $modules, SupportAccessService $support): View
    {
        $tenant->load(['industry', 'branding', 'domains']);

        return view('platform.tenants.show', [
            'tenant' => $tenant,
            'members' => TenantMembership::query()->where('tenant_id', $tenant->id)->with(['user:id,name,email,last_login_at', 'roles:id,name'])->orderByDesc('is_owner')->limit(50)->get(),
            'memberCounts' => TenantMembership::query()->where('tenant_id', $tenant->id)->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status')->all(),
            'owner' => TenantMembership::query()->where('tenant_id', $tenant->id)->where('is_owner', true)->with('user:id,name,email')->first(),
            'enabledModules' => $modules->catalogue()->only($modules->enabledKeys($tenant))->values(),
            'activity' => AuditLog::query()->where('tenant_id', $tenant->id)->latest('id')->limit(15)->get(),
            'grants' => SupportAccessGrant::query()->where('tenant_id', $tenant->id)->with('platformAdmin:id,name,email')->latest('id')->limit(10)->get(),
            'myGrant' => $support->activeGrant($tenant, $request->user('platform')),
            'canDelete' => $this->lifecycle->canBeDeleted($tenant),
            'retentionDays' => $this->lifecycle->retentionDays(),
        ]);
    }

    public function edit(Tenant $tenant): View
    {
        return view('platform.tenants.edit', [
            'tenant' => $tenant,
            'industries' => Industry::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function update(Request $request, Tenant $tenant, AuditLogger $audit): RedirectResponse
    {
        $data = $request->validate(OnboardingController::companyRules() + OnboardingController::regionalRules() + [
            'industry_id' => ['nullable', 'integer', Rule::exists('industries', 'id')],
            'max_employees' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            'max_admins' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'max_branches' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'storage_limit_mb' => ['nullable', 'integer', 'min:10', 'max:10000000'],
            'trial_ends_at' => ['nullable', 'date'],
        ]);
        unset($data['slug']); // the workspace address is immutable after launch

        $old = $tenant->only(array_keys($data));
        $tenant->fill($data)->save();
        $audit->log('tenant.updated', $tenant, tenant: $tenant, old: $old, new: $tenant->only(array_keys($data)));

        return redirect()->route('platform.tenants.show', $tenant)->with('status', __('tenants.updated'));
    }

    public function suspend(Request $request, Tenant $tenant): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:255']]);
        $this->lifecycle->suspend($tenant, $data['reason']);

        return back()->with('status', __('tenants.suspended'));
    }

    public function reactivate(Tenant $tenant): RedirectResponse
    {
        $this->lifecycle->reactivate($tenant);

        return back()->with('status', __('tenants.reactivated'));
    }

    public function archive(Request $request, Tenant $tenant): RedirectResponse
    {
        $request->validate(['confirm_slug' => ['required', 'string']]);
        if (! hash_equals($tenant->slug, trim((string) $request->input('confirm_slug')))) {
            throw ValidationException::withMessages(['confirm_slug' => __('tenants.errors.slug_mismatch')]);
        }
        $this->lifecycle->archive($tenant);

        return back()->with('status', __('tenants.archived'));
    }

    public function restore(Tenant $tenant): RedirectResponse
    {
        $this->lifecycle->restore($tenant);

        return back()->with('status', __('tenants.restored'));
    }

    public function destroy(Request $request, Tenant $tenant): RedirectResponse
    {
        $data = $request->validate([
            'confirm_slug' => ['required', 'string'],
            'password' => ['required', 'string'],
        ]);
        if (! Hash::check($data['password'], $request->user('platform')->password)) {
            throw ValidationException::withMessages(['password' => __('auth.password')]);
        }

        $this->lifecycle->delete($tenant, $data['confirm_slug']);

        return redirect()->route('platform.tenants.index')->with('status', __('tenants.deleted'));
    }

    public function export(Tenant $tenant, TenantExporter $exporter): StreamedResponse
    {
        return $exporter->stream($tenant);
    }

    public function transferOwnership(Request $request, Tenant $tenant, OwnershipService $ownership): RedirectResponse
    {
        $data = $request->validate(['membership_id' => ['required', 'integer']]);
        $membership = TenantMembership::query()->where('tenant_id', $tenant->id)->findOrFail($data['membership_id']);
        $ownership->transfer($tenant, $membership);

        return back()->with('status', __('tenants.ownership_transferred'));
    }

    public function resendOwnerInvitation(Tenant $tenant, TenantProvisioner $provisioner, AuditLogger $audit): RedirectResponse
    {
        $owner = TenantMembership::query()->where('tenant_id', $tenant->id)->where('is_owner', true)->with('user')->firstOrFail();
        if ($owner->status !== TenantMembership::STATUS_INVITED) {
            throw ValidationException::withMessages(['owner' => __('users.errors.not_invited')]);
        }

        $token = $provisioner->issueInvitation($tenant, $owner, $owner->user->email);
        $owner->user->notify(new TenantInvitationNotification($tenant, $token));
        $audit->log('tenant.owner_invitation_resent', $tenant, tenant: $tenant, new: ['email' => $owner->user->email]);

        return back()->with('status', __('users.invitation_resent'));
    }
}
