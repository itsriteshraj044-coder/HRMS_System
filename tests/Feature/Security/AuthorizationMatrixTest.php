<?php

namespace Tests\Feature\Security;

use App\Models\Module;
use App\Services\Modules\ModuleManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route as RouteFacade;
use Tests\Concerns\EmployeeHelpers;
use Tests\TestCase;

/**
 * Automated authorisation matrix over the whole route table:
 *
 *  1. Every authenticated tenant route refuses guests.
 *  2. Every tenant route guarded by `can:<permission>` refuses a member
 *     whose roles lack that permission (403/404, never success), for every
 *     HTTP method — with all modules enabled so module gates do not mask it.
 *  3. The same for platform routes and a support admin without the permission.
 *  4. Smoke: an owner can open every parameterless tenant GET page without
 *     a server error.
 *
 * Route parameters other than {tenant} are filled with a non-existent
 * numeric id; route middleware runs before the controller, so the
 * permission check is what answers.
 */
class AuthorizationMatrixTest extends TestCase
{
    use EmployeeHelpers, RefreshDatabase;

    protected bool $seed = true;

    /** Public tenant routes (token links, careers, auth screens). */
    private const PUBLIC_PREFIXES = [
        'tenant.login', 'tenant.logout', 'tenant.password.', 'tenant.mfa.', 'tenant.invitation', 'tenant.careers.', 'tenant.prejoin.',
        'tenant.offers', 'tenant.verification', 'tenant.branding', 'tenant.attendance.qr', 'tenant.kiosk', 'tenant.register',
        'tenant.home', 'tenant.manifest', // branded entry page and PWA manifest are public by design
    ];

    private function isPublic(string $name): bool
    {
        foreach (self::PUBLIC_PREFIXES as $p) {
            if (str_starts_with($name, $p)) {
                return true;
            }
        }

        return false;
    }

    /** @return list<array{route: Route, name: string, permission: ?string}> */
    private function routes(string $prefix): array
    {
        $out = [];
        foreach (RouteFacade::getRoutes() as $route) {
            $name = (string) $route->getName();
            if (! str_starts_with($name, $prefix)) {
                continue;
            }
            $permission = null;
            foreach ($route->gatherMiddleware() as $m) {
                if (is_string($m) && str_starts_with($m, 'can:')) {
                    $permission = explode(',', substr($m, 4))[0];
                }
            }
            $out[] = ['route' => $route, 'name' => $name, 'permission' => $permission];
        }

        return $out;
    }

    private function url(Route $route, array $base): string
    {
        $params = $base;
        foreach ($route->parameterNames() as $p) {
            $params[$p] ??= '999999';
        }

        return route($route->getName(), $params, false);
    }

    private function method(Route $route): string
    {
        return collect($route->methods())->reject(fn ($m) => $m === 'HEAD')->first();
    }

    public function test_tenant_routes_refuse_guests_and_members_without_the_permission(): void
    {
        Notification::fake();
        $result = $this->provision(['slug' => 'acme']);
        $tenant = $result->tenant;
        app(ModuleManager::class)->enable($tenant, Module::query()->where('is_available', true)->pluck('key')->all());
        $member = $this->member($tenant, ['employee']);
        $this->employee($tenant, ['first_name' => 'Eli'], $member);

        $routes = collect($this->routes('tenant.'))->reject(fn ($r) => $this->isPublic($r['name']));
        $this->assertGreaterThan(300, $routes->count(), 'Route table looks incomplete');

        // 1. Guests.
        $guestFailures = [];
        foreach ($routes as $r) {
            if ($this->method($r['route']) !== 'GET') {
                continue;
            }
            $status = $this->get($this->url($r['route'], ['tenant' => 'acme']))->status();
            if ($status < 300 || $status >= 500) {
                $guestFailures[] = $r['name'].' → '.$status;
            }
        }
        $this->assertSame([], $guestFailures, 'Tenant pages reachable by guests');

        // 2. Members lacking the permission, every method.
        $this->actingAsMember($member, $tenant);
        $checked = 0;
        $failures = [];
        foreach ($routes->filter(fn ($r) => $r['permission'] !== null) as $r) {
            if ($this->asTenant($tenant, fn () => Gate::forUser($member)->allows($r['permission']))) {
                continue;
            }
            $method = $this->method($r['route']);
            $status = $this->call($method, $this->url($r['route'], ['tenant' => 'acme']), [], [], [], ['HTTP_ACCEPT' => 'text/html'])->status();
            $checked++;
            if (! in_array($status, [403, 404], true)) {
                $failures[] = "$method {$r['name']} ({$r['permission']}) → $status";
            }
        }
        $this->assertGreaterThan(100, $checked);
        $this->assertSame([], $failures, 'Permission-guarded routes that did not refuse an unprivileged member');
    }

    public function test_owner_can_open_every_parameterless_tenant_page(): void
    {
        Notification::fake();
        $result = $this->provision(['slug' => 'acme']);
        $tenant = $result->tenant;
        app(ModuleManager::class)->enable($tenant, Module::query()->where('is_available', true)->pluck('key')->all());
        $owner = $this->owner($result);
        $this->actingAsMember($owner, $tenant);
        $errors = [];
        $opened = 0;
        foreach ($this->routes('tenant.') as $r) {
            $route = $r['route'];
            if ($this->isPublic($r['name']) || $this->method($route) !== 'GET' || array_diff($route->parameterNames(), ['tenant']) !== []
                || str_contains($route->uri(), 'export') || str_contains($route->uri(), 'download') || str_contains($route->uri(), 'kiosk')) {
                continue;
            }
            $status = $this->get($this->url($route, ['tenant' => 'acme']))->status();
            $opened++;
            if ($status >= 500) {
                $errors[] = $r['name'].' → '.$status;
            }
        }
        $this->assertGreaterThan(80, $opened);
        $this->assertSame([], $errors, 'Pages that crashed for the owner');
    }

    public function test_platform_routes_refuse_staff_without_the_permission(): void
    {
        $admin = $this->platformAdmin('support_admin');
        $this->actingAs($admin, 'platform');
        $checked = 0;
        $failures = [];
        foreach ($this->routes('platform.') as $r) {
            if ($r['permission'] === null || Gate::forUser($admin)->allows($r['permission'])) {
                continue;
            }
            $method = $this->method($r['route']);
            $status = $this->call($method, $this->url($r['route'], []))->status();
            $checked++;
            if (! in_array($status, [403, 404], true)) {
                $failures[] = "$method {$r['name']} ({$r['permission']}) → $status";
            }
        }
        $this->assertGreaterThan(10, $checked);
        $this->assertSame([], $failures, 'Platform routes that did not refuse support staff');
    }
}
