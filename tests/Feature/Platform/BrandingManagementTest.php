<?php

namespace Tests\Feature\Platform;

use App\Models\TenantBranding;
use App\Support\Tenancy\TenantStorage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class BrandingManagementTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    private function branding($tenant): TenantBranding
    {
        return TenantBranding::withoutTenancy()->where('tenant_id', $tenant->id)->firstOrFail();
    }

    public function test_platform_updates_branding_and_it_appears_on_the_login_page(): void
    {
        $tenant = $this->tenant(['slug' => 'acme', 'industry_key' => 'retail']);
        $this->actingAs($this->platformAdmin(), 'platform')->put('/platform/tenants/acme/branding', [
            'product_name' => 'Acme People',
            'primary_color' => '#aa3300',
            'login_heading' => 'Hello <script>alert(1)</script>Acme',
            'terminology' => ['employee' => 'Associate', 'branch' => 'Store'],
            'module_labels' => ['attendance' => 'Time & Presence'],
            'show_powered_by' => '0',
            'tenant_editable_fields' => ['login_heading', 'primary_color'],
        ])->assertSessionHasNoErrors()->assertRedirect();

        $b = $this->branding($tenant);
        $this->assertSame('#AA3300', $b->primary_color);
        $this->assertSame('Hello alert(1)Acme', $b->login_heading);
        $this->assertEquals(['employee' => 'Associate', 'branch' => 'Store'], $b->terminology); // JSON key order is not kept by MySQL
        $this->assertSame(['attendance' => 'Time & Presence'], $b->module_labels);
        $this->assertFalse($b->show_powered_by);
        $this->assertSame(['login_heading', 'primary_color'], $b->tenant_editable_fields);

        $this->get('/t/acme/login')->assertOk()
            ->assertSee('--brand-primary:#AA3300', false)
            ->assertSee('Hello alert(1)Acme')
            ->assertDontSee('<script>alert(1)</script>', false)
            ->assertDontSee(__('tenancy.home.powered_by', ['product' => config('hrms.product_name')]));
    }

    public function test_logo_upload_is_stored_privately_and_served_only_for_that_tenant(): void
    {
        $tenant = $this->tenant(['slug' => 'acme']);
        $other = $this->tenant(['slug' => 'other']);
        $this->actingAs($this->platformAdmin(), 'platform')->put('/platform/tenants/acme/branding', [
            'logo' => UploadedFile::fake()->image('logo.png', 300, 80),
        ])->assertSessionHasNoErrors();

        $path = $this->branding($tenant)->logo_path;
        $this->assertStringStartsWith('tenants/'.$tenant->public_id.'/branding/logo-', $path);
        Storage::disk('local')->assertExists($path);

        $this->get('/t/acme/login')->assertSee(route('branding.asset', ['tenant' => $tenant->public_id, 'asset' => 'logo']), false);
        $this->get("/branding/{$tenant->public_id}/logo")->assertOk()
            ->assertHeader('Content-Type', 'image/png')
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        // Other tenant has no logo; unknown asset keys and ids 404.
        $this->get("/branding/{$other->public_id}/logo")->assertNotFound();
        $this->get("/branding/{$tenant->public_id}/passwords")->assertNotFound();
        $this->get('/branding/01hzzzzzzzzzzzzzzzzzzzzzzz/logo')->assertNotFound();
    }

    public function test_replacing_or_removing_a_logo_deletes_the_old_file(): void
    {
        $tenant = $this->tenant(['slug' => 'acme']);
        $this->actingAs($this->platformAdmin(), 'platform');
        $this->put('/platform/tenants/acme/branding', ['logo' => UploadedFile::fake()->image('a.png')]);
        $first = $this->branding($tenant)->logo_path;

        $this->put('/platform/tenants/acme/branding', ['logo' => UploadedFile::fake()->image('b.jpg')]);
        $second = $this->branding($tenant)->logo_path;
        Storage::disk('local')->assertMissing($first);
        Storage::disk('local')->assertExists($second);

        $this->put('/platform/tenants/acme/branding', ['remove' => ['logo']]);
        $this->assertNull($this->branding($tenant)->logo_path);
        Storage::disk('local')->assertMissing($second);
    }

    public function test_svg_and_disguised_files_are_rejected(): void
    {
        $tenant = $this->tenant(['slug' => 'acme']);
        $this->actingAs($this->platformAdmin(), 'platform');

        $svg = UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"></svg>');
        $this->put('/platform/tenants/acme/branding', ['logo' => $svg])->assertSessionHasErrors('logo');

        $html = UploadedFile::fake()->createWithContent('logo.png', '<html><script>alert(1)</script></html>');
        $this->put('/platform/tenants/acme/branding', ['logo' => $html])->assertSessionHasErrors('logo');

        $this->assertNull($this->branding($tenant)->logo_path);
        $this->assertSame([], Storage::disk('local')->allFiles(TenantStorage::directory($tenant, 'branding')));
    }

    public function test_company_admin_can_only_edit_delegated_fields(): void
    {
        $result = $this->provision(['slug' => 'acme']);
        $owner = $this->owner($result);
        $tenant = $result->tenant;
        $this->branding($tenant)->forceFill(['tenant_editable_fields' => ['login_heading']])->save();
        $before = $this->branding($tenant)->primary_color;

        $this->actingAsMember($owner, $tenant);
        $this->get('/t/acme/settings/branding')->assertOk()->assertSee('name="login_heading"', false)->assertDontSee('name="primary_color"', false);

        $this->put('/t/acme/settings/branding', ['login_heading' => 'Our own words'])->assertSessionHasNoErrors();
        $this->assertSame('Our own words', $this->branding($tenant)->login_heading);

        $this->put('/t/acme/settings/branding', ['primary_color' => '#000000'])->assertSessionHasErrors('branding');
        $this->put('/t/acme/settings/branding', ['show_powered_by' => '0', 'login_heading' => 'x'])->assertSessionHasNoErrors();
        $this->put('/t/acme/settings/branding', ['logo' => UploadedFile::fake()->image('x.png')])->assertSessionHasErrors('branding');

        $b = $this->branding($tenant);
        $this->assertSame($before, $b->primary_color);
        $this->assertTrue($b->show_powered_by, 'show_powered_by is platform-only');
        $this->assertNull($b->logo_path);
    }

    public function test_branding_page_requires_permission_and_explains_when_nothing_is_delegated(): void
    {
        $result = $this->provision(['slug' => 'acme']);
        $owner = $this->owner($result);
        $employee = $this->member($result->tenant, ['employee']);
        $this->branding($result->tenant)->forceFill(['tenant_editable_fields' => []])->save();

        $this->actingAsMember($employee, $result->tenant)->get('/t/acme/settings/branding')->assertForbidden();
        $this->actingAsMember($owner, $result->tenant)->get('/t/acme/settings/branding')->assertOk()->assertSee(__('branding.none_editable'));
    }
}
