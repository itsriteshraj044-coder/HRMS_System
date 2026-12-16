<?php

namespace Tests\Feature\Platform;

use App\Models\TenantDomain;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DomainManagementTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private function domainOf(string $host): TenantDomain
    {
        return TenantDomain::withoutTenancy()->where('domain', $host)->firstOrFail();
    }

    public function test_custom_domain_lifecycle_from_added_to_routing(): void
    {
        $tenant = $this->tenant(['slug' => 'acme', 'name' => 'Acme Corp']);
        $this->actingAs($this->platformAdmin(), 'platform');
        // Absolute central URLs: after a request to a tenant host the test client
        // would otherwise resolve relative URLs against that host.

        $this->post('http://localhost/platform/tenants/acme/domains', ['type' => 'custom', 'domain' => 'https://HR.Acme-Client.com/'])->assertRedirect();
        $domain = $this->domainOf('hr.acme-client.com');
        // No DNS ownership check: the domain is ready to activate right away.
        $this->assertSame(TenantDomain::STATUS_VERIFIED, $domain->status);
        $this->assertNotNull($domain->verified_at);
        $this->get('http://localhost/platform/tenants/acme/domains')->assertOk()->assertSee('hr.acme-client.com')->assertDontSee('_hrms-verify');

        // Not routable until the operator activates it.
        $this->get('http://hr.acme-client.com/')->assertNotFound();

        $this->post("http://localhost/platform/tenants/acme/domains/{$domain->id}/activate", ['ssl_confirmed' => '1'])->assertRedirect();
        $this->assertSame('active', $domain->fresh()->ssl_status);
        $this->post("http://localhost/platform/tenants/acme/domains/{$domain->id}/primary")->assertRedirect();
        $this->assertTrue($domain->fresh()->is_primary);

        $this->get('http://hr.acme-client.com/login')->assertOk()->assertSee('Acme Corp');

        $this->post("http://localhost/platform/tenants/acme/domains/{$domain->id}/disable")->assertRedirect();
        $this->assertFalse($domain->fresh()->is_primary);
        $this->get('http://hr.acme-client.com/login')->assertNotFound();

        $this->delete("http://localhost/platform/tenants/acme/domains/{$domain->id}")->assertRedirect();
        $this->assertNull(TenantDomain::withoutTenancy()->find($domain->id));
        $this->assertNotNull($tenant->fresh());
    }

    public function test_invalid_central_and_duplicate_domains_are_rejected(): void
    {
        $this->tenant(['slug' => 'acme']);
        $this->tenant(['slug' => 'rival']);
        $this->actingAs($this->platformAdmin(), 'platform');
        $this->post('/platform/tenants/rival/domains', ['type' => 'custom', 'domain' => 'hr.rival.com']);

        foreach (['localhost', 'sub.localhost', 'not_a_domain', '192.168.1.10', '-bad.com', 'hr.rival.com'] as $bad) {
            $this->post('/platform/tenants/acme/domains', ['type' => 'custom', 'domain' => $bad])->assertSessionHasErrors('domain');
        }
        // Subdomains need a configured base domain.
        $this->post('/platform/tenants/acme/domains', ['type' => 'subdomain', 'domain' => 'acme'])->assertSessionHasErrors('type');
    }

    public function test_subdomains_of_the_platform_base_are_ready_and_reserved_names_blocked(): void
    {
        config(['hrms.subdomain_base' => 'hrms.example.com']);
        $this->tenant(['slug' => 'acme']);
        $this->actingAs($this->platformAdmin(), 'platform');

        $this->post('/platform/tenants/acme/domains', ['type' => 'subdomain', 'domain' => 'admin'])->assertSessionHasErrors('domain');
        $this->post('/platform/tenants/acme/domains', ['type' => 'subdomain', 'domain' => 'a.b'])->assertSessionHasErrors('domain');
        $this->post('/platform/tenants/acme/domains', ['type' => 'custom', 'domain' => 'acme.hrms.example.com'])->assertSessionHasErrors('domain');

        $this->post('/platform/tenants/acme/domains', ['type' => 'subdomain', 'domain' => 'acme'])->assertSessionHasNoErrors();
        $domain = $this->domainOf('acme.hrms.example.com');
        $this->assertSame(TenantDomain::STATUS_VERIFIED, $domain->status);
        $this->assertNotNull($domain->verified_at);
    }

    public function test_domain_of_another_tenant_is_not_reachable_through_this_tenants_url(): void
    {
        $this->tenant(['slug' => 'acme']);
        $this->tenant(['slug' => 'rival']);
        $this->actingAs($this->platformAdmin(), 'platform');
        $this->post('/platform/tenants/rival/domains', ['type' => 'custom', 'domain' => 'hr.rival.com']);
        $rivalDomain = $this->domainOf('hr.rival.com');

        $this->post("/platform/tenants/acme/domains/{$rivalDomain->id}/activate")->assertNotFound();
        $this->delete("/platform/tenants/acme/domains/{$rivalDomain->id}")->assertNotFound();
        $this->assertNotNull(TenantDomain::withoutTenancy()->find($rivalDomain->id));
    }
}
