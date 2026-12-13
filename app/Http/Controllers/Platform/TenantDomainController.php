<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Models\TenantDomain;
use App\Services\Tenancy\DomainService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class TenantDomainController extends Controller
{
    public function __construct(private readonly DomainService $domains) {}

    public function index(Tenant $tenant): View
    {
        return view('platform.tenants.domains', [
            'tenant' => $tenant,
            'domains' => $tenant->domains()->orderByDesc('is_primary')->orderBy('domain')->get()->makeVisible('verification_token'),
            'service' => $this->domains,
            'subdomainBase' => config('hrms.subdomain_base'),
            'pathUrl' => url(config('hrms.tenant_path_prefix').'/'.$tenant->slug),
        ]);
    }

    public function store(Request $request, Tenant $tenant): RedirectResponse
    {
        $data = $request->validate([
            'type' => ['required', Rule::in([TenantDomain::TYPE_SUBDOMAIN, TenantDomain::TYPE_CUSTOM])],
            'domain' => ['required', 'string', 'max:253'],
        ]);
        $domain = $this->domains->add($tenant, $data['domain'], $data['type']);

        return back()->with('status', __('domains.added', ['domain' => $domain->domain]));
    }

    public function verify(Tenant $tenant, TenantDomain $domain): RedirectResponse
    {
        return $this->domains->verify($domain)
            ? back()->with('status', __('domains.verified', ['domain' => $domain->domain]))
            : back()->withErrors(['domain' => __('domains.errors.txt_not_found', ['host' => $this->domains->txtHost($domain)])]);
    }

    public function activate(Request $request, Tenant $tenant, TenantDomain $domain): RedirectResponse
    {
        $this->domains->activate($domain, $request->boolean('ssl_confirmed'));

        return back()->with('status', __('domains.activated', ['domain' => $domain->domain]));
    }

    public function disable(Tenant $tenant, TenantDomain $domain): RedirectResponse
    {
        $this->domains->disable($domain);

        return back()->with('status', __('domains.disabled', ['domain' => $domain->domain]));
    }

    public function primary(Tenant $tenant, TenantDomain $domain): RedirectResponse
    {
        $this->domains->makePrimary($domain);

        return back()->with('status', __('domains.primary_set', ['domain' => $domain->domain]));
    }

    public function destroy(Tenant $tenant, TenantDomain $domain): RedirectResponse
    {
        $this->domains->remove($domain);

        return back()->with('status', __('domains.removed'));
    }
}
