<?php

namespace Tests\Feature\Platform;

use App\Services\Modules\ModuleManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ModuleTogglesTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private function enabled($tenant): array
    {
        $m = app(ModuleManager::class);
        $m->forget();

        return $m->enabledKeys($tenant);
    }

    public function test_enabling_adds_dependencies_and_core_stays_on(): void
    {
        $tenant = $this->tenant(['slug' => 'acme', 'modules' => []]);
        $this->actingAs($this->platformAdmin(), 'platform')
            ->put('/platform/tenants/acme/modules', ['modules' => ['loans']])
            ->assertSessionHasNoErrors();

        $enabled = $this->enabled($tenant);
        $this->assertContains('loans', $enabled);
        $this->assertContains('payroll', $enabled);
        $this->assertContains('employees', $enabled);
    }

    public function test_disabling_a_dependency_needs_cascade(): void
    {
        $tenant = $this->tenant(['slug' => 'acme', 'modules' => ['timesheets']]);
        $this->actingAs($this->platformAdmin(), 'platform');

        $this->put('/platform/tenants/acme/modules', ['modules' => ['projects', 'timesheets']])->assertSessionHasErrors('modules');
        $this->assertContains('tasks', $this->enabled($tenant));

        $this->put('/platform/tenants/acme/modules', ['modules' => [], 'cascade' => '1'])->assertSessionHasNoErrors();
        $enabled = $this->enabled($tenant);
        $this->assertNotContains('timesheets', $enabled);
        $this->assertContains('employees', $enabled);
    }

    public function test_support_admin_can_view_but_not_change_modules(): void
    {
        $tenant = $this->tenant(['slug' => 'acme', 'modules' => []]);
        $this->actingAs($this->platformAdmin('support_admin'), 'platform');

        $this->get('/platform/tenants/acme/modules')->assertOk();
        $this->put('/platform/tenants/acme/modules', ['modules' => ['payroll']])->assertForbidden();
        $this->assertNotContains('payroll', $this->enabled($tenant));
    }
}
