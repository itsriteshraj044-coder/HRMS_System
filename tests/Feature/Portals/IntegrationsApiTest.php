<?php

namespace Tests\Feature\Portals;

use App\Models\ExpenseCategory;
use App\Models\NotificationDelivery;
use App\Models\PushDevice;
use App\Models\Ticket;
use App\Models\User;
use App\Models\UserPreference;
use App\Models\Webhook;
use App\Models\WebhookDelivery;
use App\Notifications\InfoNotification;
use App\Services\Auth\Totp;
use App\Services\Integrations\WebhookService;
use App\Services\Modules\ModuleManager;
use App\Services\Notifications\MessagingChannels;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\EmployeeHelpers;
use Tests\TestCase;

class IntegrationsApiTest extends TestCase
{
    use EmployeeHelpers, RefreshDatabase;

    protected bool $seed = true;

    private function setupTenant(): array
    {
        $result = $this->provision(['slug' => 'acme', 'currency' => 'INR']);
        $tenant = $result->tenant;
        app(ModuleManager::class)->enable($tenant, ['ess', 'expenses', 'reimbursements', 'helpdesk', 'documents', 'timesheets', 'projects', 'leave', 'attendance']);
        $empUser = $this->member($tenant, ['employee']);
        $emp = $this->employee($tenant, ['first_name' => 'Eli', 'phone' => '98765 43210'], $empUser);

        return [$tenant, $this->owner($result), $empUser, $emp];
    }

    public function test_api_token_sign_in_with_mfa_and_write_endpoints(): void
    {
        [$tenant, , $empUser] = $this->setupTenant();
        $this->postJson('/api/v1/t/acme/auth/token', ['email' => $empUser->email, 'password' => 'wrong-password', 'device_name' => 'Pixel'])->assertUnauthorized();
        $res = $this->postJson('/api/v1/t/acme/auth/token', ['email' => $empUser->email, 'password' => self::PASSWORD, 'device_name' => 'Pixel'])->assertCreated();
        $token = $res->json('data.token');
        $this->assertSame(['read', 'write'], $res->json('data.abilities'));
        $this->app['auth']->forgetGuards();

        // Push device registration.
        $this->withToken($token)->postJson('/api/v1/t/acme/devices', ['token' => str_repeat('a', 40), 'platform' => 'android'])->assertCreated();
        $this->assertSame(1, $this->asTenant($tenant, fn () => PushDevice::count()));
        $this->assertNotSame(str_repeat('a', 40), \DB::table('push_devices')->value('token'), 'Token stored encrypted');

        // Expense claim through the API.
        $cat = $this->asTenant($tenant, fn () => ExpenseCategory::create(['name' => 'Meals', 'code' => 'MEAL']));
        $this->withToken($token)->getJson('/api/v1/t/acme/expense-categories')->assertOk()->assertJsonPath('data.0.name', 'Meals');
        $this->withToken($token)->postJson('/api/v1/t/acme/expenses', ['title' => 'Lunch', 'currency' => 'INR', 'submit' => true,
            'items' => [['expense_category_id' => $cat->id, 'spent_on' => today()->toDateString(), 'description' => 'Team', 'amount' => '450.50']]])
            ->assertCreated()->assertJsonPath('data.status', 'submitted')->assertJsonPath('data.total', '450.50');
        $this->withToken($token)->getJson('/api/v1/t/acme/expenses')->assertOk()->assertJsonCount(1, 'data');

        // Ticket + reply.
        $t = $this->withToken($token)->postJson('/api/v1/t/acme/tickets', ['subject' => 'Laptop slow', 'description' => 'Very slow'])->assertCreated();
        $this->withToken($token)->postJson('/api/v1/t/acme/tickets/'.$t->json('data.id').'/reply', ['body' => 'Any update?'])->assertCreated();
        $this->assertSame(1, $this->asTenant($tenant, fn () => Ticket::firstOrFail()->messages()->count()));

        // Timesheet save.
        $this->withToken($token)->postJson('/api/v1/t/acme/timesheet', ['week' => today()->toDateString(), 'rows' => [['description' => 'Admin', 'hours' => ['8', '8', '', '', '', '', '']]]])
            ->assertOk()->assertJsonPath('data.total_minutes', 960);

        // Employees cannot upload workspace documents.
        $this->withToken($token)->postJson('/api/v1/t/acme/documents', ['title' => 'x', 'category' => 'policy', 'file' => \Illuminate\Http\UploadedFile::fake()->createWithContent('a.pdf', "%PDF-1.4\n%%EOF")])->assertForbidden();

        // Revoke.
        $this->withToken($token)->deleteJson('/api/v1/t/acme/auth/token')->assertOk();
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson('/api/v1/t/acme/me')->assertUnauthorized();
        $this->assertSame(0, $this->asTenant($tenant, fn () => PushDevice::count()), 'Devices of a revoked token are removed');

        // MFA accounts must send the code.
        $secret = app(Totp::class)->generateSecret();
        $empUser->forceFill(['mfa_secret' => $secret, 'mfa_enabled_at' => now()])->save();
        $this->postJson('/api/v1/t/acme/auth/token', ['email' => $empUser->email, 'password' => self::PASSWORD, 'device_name' => 'Pixel'])
            ->assertUnauthorized()->assertJsonPath('mfa_required', true);
        $this->postJson('/api/v1/t/acme/auth/token', ['email' => $empUser->email, 'password' => self::PASSWORD, 'device_name' => 'Pixel', 'otp' => app(Totp::class)->codeAt($secret, app(Totp::class)->timestep())])->assertCreated();
    }

