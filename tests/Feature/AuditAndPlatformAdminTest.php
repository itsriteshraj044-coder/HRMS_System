<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\PlatformAdmin;
use App\Services\Audit\AuditLogger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AuditAndPlatformAdminTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    public function test_audit_log_redacts_secrets_and_is_immutable(): void
    {
        $tenant = $this->tenant();

        $log = app(AuditLogger::class)->log('test.event', $tenant, tenant: $tenant, new: [
            'password' => 'hunter2', 'nested' => ['mfa_secret' => 'abc', 'ok' => 'visible'],
        ]);

        $this->assertSame('[redacted]', $log->new_values['password']);
        $this->assertSame('[redacted]', $log->new_values['nested']['mfa_secret']);
        $this->assertSame('visible', $log->new_values['nested']['ok']);

        $this->assertFalse($log->update(['event' => 'tampered']));
        $this->assertFalse($log->delete());
        $this->assertSame('test.event', AuditLog::withoutTenancy()->find($log->id)->event);
    }

    public function test_platform_admin_command_creates_super_admin_with_strong_password(): void
    {
        $this->artisan('hrms:platform-admin', ['--email' => 'Root@Platform.test', '--name' => 'Root'])
            ->expectsQuestion('Password (min 12 chars, mixed case, number, symbol)', 'Very-Strong-Pass-42!')
            ->expectsQuestion('Confirm password', 'Very-Strong-Pass-42!')
            ->assertSuccessful();

        $admin = PlatformAdmin::where('email', 'root@platform.test')->firstOrFail();
        $this->assertTrue(Hash::check('Very-Strong-Pass-42!', $admin->password));
        $this->assertTrue($admin->hasPlatformPermission('tenants.create'));
        $this->assertTrue($admin->hasPlatformPermission('billing.manage'));
    }

    public function test_platform_admin_command_rejects_weak_passwords(): void
    {
        $this->artisan('hrms:platform-admin', ['--email' => 'weak@platform.test', '--name' => 'Weak'])
            ->expectsQuestion('Password (min 12 chars, mixed case, number, symbol)', 'password')
            ->expectsQuestion('Confirm password', 'password')
            ->assertFailed();

        $this->assertDatabaseMissing('platform_admins', ['email' => 'weak@platform.test']);
    }

    public function test_tenant_users_and_platform_admins_are_separate_identities(): void
    {
        $result = $this->provision(['owner_email' => 'same@person.test']);

        $this->assertNull(PlatformAdmin::where('email', 'same@person.test')->first());
        $this->assertFalse($result->owner instanceof PlatformAdmin);
        $this->assertNotSame(config('auth.guards.web.provider'), config('auth.guards.platform.provider'));
    }
}
