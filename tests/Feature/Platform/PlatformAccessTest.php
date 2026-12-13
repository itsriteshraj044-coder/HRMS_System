<?php

namespace Tests\Feature\Platform;

use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PlatformAccessTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    /** [role, url, expected status] — backend enforcement per platform role. */
    public static function matrix(): array
    {
        $rows = [];
        $pages = [
            'dashboard' => ['/platform', 200, 200, 200],
            'tenants' => ['/platform/tenants', 200, 200, 200],
            'tenant' => ['/platform/tenants/acme', 200, 200, 200],
            'tenant_edit' => ['/platform/tenants/acme/edit', 200, 403, 403],
            'branding' => ['/platform/tenants/acme/branding', 200, 403, 403],
            'domains' => ['/platform/tenants/acme/domains', 200, 200, 200],
            'export' => ['/platform/tenants/acme/export', 200, 403, 403],
            'onboarding' => ['/platform/tenants/create/1', 200, 403, 403],
            'industries' => ['/platform/industries', 200, 200, 403],
            'industry_create' => ['/platform/industries/create', 200, 403, 403],
            'staff' => ['/platform/staff', 200, 403, 403],
            'audit' => ['/platform/audit', 200, 200, 403],
        ];
        foreach ($pages as $name => [$url, $super, $support, $billing]) {
            $rows["super_admin $name"] = ['super_admin', $url, $super];
            $rows["support_admin $name"] = ['support_admin', $url, $support];
            $rows["billing_admin $name"] = ['billing_admin', $url, $billing];
        }

        return $rows;
    }

    #[DataProvider('matrix')]
    public function test_platform_permission_matrix(string $role, string $url, int $expected): void
    {
        $this->tenant(['slug' => 'acme']);
        $admin = $this->platformAdmin($role);

        $this->actingAs($admin, 'platform')->get($url)->assertStatus($expected);
    }

    public function test_dashboard_shows_live_figures(): void
    {
        $this->tenant(['slug' => 'alpha']);
        $this->tenant(['slug' => 'bravo', 'trial_days' => 3]);
        $admin = $this->platformAdmin();

        $this->actingAs($admin, 'platform')->get('/platform')
            ->assertOk()
            ->assertSee(__('platform.dashboard.title'))
            ->assertSeeInOrder(['data-testid="kpi-workspaces">', '2'], false)
            ->assertSee('Company alpha');
    }

    public function test_tenant_users_and_guests_cannot_reach_the_panel(): void
    {
        $result = $this->provision(['slug' => 'acme']);
        $owner = $this->owner($result);

        $this->get('/platform/tenants')->assertRedirect('/platform/login');
        $this->actingAsMember($owner, $result->tenant)->get('/platform/tenants')->assertRedirect('/platform/login');
    }

    public function test_navigation_matches_permissions(): void
    {
        $this->tenant(['slug' => 'acme']);
        $support = $this->platformAdmin('support_admin');

        $this->actingAs($support, 'platform')->get('/platform')
            ->assertOk()
            ->assertSee(route('platform.tenants.index'))
            ->assertDontSee(route('platform.staff.index'))
            ->assertDontSee(route('platform.onboarding.start'));
    }
}