    public function test_webhooks_are_signed_ssrf_safe_and_retried(): void
    {
        [$tenant, $owner] = $this->setupTenant();
        $this->actingAsMember($owner, $tenant)->get('/t/acme/settings/integrations')->assertOk();
        $this->post('/t/acme/settings/webhooks', ['name' => 'Internal', 'url' => 'https://127.0.0.1/hook', 'events' => ['employee.created']])->assertSessionHasErrors('url');
        $this->post('/t/acme/settings/webhooks', ['name' => 'Plain', 'url' => 'http://93.184.216.34/hook', 'events' => ['employee.created']])->assertSessionHasErrors('url');
        $this->post('/t/acme/settings/webhooks', ['name' => 'ERP', 'url' => 'https://93.184.216.34/hook', 'events' => ['employee.created']])->assertSessionHasNoErrors();
        $secret = session('webhook_secret');
        $this->assertStringStartsWith('whsec_', $secret);

        Http::fake(['93.184.216.34/*' => Http::sequence()->push('', 500)->push('', 200)]);
        $this->employee($tenant, ['first_name' => 'New']);
        $delivery = $this->asTenant($tenant, fn () => WebhookDelivery::where('event', 'employee.created')->firstOrFail());
        $this->artisan('hrms:webhooks-retry')->assertSuccessful(); // outside HTTP the after-response dispatch has not run; send now
        $delivery->refresh();
        $this->assertSame('pending', $delivery->status);
        $this->assertSame(1, $delivery->attempts);
        Http::assertSent(function ($req) use ($secret) {
            [$t, $v1] = array_map(fn ($p) => explode('=', $p, 2)[1], explode(',', $req->header('X-HRMS-Signature')[0]));

            return hash_equals(hash_hmac('sha256', $t.'.'.$req->body(), $secret), $v1) && ! str_contains($req->body(), 'New');
        });

        $this->travel(5)->minutes();
        $this->artisan('hrms:webhooks-retry')->assertSuccessful();
        $this->assertSame('delivered', $delivery->fresh()->status);
        $this->assertSame(0, $this->asTenant($tenant, fn () => Webhook::firstOrFail()->failure_count));
    }

