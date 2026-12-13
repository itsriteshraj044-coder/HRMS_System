<?php

namespace App\Services\Notifications;

use App\Models\Employee;
use App\Models\NotificationDelivery;
use App\Models\PushDevice;
use App\Models\TenantSetting;
use App\Models\User;
use App\Models\UserPreference;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Optional outbound channels next to email and in-app notifications:
 *
 *  - SMS: Twilio, MSG91, or a generic HTTPS webhook (your own gateway).
 *  - WhatsApp: Twilio WhatsApp, or Meta WhatsApp Cloud API with an
 *    approved template that takes the message as its single body parameter.
 *  - Push: Firebase Cloud Messaging (HTTP v1) to devices registered via the API.
 *
 * Credentials are stored encrypted per workspace. Members opt in per channel
 * and category; SMS/WhatsApp go to the phone number on their employee
 * record. A daily cap per workspace limits provider costs. Every attempt is
 * logged (recipient masked) in notification_deliveries.
 */
class MessagingChannels
{
    public const CHANNELS = ['sms', 'whatsapp', 'push'];

    public const PROVIDERS = [
        'sms' => ['twilio', 'msg91', 'webhook'],
        'whatsapp' => ['twilio', 'meta'],
        'push' => ['fcm'],
    ];

    /** Credential fields per provider (all stored encrypted). */
    public const FIELDS = [
        'twilio' => ['account_sid', 'auth_token', 'from'],
        'msg91' => ['auth_key', 'sender_id', 'template_id'],
        'webhook' => ['url', 'secret'],
        'meta' => ['phone_number_id', 'access_token', 'template', 'language'],
        'fcm' => ['service_account_json'],
    ];

    public const SECRET_FIELDS = ['auth_token', 'auth_key', 'secret', 'access_token', 'service_account_json'];

    /** @return array{daily_limit:int, channels:array<string, array{enabled:bool, provider:?string, config:array<string,string>}>} */
    public function settings(): array
    {
        $v = (array) (TenantSetting::query()->where('group', 'notifications')->where('key', 'channels')->value('value') ?? []);
        $channels = [];
        foreach (self::CHANNELS as $c) {
            $row = (array) ($v['channels'][$c] ?? []);
            $config = [];
            if (! empty($row['config'])) {
                try {
                    $config = (array) json_decode(Crypt::decryptString($row['config']), true);
                } catch (Throwable) {
                    $config = [];
                }
            }
            $provider = in_array($row['provider'] ?? null, self::PROVIDERS[$c], true) ? $row['provider'] : null;
            $channels[$c] = ['enabled' => (bool) ($row['enabled'] ?? false) && $provider !== null, 'provider' => $provider, 'config' => $config];
        }

        return ['daily_limit' => (int) ($v['daily_limit'] ?? 500), 'channels' => $channels];
    }

    /** Blank secret inputs keep the stored value. */
    public function save(string $channel, bool $enabled, ?string $provider, array $config): void
    {
        $current = $this->settings();
        $old = $current['channels'][$channel]['provider'] === $provider ? $current['channels'][$channel]['config'] : [];
        $clean = [];
        foreach (self::FIELDS[$provider] ?? [] as $f) {
            $val = trim((string) ($config[$f] ?? ''));
            $clean[$f] = $val === '' && in_array($f, self::SECRET_FIELDS, true) ? ($old[$f] ?? '') : $val;
        }
        $row = TenantSetting::query()->firstOrNew(['group' => 'notifications', 'key' => 'channels']);
        $value = (array) ($row->value ?? []);
        $value['channels'][$channel] = ['enabled' => $enabled, 'provider' => $provider, 'config' => Crypt::encryptString(json_encode($clean))];
        $row->value = $value;
        $row->save();
    }

    public function saveLimit(int $limit): void
    {
        $row = TenantSetting::query()->firstOrNew(['group' => 'notifications', 'key' => 'channels']);
        $row->value = array_merge((array) ($row->value ?? []), ['daily_limit' => $limit]);
        $row->save();
    }

    /** @return list<string> enabled channels */
    public function enabled(): array
    {
        return array_keys(array_filter($this->settings()['channels'], fn ($c) => $c['enabled']));
    }

