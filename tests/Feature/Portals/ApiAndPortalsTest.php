<?php

namespace Tests\Feature\Portals;

use App\Models\UserPreference;
use App\Notifications\InfoNotification;
use App\Services\Modules\ModuleManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\PersonalAccessToken;
use Tests\Concerns\EmployeeHelpers;
use Tests\TestCase;

class ApiAndPortalsTest extends TestCase
{
    use EmployeeHelpers, RefreshDatabase;

    protected bool $seed = true;

    private function setupTenant(string $slug = 'acme'): array
    {
        $result = $this->provision(['slug' => $slug]);
        $tenant = $result->tenant;
        app(ModuleManager::class)->enable($tenant, ['ess', 'mss', 'attendance', 'shifts', 'leave', 'announcements', 'workflows']);
        $mgrUser = $this->member($tenant, ['reporting_manager', 'employee']);
        $mgr = $this->employee($tenant, ['first_name' => 'Maya'], $mgrUser);
        $empUser = $this->member($tenant, ['employee']);
        $emp = $this->employee($tenant, ['first_name' => 'Eli', 'reporting_manager_id' => $mgr->id], $empUser);
        $other = $this->employee($tenant, ['first_name' => 'Ola']);

        return [$result, $tenant, $mgrUser, $mgr, $empUser, $emp, $other, $this->owner($result)];
    }

    private function createToken($user, $tenant, string $access = 'read'): string
    {
        $this->actingAsMember($user, $tenant)->post('/t/'.$tenant->slug.'/account/api-tokens', ['name' => 'script', 'access' => $access, 'expires_in_days' => 30])->assertRedirect();
        $plain = session('api_token_plain');
        $this->assertNotEmpty($plain);
        auth()->guard('web')->logout();
        $this->app['auth']->forgetGuards();

        return $plain;
    }

    public function test_api_token_lifecycle_scope_and_abilities(): void
    {
        [, $tenant, $mgrUser, , $empUser, , , ] = $this->setupTenant();
        $this->getJson('/api/v1/t/acme/me')->assertUnauthorized();

        $read = $this->createToken($empUser, $tenant);
        $this->assertSame($tenant->id, PersonalAccessToken::query()->latest('id')->first()->tenant_id);
        $this->withToken($read)->getJson('/api/v1/t/acme/me')->assertOk()->assertJsonPath('data.employee.name', fn ($n) => str_starts_with($n, 'Eli'))
            ->assertJsonMissingPath('data.employee.bank_account_number');
        // Employees only see themselves (employees.view own).
        $this->withToken($read)->getJson('/api/v1/t/acme/employees')->assertOk()->assertJsonCount(1, 'data');
        // Read-only token cannot write.
        $this->withToken($read)->postJson('/api/v1/t/acme/attendance/punch')->assertForbidden();

        $write = $this->createToken($empUser, $tenant, 'write');
        $this->withToken($write)->postJson('/api/v1/t/acme/attendance/punch')->assertOk()->assertJsonStructure(['data' => ['work_date', 'check_in_at']]);
        $this->withToken($write)->getJson('/api/v1/t/acme/attendance/today')->assertOk()->assertJsonPath('data.check_out_at', null);
        $this->withToken($write)->postJson('/api/v1/t/acme/leave/requests', [])->assertStatus(422)->assertJsonValidationErrors('leave_type_id');

        // Manager sees the team.
        $mgrToken = $this->createToken($mgrUser, $tenant);
        $this->withToken($mgrToken)->getJson('/api/v1/t/acme/employees')->assertOk()->assertJsonCount(2, 'data');

        // A token is bound to its workspace.
        $resultB = $this->provision(['slug' => 'beta']);
        $this->withToken($read)->getJson('/api/v1/t/beta/me')->assertUnauthorized();

        // Revoked tokens stop working; suspended members too.
        $this->actingAsMember($empUser, $tenant);
        $id = PersonalAccessToken::query()->where('name', 'script')->where('tokenable_id', $empUser->id)->orderBy('id')->first()->id;
        $this->delete('/t/acme/account/api-tokens/'.$id)->assertRedirect();
        auth()->guard('web')->logout();
        $this->app['auth']->forgetGuards();
        $this->withToken($read)->getJson('/api/v1/t/acme/me')->assertUnauthorized();

        $this->asTenant($tenant, fn () => $mgrUser->membershipFor($tenant)->forceFill(['status' => 'suspended'])->save());
        $this->app['auth']->forgetGuards();
        $this->withToken($mgrToken)->getJson('/api/v1/t/acme/me')->assertUnauthorized();
    }

