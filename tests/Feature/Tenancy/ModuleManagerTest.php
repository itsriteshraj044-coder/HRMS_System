<?php

namespace Tests\Feature\Tenancy;

use App\Models\Industry;
use App\Models\Module;
use App\Models\TenantModule;
use App\Services\Modules\ModuleDependencyException;
use App\Services\Modules\ModuleManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ModuleManagerTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private function manager(): ModuleManager
    {
        return app(ModuleManager::class);
    }

    public function test_core_modules_are_always_enabled(): void
    {
        $tenant = $this->tenant(['modules' => []]);

        $this->assertTrue($this->manager()->isEnabled('employees', $tenant));
        $this->assertTrue($this->manager()->isEnabled('organization', $tenant));
        $this->assertFalse($this->manager()->isEnabled('payroll', $tenant));
    }

    public function test_enabling_pulls_in_transitive_dependencies(): void
    {
        $tenant = $this->tenant(['modules' => []]);

        $changed = $this->manager()->enable($tenant, ['loans']);

        $this->assertContains('payroll', $changed);
        $this->assertTrue($this->manager()->isEnabled('loans', $tenant));
        $this->assertTrue($this->manager()->isEnabled('payroll', $tenant));
    }

    public function test_enabling_without_dependencies_is_refused_when_missing(): void
    {
        $tenant = $this->tenant(['modules' => []]);

        $this->expectException(ModuleDependencyException::class);
        $this->manager()->enable($tenant, ['loans'], withDependencies: false);
    }

    public function test_core_module_cannot_be_disabled(): void
    {
        $tenant = $this->tenant();

        $this->expectException(ModuleDependencyException::class);
        $this->manager()->disable($tenant, ['employees']);
    }

    public function test_disabling_a_dependency_of_an_enabled_module_is_refused(): void
    {
        $tenant = $this->tenant(['modules' => ['timesheets']]);

        $this->expectException(ModuleDependencyException::class);
        $this->manager()->disable($tenant, ['tasks']);
    }

    public function test_cascade_disable_turns_off_dependants_but_keeps_rows(): void
    {
        $tenant = $this->tenant(['modules' => ['timesheets']]);

        $disabled = $this->manager()->disable($tenant, ['tasks'], cascade: true);

        $this->assertEqualsCanonicalizing(['tasks', 'projects', 'timesheets'], $disabled);
        $this->assertFalse($this->manager()->isEnabled('timesheets', $tenant));

        // Entitlement rows are kept (flag flipped) — nothing is deleted.
        $rows = $this->asTenant($tenant, fn () => TenantModule::whereIn('module_key', $disabled)->get());
        $this->assertCount(3, $rows);
        $this->assertTrue($rows->every(fn ($r) => ! $r->is_enabled && $r->disabled_at !== null));

        // Re-enabling restores.
        $this->manager()->enable($tenant, ['timesheets']);
        $this->assertTrue($this->manager()->isEnabled('timesheets', $tenant));
    }

    public function test_module_entitlements_are_isolated_per_tenant(): void
    {
        $a = $this->tenant(['slug' => 'alpha', 'modules' => ['payroll']]);
        $b = $this->tenant(['slug' => 'bravo', 'modules' => []]);

        $this->assertTrue($this->manager()->isEnabled('payroll', $a));
        $this->assertFalse($this->manager()->isEnabled('payroll', $b));
    }

    public function test_usable_requires_module_to_be_implemented_in_build(): void
    {
        $tenant = $this->tenant(['modules' => ['payroll']]);
        Module::where('key', 'payroll')->update(['is_available' => false]);
        $this->manager()->forget();

        $this->assertTrue($this->manager()->isEnabled('payroll', $tenant));
        $this->assertFalse($this->manager()->isUsable('payroll', $tenant));

        Module::where('key', 'payroll')->update(['is_available' => true]);
        $this->manager()->forget();
        $this->assertTrue($this->manager()->isUsable('payroll', $tenant));
    }

    public function test_catalogue_has_no_circular_or_dangling_dependencies(): void
    {
        $catalogue = $this->manager()->catalogue();
        $this->assertCount(40, $catalogue);

        foreach ($catalogue as $key => $module) {
            foreach ($module->dependencyKeys() as $dep) {
                $this->assertTrue($catalogue->has($dep), "[$key] depends on unknown [$dep]");
            }
            $this->assertContains($key, $this->manager()->dependencyClosure($key));
        }
    }

    public function test_industry_templates_only_reference_known_modules(): void
    {
        $known = $this->manager()->catalogue()->keys()->all();
        foreach (Industry::all() as $industry) {
            foreach ($industry->recommendedModules() as $key) {
                $this->assertContains($key, $known, "Industry [{$industry->key}] references unknown module [$key]");
            }
        }
        $this->assertSame(38, Industry::count());
    }
}