    /** @return list<string> categories the member opted into for this channel (push defaults to all) */
    public function optedIn(User $user, string $channel): array
    {
        $v = UserPreference::query()->where('user_id', $user->id)->where('key', 'notifications.'.$channel.'_on')->value('value');
        if ($v === null) {
            return $channel === 'push' ? \App\Support\Notifications\NotificationPreferences::CATEGORIES : [];
        }

        return array_values(array_intersect((array) $v, \App\Support\Notifications\NotificationPreferences::CATEGORIES));
    }

    public function phoneFor(User $user): ?string
    {
        $phone = Employee::query()->where('user_id', $user->id)->value('phone');
        if (! $phone) {
            return null;
        }
        $digits = preg_replace('/[^0-9+]/', '', $phone);
        if (! str_starts_with($digits, '+')) {
            $code = config('hrms.default_phone_country_code', '+91');
            $digits = $code.ltrim($digits, '0');
        }

        return preg_match('/^\+[1-9][0-9]{7,14}$/', $digits) ? $digits : null;
    }

    /** Deliver one notification text to a member on every channel they opted into for the category. */
    public function deliver(User $user, string $category, string $text, ?string $url): void
    {
        $settings = $this->settings();
        foreach ($settings['channels'] as $channel => $cfg) {
            if (! $cfg['enabled'] || ! in_array($category, $this->optedIn($user, $channel), true)) {
                continue;
            }
            if ($channel !== 'push' && NotificationDelivery::query()->where('channel', '!=', 'push')->where('status', 'sent')->where('created_at', '>=', today())->count() >= $settings['daily_limit']) {
                $this->log($user, $channel, $cfg['provider'], 'skipped', null, null, 'Daily limit reached');

                continue;
            }
            $this->sendTo($user, $channel, $cfg, $text, $url);
        }
    }

    /** @return bool sent */
    public function sendTo(User $user, string $channel, array $cfg, string $text, ?string $url): bool
    {
        $text = mb_substr(trim($text), 0, 300);
        if ($channel === 'push') {
            $devices = PushDevice::query()->where('user_id', $user->id)->get();
            if ($devices->isEmpty()) {
                return false;
            }
            $ok = false;
            foreach ($devices as $d) {
                try {
                    $id = $this->fcm($cfg['config'], $d->token, $text, $url);
                    $this->log($user, 'push', 'fcm', 'sent', $d->platform, $id);
                    $ok = true;
                } catch (Throwable $e) {
                    $this->log($user, 'push', 'fcm', 'failed', $d->platform, null, $e->getMessage());
                    if (str_contains($e->getMessage(), 'UNREGISTERED') || str_contains($e->getMessage(), 'NOT_FOUND')) {
                        $d->delete();
                    }
                }
            }

            return $ok;
        }
        $phone = $this->phoneFor($user);
        if ($phone === null) {
            $this->log($user, $channel, $cfg['provider'], 'skipped', null, null, 'No valid phone number on the employee record');

            return false;
        }
        $body = $url ? $text."\n".$url : $text;
        try {
            $id = match ([$channel, $cfg['provider']]) {
                ['sms', 'twilio'] => $this->twilio($cfg['config'], $phone, $body, false),
                ['sms', 'msg91'] => $this->msg91($cfg['config'], $phone, $body),
                ['sms', 'webhook'] => $this->webhook($cfg['config'], $phone, $body),
                ['whatsapp', 'twilio'] => $this->twilio($cfg['config'], $phone, $body, true),
                ['whatsapp', 'meta'] => $this->meta($cfg['config'], $phone, $body),
            };
            $this->log($user, $channel, $cfg['provider'], 'sent', $phone, $id);

            return true;
        } catch (Throwable $e) {
            $this->log($user, $channel, $cfg['provider'], 'failed', $phone, null, $e->getMessage());

            return false;
        }
    }

    private function twilio(array $c, string $to, string $body, bool $whatsapp): ?string
    {
        $prefix = $whatsapp ? 'whatsapp:' : '';
        $r = Http::asForm()->withBasicAuth($c['account_sid'] ?? '', $c['auth_token'] ?? '')->timeout(15)
            ->post('https://api.twilio.com/2010-04-01/Accounts/'.rawurlencode($c['account_sid'] ?? '').'/Messages.json',
                ['To' => $prefix.$to, 'From' => $prefix.($c['from'] ?? ''), 'Body' => $body])->throw();

        return $r->json('sid');
    }

