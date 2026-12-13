<?php

namespace Tests\Feature\Platform;

use App\Http\Controllers\Platform\IndustryController;
use App\Models\Industry;
use App\Services\Catalogue\IndustryTemplateService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class IndustryTemplateTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private function formFrom(Industry $industry, array $overrides = []): array
    {
        $c = $industry->config;
        $form = [
            'name' => $industry->name,
            'description' => $industry->description,
            'icon' => $industry->icon,
            'recommended_modules' => $c['recommended_modules'],
            'lists' => collect(IndustryTemplateService::LIST_KEYS)->mapWithKeys(fn ($k) => [$k => implode("\n", $c[$k])])->all(),
            'json' => collect(IndustryController::JSON_KEYS)->mapWithKeys(fn ($k) => [$k => json_encode($c[$k])])->all(),
            'is_active' => '1',
        ];

        return array_replace_recursive($form, $overrides);
    }

    public function test_every_seeded_template_passes_validation_unchanged(): void
    {
        $service = app(IndustryTemplateService::class);

        foreach (Industry::all() as $industry) {
            $validated = $service->validateConfig($industry->config);
            $this->assertEquals($industry->config, $validated, "Template [{$industry->key}] changed during validation");
        }
    }

    public function test_create_template_from_form_lists_and_json(): void
    {
        $base = Industry::where('key', 'other')->first();
        $this->actingAs($this->platformAdmin(), 'platform')
            ->post('/platform/industries', $this->formFrom($base, [
                'name' => 'Space Mining',
                'lists' => ['departments' => "Drilling\nOrbital Logistics\n\nDrilling"],
                'json' => ['terminology' => '{"employee":"Crew member"}'],
            ]))->assertSessionHasNoErrors();

        $industry = Industry::where('name', 'Space Mining')->firstOrFail();
        $this->assertFalse($industry->is_system);
        $this->assertSame('space_mining', $industry->key);
        $this->assertSame(['Drilling', 'Orbital Logistics'], $industry->config['departments']);
        $this->assertSame(['employee' => 'Crew member'], $industry->config['terminology']);

        // Usable by the provisioner immediately.
        $tenant = $this->tenant(['industry_key' => 'space_mining']);
        $this->assertSame($industry->id, $tenant->industry_id);
    }

    public function test_invalid_configuration_is_rejected_with_field_errors(): void
    {
        $base = Industry::where('key', 'hospitals')->first();
        $this->actingAs($this->platformAdmin(), 'platform');

        $this->put("/platform/industries/{$base->id}", $this->formFrom($base, ['json' => ['leave_categories' => '{not json']]))
            ->assertSessionHasErrors('json.leave_categories');
        $this->put("/platform/industries/{$base->id}", $this->formFrom($base, ['recommended_modules' => ['warp_drive']]))
            ->assertSessionHasErrors('recommended_modules');
        $this->put("/platform/industries/{$base->id}", $this->formFrom($base, ['json' => ['shift_structures' => '[{"name":"Night","start":"22:00","end":"06:00","crosses_midnight":false}]']]))
            ->assertSessionHasErrors('json.shift_structures');
        $this->put("/platform/industries/{$base->id}", $this->formFrom($base, ['json' => ['approval_workflows' => '{"leave":["galactic_emperor"]}']]))
            ->assertSessionHasErrors('json.approval_workflows');

        $this->assertEquals($base->config, $base->fresh()->config);
    }

    public function test_system_template_edits_are_kept_and_not_overwritten_by_catalogue_sync(): void
    {
        $retail = Industry::where('key', 'retail')->first();
        $this->actingAs($this->platformAdmin(), 'platform')
            ->put("/platform/industries/{$retail->id}", $this->formFrom($retail, ['lists' => ['departments' => 'Shop Floor']]))
            ->assertSessionHasNoErrors();

        $this->artisan('hrms:catalogue')->assertSuccessful();
        $this->assertSame(['Shop Floor'], $retail->fresh()->config['departments']);
    }

    public function test_duplicate_delete_and_deactivate_rules(): void
    {
        $retail = Industry::where('key', 'retail')->first();
        $this->actingAs($this->platformAdmin(), 'platform');

        $this->post("/platform/industries/{$retail->id}/duplicate", ['name' => 'Retail Lite'])->assertRedirect();
        $copy = Industry::where('name', 'Retail Lite')->firstOrFail();
        $this->assertSame($retail->id, $copy->cloned_from_id);
        $this->assertEquals($retail->config, $copy->config);

        $this->delete("/platform/industries/{$retail->id}")->assertSessionHasErrors('industry');

        $this->tenant(['industry_key' => $copy->key]);
        $this->delete("/platform/industries/{$copy->id}")->assertSessionHasErrors('industry');

        $this->post("/platform/industries/{$retail->id}/duplicate", ['name' => 'Disposable']);
        $disposable = Industry::where('name', 'Disposable')->first();
        $this->delete("/platform/industries/{$disposable->id}")->assertRedirect('/platform/industries');
        $this->assertNull(Industry::find($disposable->id));

        // Inactive templates cannot be chosen for new workspaces.
        $this->put("/platform/industries/{$copy->id}", array_merge($this->formFrom($copy), ['is_active' => '0']));
        $this->post('/platform/tenants/create/1', ['name' => 'N', 'slug' => 'new-co']);
        $this->post('/platform/tenants/create/2', ['industry_key' => $copy->key])->assertSessionHasErrors('industry_key');
    }

    public function test_support_admin_can_view_but_not_change_templates(): void
    {
        $retail = Industry::where('key', 'retail')->first();
        $this->actingAs($this->platformAdmin('support_admin'), 'platform');

        $this->get("/platform/industries/{$retail->id}/edit")->assertOk()->assertSee('disabled', false);
        $this->put("/platform/industries/{$retail->id}", $this->formFrom($retail))->assertForbidden();
        $this->post("/platform/industries/{$retail->id}/duplicate", ['name' => 'X'])->assertForbidden();
    }
}