    public function test_sms_and_push_mirror_notifications_for_opted_in_members(): void
    {
        [$tenant, $owner, $empUser] = $this->setupTenant();
        $this->actingAsMember($owner, $tenant)->put('/t/acme/settings/integrations/channels/sms', ['enabled' => '1', 'provider' => 'twilio',
            'config' => ['account_sid' => 'AC123', 'auth_token' => 'secret-token', 'from' => '+14155550100']])->assertSessionHasNoErrors();
        $this->assertStringNotContainsString('secret-token', (string) \DB::table('tenant_settings')->where('key', 'channels')->value('value'));
        // Blank secret keeps the stored one.
        $this->put('/t/acme/settings/integrations/channels/sms', ['enabled' => '1', 'provider' => 'twilio', 'config' => ['account_sid' => 'AC123', 'auth_token' => '', 'from' => '+14155550100']]);
        $this->assertSame('secret-token', $this->asTenant($tenant, fn () => app(MessagingChannels::class)->settings()['channels']['sms']['config']['auth_token']));

        // Member opts into SMS for updates.
        $this->actingAsMember($empUser, $tenant)->put('/t/acme/notifications/preferences', ['email' => ['requests'], 'channels' => ['sms' => ['updates']]])->assertSessionHasNoErrors();
        Http::fake(['api.twilio.com/*' => Http::response(['sid' => 'SM1'], 201)]);
        $this->asTenant($tenant, fn () => $empUser->notify(new InfoNotification('document_shared', ['title' => 'Handbook'], 'https://example.test/x')));
        Http::assertSent(fn ($r) => str_contains($r->url(), 'AC123/Messages.json') && $r['To'] === '+919876543210' && str_contains($r['Body'], 'Handbook'));
        $log = $this->asTenant($tenant, fn () => NotificationDelivery::sole());
        $this->assertSame('sent', $log->status);
        $this->assertStringNotContainsString('98765', (string) $log->recipient, 'Recipient masked in the log');

        // Daily limit.
        $this->asTenant($tenant, fn () => app(MessagingChannels::class)->saveLimit(1));
        $this->asTenant($tenant, fn () => $empUser->notify(new InfoNotification('document_shared', ['title' => 'Second'], 'https://example.test/y')));
        $this->assertSame('skipped', $this->asTenant($tenant, fn () => NotificationDelivery::latest('id')->value('status')));
    }

    public function test_dashboard_builder_sizes_and_workspace_default(): void
    {
        [$tenant, $owner, $empUser] = $this->setupTenant();
        $keys = array_keys(\App\Support\Dashboard\Widgets::registered());
        $this->actingAsMember($owner, $tenant)->get('/t/acme/dashboard/customize')->assertOk();
        $this->post('/t/acme/dashboard/customize', ['scope' => 'workspace', 'order' => $keys, 'visible' => [$keys[0]], 'sizes' => [$keys[0] => 'full']])->assertSessionHasNoErrors();
        // Member without a layout inherits the workspace default.
        $layout = $this->asTenant($tenant, fn () => \App\Support\Dashboard\Widgets::layout($empUser));
        $this->assertSame('workspace', $layout['source']);
        $this->assertSame('full', $layout['sizes'][$keys[0]]);
        $this->actingAsMember($empUser, $tenant)->post('/t/acme/dashboard/customize', ['scope' => 'workspace', 'order' => $keys])->assertForbidden();
        $this->post('/t/acme/dashboard/customize', ['scope' => 'me', 'order' => $keys, 'visible' => $keys, 'sizes' => [$keys[0] => 'huge']])->assertSessionHasErrors();
        $this->post('/t/acme/dashboard/customize', ['scope' => 'me', 'order' => $keys, 'visible' => $keys])->assertRedirect('/t/acme/dashboard');
        $this->assertSame('user', $this->asTenant($tenant, fn () => \App\Support\Dashboard\Widgets::layout($empUser)['source']));
        $this->get('/t/acme/dashboard')->assertOk();
        $this->post('/t/acme/dashboard/customize', ['scope' => 'reset'])->assertRedirect();
        $this->assertFalse($this->asTenant($tenant, fn () => UserPreference::where('user_id', $empUser->id)->where('key', 'dashboard.layout')->exists()));
    }
}