    private function msg91(array $c, string $to, string $body): ?string
    {
        $r = Http::withHeaders(['authkey' => $c['auth_key'] ?? ''])->timeout(15)->post('https://control.msg91.com/api/v5/flow/', [
            'template_id' => $c['template_id'] ?? '', 'sender' => $c['sender_id'] ?? '',
            'recipients' => [['mobiles' => ltrim($to, '+'), 'message' => $body]],
        ])->throw();

        return $r->json('request_id') ?? $r->json('message');
    }

    private function webhook(array $c, string $to, string $body): ?string
    {
        $payload = json_encode(['to' => $to, 'message' => $body]);
        $r = Http::withHeaders(['X-HRMS-Signature' => 'sha256='.hash_hmac('sha256', $payload, $c['secret'] ?? '')])
            ->withBody($payload, 'application/json')->timeout(15)->post($c['url'] ?? '')->throw();

        return (string) ($r->json('id') ?? '');
    }

    private function meta(array $c, string $to, string $body): ?string
    {
        $r = Http::withToken($c['access_token'] ?? '')->timeout(15)->post('https://graph.facebook.com/v20.0/'.rawurlencode($c['phone_number_id'] ?? '').'/messages', [
            'messaging_product' => 'whatsapp', 'to' => ltrim($to, '+'), 'type' => 'template',
            'template' => ['name' => $c['template'] ?? '', 'language' => ['code' => $c['language'] ?: 'en'],
                'components' => [['type' => 'body', 'parameters' => [['type' => 'text', 'text' => mb_substr($body, 0, 1000)]]]]],
        ])->throw();

        return $r->json('messages.0.id');
    }

    /** FCM HTTP v1: OAuth2 access token from the service account (RS256 JWT), cached ~55 min. */
    private function fcm(array $c, string $token, string $text, ?string $url): ?string
    {
        $sa = json_decode($c['service_account_json'] ?? '', true);
        if (! is_array($sa) || empty($sa['private_key']) || empty($sa['client_email']) || empty($sa['project_id'])) {
            throw new \RuntimeException('Invalid Firebase service account JSON');
        }
        $access = cache()->remember('fcm-token:'.hash('sha256', $sa['client_email'].($sa['private_key_id'] ?? '')), 3300, function () use ($sa) {
            $b64 = fn ($d) => rtrim(strtr(base64_encode($d), '+/', '-_'), '=');
            $now = time();
            $unsigned = $b64(json_encode(['alg' => 'RS256', 'typ' => 'JWT'])).'.'.$b64(json_encode([
                'iss' => $sa['client_email'], 'scope' => 'https://www.googleapis.com/auth/firebase.messaging',
                'aud' => 'https://oauth2.googleapis.com/token', 'iat' => $now, 'exp' => $now + 3600,
            ]));
            if (! openssl_sign($unsigned, $sig, $sa['private_key'], OPENSSL_ALGO_SHA256)) {
                throw new \RuntimeException('Could not sign the Firebase token request');
            }

            return Http::asForm()->timeout(15)->post('https://oauth2.googleapis.com/token', [
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer', 'assertion' => $unsigned.'.'.$b64($sig),
            ])->throw()->json('access_token');
        });
        $r = Http::withToken($access)->timeout(15)->post('https://fcm.googleapis.com/v1/projects/'.rawurlencode($sa['project_id']).'/messages:send', [
            'message' => ['token' => $token, 'notification' => ['title' => app(\App\Support\Tenancy\TenantContext::class)->get()?->name ?? config('app.name'), 'body' => $text],
                'data' => array_filter(['url' => $url])],
        ]);
        if ($r->failed()) {
            throw new \RuntimeException(mb_substr($r->status().' '.($r->json('error.status') ?? '').' '.($r->json('error.message') ?? ''), 0, 400));
        }

        return $r->json('name');
    }

    private function log(User $user, string $channel, ?string $provider, string $status, ?string $recipient, ?string $id, ?string $error = null): void
    {
        $masked = $recipient && str_starts_with($recipient, '+') ? substr($recipient, 0, 3).str_repeat('•', max(0, strlen($recipient) - 6)).substr($recipient, -3) : $recipient;
        NotificationDelivery::create(['user_id' => $user->id, 'channel' => $channel, 'provider' => (string) $provider, 'status' => $status,
            'recipient' => $masked, 'provider_id' => $id ? mb_substr($id, 0, 120) : null, 'error' => $error ? mb_substr($error, 0, 500) : null]);
    }
}
