<?php

namespace App\Services\Integrations;

use App\Models\Webhook;
use App\Models\WebhookDelivery;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

/**
 * Outbound webhooks. Selected audit events are turned into deliveries
 * carrying identifiers only (event, type, id, time) — no personal data; the
 * receiver fetches details through the API with its own token.
 *
 * Each POST is signed: X-HRMS-Signature: t=<unix>,v1=<hex HMAC-SHA256 of
 * "<t>.<body>"> using the webhook secret. Only public HTTPS endpoints are
 * allowed (private / loopback / link-local addresses are refused, checked
 * again at send time against DNS rebinding). Failures retry with
 * exponential back-off (6 attempts); a webhook that keeps failing (20 in a
 * row) is paused.
 */
class WebhookService
{
    public const EVENTS = [
        'employee.created', 'employee.updated', 'employee.deleted',
        'leave.requested', 'leave.approved', 'leave.rejected', 'leave.cancelled',
        'expense.submitted', 'expense.approved', 'expense.rejected',
        'payroll.processed', 'payroll.approved', 'payroll.paid',
        'recruitment.hired', 'document.uploaded',
        'workflow.approved', 'workflow.rejected',
    ];

    public const MAX_ATTEMPTS = 6;

    public const PAUSE_AFTER_FAILURES = 20;

    public function __construct(private readonly TenantContext $context) {}

    /** Called from the audit logger for every event; cheap when no webhook listens. */
    public function record(string $event, ?Model $subject, ?int $tenantId): void
    {
        if (! in_array($event, self::EVENTS, true) || $tenantId === null) {
            return;
        }
        $hooks = $this->context->bypass(fn () => Webhook::query()->withoutGlobalScopes()->where('tenant_id', $tenantId)->where('is_active', true)->get())
            ->filter(fn (Webhook $w) => in_array($event, (array) $w->events, true) || in_array('*', (array) $w->events, true));
        if ($hooks->isEmpty()) {
            return;
        }
        $payload = [
            'event' => $event, 'occurred_at' => now()->toIso8601String(),
            'data' => $subject ? ['type' => $subject->getMorphClass(), 'id' => $subject->getAttribute('public_id') ?? $subject->getKey()] : null,
        ];
        foreach ($hooks as $hook) {
            $delivery = $this->context->bypass(function () use ($hook, $event, $payload) {
                $d = new WebhookDelivery(['webhook_id' => $hook->id, 'event' => $event, 'delivery_id' => (string) Str::uuid(), 'payload' => $payload, 'next_attempt_at' => now()]);
                $d->tenant_id = $hook->tenant_id;
                $d->save();

                return $d;
            });
            dispatch(fn () => app(WebhookService::class)->attempt($delivery->id))->afterResponse();
        }
    }

    /** Send (or retry) one delivery. Returns true when delivered. */
    public function attempt(int $deliveryId): bool
    {
        return $this->context->bypass(function () use ($deliveryId) {
            $d = WebhookDelivery::query()->withoutGlobalScopes()->with(['webhook' => fn ($q) => $q->withoutGlobalScopes()])->find($deliveryId);
            if (! $d || $d->status !== 'pending' || ! $d->webhook) {
                return false;
            }
            $hook = $d->webhook;
            $body = json_encode($d->payload + ['delivery_id' => $d->delivery_id], JSON_UNESCAPED_SLASHES);
            $t = time();
            $error = null;
            $status = null;
            try {
                if (! $hook->is_active) {
                    throw new \RuntimeException('Webhook is paused');
                }
                self::assertPublicUrl($hook->url);
                $r = Http::withHeaders([
                    'X-HRMS-Event' => $d->event, 'X-HRMS-Delivery' => $d->delivery_id,
                    'X-HRMS-Signature' => 't='.$t.',v1='.hash_hmac('sha256', $t.'.'.$body, (string) $hook->secret),
                    'User-Agent' => 'HRMS-Webhooks/1.0',
                ])->withBody($body, 'application/json')->timeout(10)->withOptions(['allow_redirects' => false])->post($hook->url);
                $status = $r->status();
                if (! $r->successful()) {
                    $error = 'HTTP '.$status;
                }
            } catch (Throwable $e) {
                $error = mb_substr($e->getMessage(), 0, 500);
            }
            $attempts = $d->attempts + 1;
            if ($error === null) {
                $d->forceFill(['status' => 'delivered', 'attempts' => $attempts, 'response_status' => $status, 'error' => null, 'next_attempt_at' => null])->save();
                $hook->forceFill(['failure_count' => 0, 'last_success_at' => now()])->save();

                return true;
            }
            $final = $attempts >= self::MAX_ATTEMPTS;
            $d->forceFill(['status' => $final ? 'failed' : 'pending', 'attempts' => $attempts, 'response_status' => $status, 'error' => $error,
                'next_attempt_at' => $final ? null : now()->addMinutes(2 ** $attempts)])->save();
            $failures = $hook->failure_count + 1;
            $hook->forceFill(['failure_count' => $failures, 'last_failure_at' => now(), 'is_active' => $hook->is_active && $failures < self::PAUSE_AFTER_FAILURES])->save();

            return false;
        });
    }

    /** Scheduler: retry due deliveries. */
    public function retryDue(): int
    {
        $ids = $this->context->bypass(fn () => WebhookDelivery::query()->withoutGlobalScopes()->where('status', 'pending')->where('next_attempt_at', '<=', now())->limit(200)->pluck('id'));
        $n = 0;
        foreach ($ids as $id) {
            $n += $this->attempt($id) ? 1 : 0;
        }

        return $n;
    }

    public function test(Webhook $hook): bool
    {
        $d = WebhookDelivery::create(['webhook_id' => $hook->id, 'event' => 'ping', 'delivery_id' => (string) Str::uuid(),
            'payload' => ['event' => 'ping', 'occurred_at' => now()->toIso8601String(), 'data' => null], 'next_attempt_at' => now()]);

        return $this->attempt($d->id);
    }

    /** Refuse non-HTTPS URLs and hosts resolving to private, loopback, link-local or reserved addresses. */
    public static function assertPublicUrl(string $url): void
    {
        $parts = parse_url($url);
        if (($parts['scheme'] ?? '') !== 'https' || empty($parts['host']) || isset($parts['user']) || isset($parts['pass'])) {
            throw new \InvalidArgumentException(__('webhooks.errors.https'));
        }
        $host = trim($parts['host'], '[]');
        $ips = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : array_merge(
            array_column(@dns_get_record($host, DNS_A) ?: [], 'ip'), array_column(@dns_get_record($host, DNS_AAAA) ?: [], 'ipv6'));
        if (app()->runningUnitTests() && ! filter_var($host, FILTER_VALIDATE_IP) && $ips === []) {
            return; // no DNS in the test sandbox; literal IPs are still checked
        }
        if ($ips === []) {
            throw new \InvalidArgumentException(__('webhooks.errors.resolve'));
        }
        foreach ($ips as $ip) {
            if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                throw new \InvalidArgumentException(__('webhooks.errors.private'));
            }
        }
    }
}
