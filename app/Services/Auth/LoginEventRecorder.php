<?php

namespace App\Services\Auth;

use App\Contracts\SecuredAccount;
use App\Models\LoginEvent;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

class LoginEventRecorder
{
    public function __construct(private readonly TenantContext $context) {}

    /** @param array<string,mixed> $metadata */
    public function record(
        string $event,
        AuthArea $area,
        ?SecuredAccount $account = null,
        ?string $email = null,
        ?Request $request = null,
        array $metadata = [],
    ): LoginEvent {
        $request ??= request();

        return $this->context->bypass(function () use ($event, $area, $account, $email, $request, $metadata) {
            $row = new LoginEvent([
                'guard' => $area->guard(),
                'account_id' => $account instanceof Model ? $account->getKey() : null,
                'email' => $email ?? $account?->email,
                'event' => $event,
                'ip_address' => $request->ip(),
                'user_agent' => mb_substr((string) $request->userAgent(), 0, 500),
                'device_hash' => self::deviceHash($request),
                'metadata' => $metadata ?: null,
            ]);
            $row->tenant_id = $area->tenant?->getKey();
            $row->save();

            return $row;
        });
    }

    public static function deviceHash(Request $request): string
    {
        return hash('sha256', (string) $request->userAgent());
    }

    /**
     * True when this account has signed in before, but never from this
     * device/browser. The very first sign-in is not treated as "new".
     */
    public function isNewDevice(AuthArea $area, SecuredAccount&Model $account, Request $request): bool
    {
        return $this->context->bypass(function () use ($area, $account, $request) {
            $base = LoginEvent::withoutTenancy()
                ->where('guard', $area->guard())
                ->where('account_id', $account->getKey())
                ->where('event', LoginEvent::LOGIN_SUCCEEDED);

            if (! (clone $base)->exists()) {
                return false;
            }

            return ! (clone $base)->where('device_hash', self::deviceHash($request))->exists();
        });
    }

    /** Recent history for one account. */
    public function recentFor(string $guard, SecuredAccount&Model $account, int $limit = 15): Collection
    {
        return $this->context->bypass(fn () => LoginEvent::withoutTenancy()
            ->where('guard', $guard)
            ->where('account_id', $account->getKey())
            ->latest('id')
            ->limit($limit)
            ->get());
    }
}
