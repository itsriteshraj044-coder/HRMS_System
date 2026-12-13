<?php

namespace App\Services\Auth;

use App\Contracts\SecuredAccount;
use App\Models\PlatformAdmin;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use InvalidArgumentException;

/**
 * Describes which side of the product an auth request belongs to:
 *
 *  - "tenant":   a company workspace (/t/{tenant}/…), guard "web", users table
 *  - "platform": the Master Super Admin panel (/platform/…), guard "platform"
 *
 * Shared auth controllers derive the area from the route name prefix so the
 * same, tested code paths serve both, while guards/brokers/tables never mix.
 */
final class AuthArea
{
    public const TENANT = 'tenant';

    public const PLATFORM = 'platform';

    private function __construct(
        public readonly string $name,
        public readonly ?Tenant $tenant,
    ) {}

    public static function tenant(Tenant $tenant): self
    {
        return new self(self::TENANT, $tenant);
    }

    public static function platform(): self
    {
        return new self(self::PLATFORM, null);
    }

    /** Area is derived from the route name prefix: "tenant.*" or "platform.*". */
    public static function fromRequest(Request $request): self
    {
        $name = (string) $request->route()?->getName();
        $area = explode('.', $name, 2)[0];

        return match ($area) {
            self::TENANT => self::tenant(app(TenantContext::class)->get()
                ?? throw new InvalidArgumentException('Tenant area without tenant context.')),
            self::PLATFORM => self::platform(),
            default => throw new InvalidArgumentException('Route has no auth area.'),
        };
    }

    public function isTenant(): bool
    {
        return $this->name === self::TENANT;
    }

    public function isPlatform(): bool
    {
        return $this->name === self::PLATFORM;
    }

    public function guard(): string
    {
        return $this->isTenant() ? 'web' : 'platform';
    }

    public function broker(): string
    {
        return $this->isTenant() ? 'users' : 'platform_admins';
    }

    /** @return class-string<SecuredAccount&Model> */
    public function accountModel(): string
    {
        return $this->isTenant() ? User::class : PlatformAdmin::class;
    }

    public function routeName(string $name): string
    {
        return $this->name.'.'.$name;
    }

    /** @param array<string,mixed> $params */
    public function route(string $name, array $params = []): string
    {
        if ($this->isTenant()) {
            $params = ['tenant' => $this->tenant->slug] + $params;
        }

        return route($this->routeName($name), $params);
    }

    public function homeRoute(): string
    {
        return $this->route($this->isTenant() ? 'dashboard' : 'home');
    }

    /** Session key that binds a web login to one tenant. */
    public const SESSION_TENANT_KEY = 'hrms.auth_tenant_id';
}
