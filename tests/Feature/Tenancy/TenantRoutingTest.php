<?php

namespace Tests\Feature\Tenancy;

use App\Enums\TenantStatus;
use App\Models\Module;
use App\Models\TenantDomain;
use App\Services\Modules\ModuleManager;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class TenantRoutingTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private function addDomain($tenant, string $domain, string $status = TenantDomain::STATUS_ACTIVE, bool $verified = true): void
    {
        $this->context()->bypass(function () use ($tenant, $domain, $status, $verified) {
            $d = new TenantDomain([
                'domain' => $domain,
                'type' => TenantDomain::TYPE_CUSTOM,
                'status' => $status,
                'verification_token' => str_repeat('a', 40),
                'verified_at' => $verified ? now() : null,
            ]);
            $d->tenant_id = $tenant->id;
            $d->save();
        });
    }

    public function test_platform_landing_renders_on_central_host(): void
    {
        $this->get('/')->assertOk()->assertSee(config('hrms.product_name'));
    }

    public function test_path_based_workspace_shows_tenant_branding(): void
    {
        $this->provision(['slug' => 'acme', 'name' => 'Acme Corp', 'branding' => ['primary_color' => '#123abc', 'welcome_message' => 'Hello team']]);

        $this->get('/t/acme')
            ->assertOk()
            ->assertSee('Acme Corp')
            ->assertSee('Hello team')
            ->assertSee('--brand-primary:#123ABC', false);
    }

    public function test_branding_of_one_tenant_never_leaks_to_another(): void
    {
        $this->provision(['slug' => 'alpha', 'name' => 'Alpha Ltd', 'branding' => ['primary_color' => '#111111']]);
        $this->provision(['slug' => 'bravo', 'name' => 'Bravo Ltd', 'branding' => ['primary_color' => '#222222']]);

        $this->get('/t/bravo')->assertOk()->assertSee('Bravo Ltd')->assertDontSee('Alpha Ltd')
            ->assertSee('--brand-primary:#222222', false)->assertDontSee('#111111', false);
    }

    public function test_unknown_or_malformed_slug_returns_404(): void
    {
        $this->get('/t/does-not-exist')->assertNotFound();
        $this->get('/t/'.urlencode("x' OR 1=1"))->assertNotFound();
    }

    public function test_archived_workspace_is_hidden_and_suspended_is_blocked(): void
    {
        $archived = $this->tenant(['slug' => 'gone']);
        $suspended = $this->tenant(['slug' => 'paused']);
        $archived->update(['status' => TenantStatus::Archived]);
        $suspended->update(['status' => TenantStatus::Suspended]);

        $this->get('/t/gone')->assertNotFound();
        $this->get('/t/paused')->assertForbidden()->assertSee(__('tenancy.unavailable.suspended'));
    }

    public function test_expired_workspace_remains_reachable_for_restricted_access(): void
    {
        $tenant = $this->tenant(['slug' => 'lapsed']);
        $tenant->update(['status' => TenantStatus::Expired]);

        $this->get('/t/lapsed')->assertOk();
    }

    public function test_verified_custom_domain_serves_its_tenant(): void
    {
        $tenant = $this->tenant(['slug' => 'acme', 'name' => 'Acme Corp']);
        $this->addDomain($tenant, 'hr.acme-client.com');

        $this->get('http://hr.acme-client.com/')->assertOk()->assertSee('Acme Corp');
        $this->get('http://HR.Acme-Client.com/t/acme')->assertOk()->assertSee('Acme Corp');
    }

    public function test_tenant_domain_cannot_reach_another_tenants_workspace(): void
    {
        $acme = $this->tenant(['slug' => 'acme']);
        $this->tenant(['slug' => 'rival', 'name' => 'Rival Inc']);
        $this->addDomain($acme, 'hr.acme-client.com');

        $this->get('http://hr.acme-client.com/t/rival')->assertNotFound();
    }

    public function test_unverified_disabled_or_unknown_domains_are_rejected(): void
    {
        $tenant = $this->tenant(['slug' => 'acme']);
        $this->addDomain($tenant, 'pending.acme.com', TenantDomain::STATUS_PENDING, false);
        $this->addDomain($tenant, 'disabled.acme.com', TenantDomain::STATUS_DISABLED, true);

        $this->get('http://pending.acme.com/')->assertNotFound();
        $this->get('http://disabled.acme.com/')->assertNotFound();
        $this->get('http://attacker.example/')->assertNotFound();
        $this->get('http://attacker.example/t/acme')->assertNotFound();
    }

    public function test_tenant_context_is_active_inside_tenant_routes(): void
    {
        $tenant = $this->tenant(['slug' => 'acme']);
        Route::middleware(['web', 'tenant'])->get('/t/{tenant}/__probe', fn (TenantContext $c) => (string) $c->id());

        $this->get('/t/acme/__probe')->assertOk()->assertSeeText((string) $tenant->id);
    }

    public function test_module_middleware_blocks_direct_access_to_disabled_or_unavailable_modules(): void
    {
        $this->tenant(['slug' => 'with-payroll', 'modules' => ['payroll']]);
        $this->tenant(['slug' => 'without-payroll', 'modules' => []]);
        Route::middleware(['web', 'tenant', 'module:payroll'])->get('/t/{tenant}/__payroll', fn () => 'payroll ok');

        // Entitled but not available in the catalogue -> blocked.
        Module::where('key', 'payroll')->update(['is_available' => false]);
        app(ModuleManager::class)->forget();
        $this->get('/t/with-payroll/__payroll')->assertForbidden();

        Module::where('key', 'payroll')->update(['is_available' => true]);
        app(ModuleManager::class)->forget(); // catalogue is cached per request
        $this->get('/t/with-payroll/__payroll')->assertOk()->assertSee('payroll ok');
        $this->get('/t/without-payroll/__payroll')->assertForbidden();
        $this->getJson('/t/without-payroll/__payroll')->assertForbidden()->assertJson(['module' => 'payroll']);
    }
}