    public function test_expired_token_is_rejected(): void
    {
        [, $tenant, , , $empUser] = $this->setupTenant();
        $token = $this->createToken($empUser, $tenant);
        $this->travel(31)->days();
        $this->withToken($token)->getJson('/api/v1/t/acme/me')->assertUnauthorized();
    }

    public function test_ess_portal_and_contact_update(): void
    {
        [, $tenant, , , $empUser, $emp] = $this->setupTenant();
        $this->actingAsMember($empUser, $tenant)->get('/t/acme/ess')->assertOk()->assertSee(__('portal.hello', ['name' => 'Eli']));
        $this->put('/t/acme/ess/contact', ['phone' => '+91 98765 43210', 'current_address' => 'New street 1', 'bank_account_number' => '999',
            'emergency_contacts' => [['name' => 'Ana', 'relation' => 'Sister', 'phone' => '12345']]])->assertRedirect('/t/acme/ess');
        $emp->refresh();
        $this->assertSame('+91 98765 43210', $emp->phone);
        $this->assertSame('Ana', $emp->emergency_contacts[0]['name']);
        $this->assertNotSame('999', $emp->bank_account_number, 'Bank details cannot be changed through self-service');
        $this->put('/t/acme/ess/contact', ['phone' => 'abc'])->assertSessionHasErrors('phone');
    }

    public function test_mss_portal_shows_team_and_approvals(): void
    {
        [, $tenant, $mgrUser, , $empUser] = $this->setupTenant();
        $this->actingAsMember($mgrUser, $tenant)->get('/t/acme/mss')->assertOk()->assertSee('Eli')->assertDontSee('Ola')->assertSee(__('portal.approval_types.leave'));
        $this->actingAsMember($empUser, $tenant)->get('/t/acme/mss')->assertForbidden();
    }

    public function test_notification_centre_and_email_preferences(): void
    {
        [, $tenant, , , $empUser] = $this->setupTenant();
        $this->asTenant($tenant, fn () => $empUser->notify(new InfoNotification('goal_set', ['goal' => 'Ship v2', 'by' => 'Maya'], route('tenant.goals.index', ['tenant' => 'acme']))));
        $this->actingAsMember($empUser, $tenant)->get('/t/acme/dashboard')->assertOk()->assertSee(trans_choice('notifications.bell', 1, ['count' => 1]));
        $n = $empUser->notifications()->firstOrFail();
        $this->assertSame($tenant->id, (int) $n->tenant_id);
        $this->get('/t/acme/notifications')->assertOk()->assertSee('New goal: Ship v2');
        $this->get('/t/acme/notifications/'.$n->id)->assertRedirect(route('tenant.goals.index', ['tenant' => 'acme']));
        $this->assertNotNull($n->fresh()->read_at);
        $this->post('/t/acme/notifications/read-all')->assertRedirect();

        // Opting out of "updates" email keeps the in-app copy but drops the mail.
        $this->put('/t/acme/notifications/preferences', ['email' => ['requests', 'decisions']])->assertRedirect();
        $this->assertSame(['updates'], $this->asTenant($tenant, fn () => UserPreference::where('key', 'notifications.email_off')->value('value')));
        $sent = [];
        \Illuminate\Support\Facades\Event::listen(\Illuminate\Notifications\Events\NotificationSent::class, function ($e) use (&$sent) { $sent[] = $e->channel; });
        config(['queue.default' => 'sync']);
        $this->asTenant($tenant, fn () => $empUser->notify(new InfoNotification('goal_set', ['goal' => 'Ship v3', 'by' => 'Maya'], url('/'))));
        $this->assertSame(['database'], $sent);
    }

    public function test_manifest_language_and_service_worker(): void
    {
        [, $tenant, , , $empUser] = $this->setupTenant();
        $this->get('/t/acme/manifest.webmanifest')->assertOk()->assertHeader('Content-Type', 'application/manifest+json')->assertJsonPath('display', 'standalone');
        $this->assertFileExists(public_path('sw.js'));
        $this->assertFileExists(public_path('offline.html'));

        $this->actingAsMember($empUser, $tenant)->put('/t/acme/account/language', ['locale' => 'hi'])->assertRedirect();
        $this->get('/t/acme/dashboard')->assertOk()->assertSee('डैशबोर्ड')->assertSee('lang="hi"', false);
        $this->put('/t/acme/account/language', ['locale' => 'xx'])->assertSessionHasErrors('locale');
        $this->put('/t/acme/account/language', ['locale' => ''])->assertRedirect();
        $this->get('/t/acme/dashboard')->assertSee('Dashboard');
    }
}
