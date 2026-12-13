<?php

namespace Tests\Unit;

use App\Models\Tenant;
use App\Models\TenantBranding;
use App\Services\Tenancy\BrandingSanitizer;
use App\Support\Tenancy\TenantStorage;
use App\Support\Theme\ThemePalette;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class BrandingSafetyTest extends TestCase
{
    public static function badColors(): array
    {
        return [['red'], ['#fff'], ['#12345G'], ['#123456;}body{display:none'], ['javascript:alert(1)'], [''], [123]];
    }

    #[DataProvider('badColors')]
    public function test_rejects_non_hex_colours(mixed $value): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new BrandingSanitizer)->sanitize(['primary_color' => $value]);
    }

    public function test_strips_markup_and_rejects_unsafe_urls(): void
    {
        $s = new BrandingSanitizer;
        $out = $s->sanitize([
            'login_heading' => '<script>alert(1)</script>Welcome <b>team</b>',
            'terminology' => ['employee' => 'Associate', 'evil' => 'x', 'branch' => '<img src=x onerror=alert(1)>Campus'],
            'primary_color' => '#a1b2c3',
        ]);

        $this->assertSame('alert(1)Welcome team', $out['login_heading']);
        $this->assertSame(['employee' => 'Associate', 'branch' => 'Campus'], $out['terminology']);
        $this->assertSame('#A1B2C3', $out['primary_color']);

        $this->expectException(InvalidArgumentException::class);
        $s->sanitize(['support_url' => 'javascript:alert(1)']);
    }

    public function test_palette_ignores_tampered_stored_values(): void
    {
        $branding = new TenantBranding(['primary_color' => '#000000}</style><script>alert(1)</script>']);

        $css = ThemePalette::css($branding);

        $this->assertStringNotContainsString('<', $css);
        $this->assertStringContainsString('--brand-primary:'.ThemePalette::DEFAULTS['primary'], $css);
    }

    public function test_contrast_text_is_readable(): void
    {
        $this->assertSame('#FFFFFF', ThemePalette::contrastText('#1E3A8A'));
        $this->assertSame('#0F172A', ThemePalette::contrastText('#FDE68A'));
    }

    public function test_tenant_storage_rejects_path_traversal(): void
    {
        $tenant = new Tenant;
        $tenant->public_id = '01HZXTENANTA';

        $this->assertTrue(TenantStorage::owns($tenant, 'tenants/01HZXTENANTA/documents/a.pdf'));
        $this->assertFalse(TenantStorage::owns($tenant, 'tenants/01HZXTENANTA/../01HZXTENANTB/a.pdf'));
        $this->assertFalse(TenantStorage::owns($tenant, 'tenants/01HZXTENANTB/a.pdf'));
        $this->assertFalse(TenantStorage::owns($tenant, 'tenants/01HZXTENANTA-evil/a.pdf'));

        $this->expectException(InvalidArgumentException::class);
        TenantStorage::directory($tenant, '../secrets');
    }
}
