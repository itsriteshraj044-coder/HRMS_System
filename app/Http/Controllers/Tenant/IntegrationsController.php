<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\NotificationDelivery;
use App\Models\Webhook;
use App\Models\WebhookDelivery;
use App\Services\Audit\AuditLogger;
use App\Services\Integrations\WebhookService;
use App\Services\Notifications\MessagingChannels;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Workspace integrations (company.settings.manage): SMS / WhatsApp / push channels and outbound webhooks. */
class IntegrationsController extends Controller
{
    public function __construct(private readonly MessagingChannels $channels, private readonly AuditLogger $audit) {}

    public function index(): View
    {
        return view('tenant.settings.integrations', [
            'settings' => $this->channels->settings(),
            'deliveries' => NotificationDelivery::query()->with('user:id,name')->latest('id')->limit(30)->get(),
            'sentToday' => NotificationDelivery::query()->where('channel', '!=', 'push')->where('status', 'sent')->where('created_at', '>=', today())->count(),
            'webhooks' => Webhook::query()->withCount(['deliveries as failed_count' => fn ($q) => $q->where('status', 'failed')])->orderBy('name')->get(),
            'webhookDeliveries' => WebhookDelivery::query()->with('webhook:id,name')->latest('id')->limit(30)->get(),
            'secret' => session('webhook_secret'),
        ]);
    }

    public function saveChannel(Request $request, string $channel): RedirectResponse
    {
        abort_unless(in_array($channel, MessagingChannels::CHANNELS, true), 404);
        $v = $request->validate([
            'provider' => ['nullable', 'required_if:enabled,1', Rule::in(MessagingChannels::PROVIDERS[$channel])],
            'config' => ['nullable', 'array'], 'config.*' => ['nullable', 'string', 'max:20000'],
        ]);
        $provider = $v['provider'] ?? null;
        $config = (array) ($v['config'] ?? []);
        if ($provider === 'webhook' && ! empty($config['url'])) {
            try {
                WebhookService::assertPublicUrl($config['url']);
            } catch (\InvalidArgumentException $e) {
                throw ValidationException::withMessages(['config.url' => $e->getMessage()]);
            }
        }
        if ($provider === 'fcm' && ! empty($config['service_account_json'])) {
            $sa = json_decode($config['service_account_json'], true);
            if (! is_array($sa) || empty($sa['private_key']) || empty($sa['client_email']) || empty($sa['project_id'])) {
                throw ValidationException::withMessages(['config.service_account_json' => __('integrations.errors.fcm_json')]);
            }
        }
        $this->channels->save($channel, $request->boolean('enabled'), $provider, $config);
        $this->audit->log('integrations.channel_saved', null, new: ['channel' => $channel, 'provider' => $provider, 'enabled' => $request->boolean('enabled')]);

        return back()->with('status', __('integrations.saved'));
    }

    public function saveLimit(Request $request): RedirectResponse
    {
        $v = $request->validate(['daily_limit' => ['required', 'integer', 'between:0,100000']]);
        $this->channels->saveLimit((int) $v['daily_limit']);

        return back()->with('status', __('integrations.saved'));
    }

    public function testChannel(Request $request, string $channel): RedirectResponse
    {
        $cfg = $this->channels->settings()['channels'][$channel] ?? null;
        abort_unless($cfg && $cfg['enabled'], 404);
        $ok = $this->channels->sendTo($request->user(), $channel, $cfg, __('integrations.test_message', ['company' => app(\App\Support\Tenancy\TenantContext::class)->get()->name]), null);

        return back()->with($ok ? 'status' : 'error', $ok ? __('integrations.test_sent') : __('integrations.test_failed'));
    }

    // ---- Webhooks ----

    public function storeWebhook(Request $request): RedirectResponse
    {
        $v = $this->validatedWebhook($request);
        $secret = 'whsec_'.Str::random(40);
        $hook = Webhook::create($v + ['secret' => $secret, 'created_by_user_id' => $request->user()->id]);
        $this->audit->log('integrations.webhook_created', $hook, new: ['name' => $hook->name, 'events' => $hook->events]);

        return back()->with('webhook_secret', $secret)->with('status', __('integrations.webhooks.created'));
    }

    public function updateWebhook(Request $request, int $id): RedirectResponse
    {
        $hook = Webhook::query()->findOrFail($id);
        $v = $this->validatedWebhook($request);
        $hook->update($v + ['is_active' => $request->boolean('is_active'), 'failure_count' => $request->boolean('is_active') && ! $hook->is_active ? 0 : $hook->failure_count]);

        return back()->with('status', __('integrations.saved'));
    }

    public function destroyWebhook(int $id): RedirectResponse
    {
        $hook = Webhook::query()->findOrFail($id);
        $this->audit->log('integrations.webhook_deleted', $hook, old: ['name' => $hook->name]);
        $hook->delete();

        return back()->with('status', __('integrations.webhooks.deleted'));
    }

    public function testWebhook(int $id, WebhookService $webhooks): RedirectResponse
    {
        $ok = $webhooks->test(Webhook::query()->findOrFail($id));

        return back()->with($ok ? 'status' : 'error', $ok ? __('integrations.webhooks.test_ok') : __('integrations.webhooks.test_failed'));
    }

    private function validatedWebhook(Request $request): array
    {
        $v = $request->validate([
            'name' => ['required', 'string', 'max:120'], 'url' => ['required', 'url', 'max:500'],
            'events' => ['required', 'array', 'min:1'], 'events.*' => [Rule::in(array_merge(['*'], WebhookService::EVENTS))],
        ]);
        try {
            WebhookService::assertPublicUrl($v['url']);
        } catch (\InvalidArgumentException $e) {
            throw ValidationException::withMessages(['url' => $e->getMessage()]);
        }

        return ['name' => $v['name'], 'url' => $v['url'], 'events' => array_values(array_unique($v['events']))];
    }
}
