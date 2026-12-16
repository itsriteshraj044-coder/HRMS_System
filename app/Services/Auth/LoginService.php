<?php

namespace App\Services\Auth;

use App\Contracts\SecuredAccount;
use App\Models\LoginEvent;
use App\Models\TenantMembership;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * Password sign-in with rate limiting, progressive account lockout, tenant
 * membership checks and sign-in history.
 *
 * All failure modes return the same generic result to the client so the
 * response never reveals whether an account or membership exists.
 */
class LoginService
{
    public function __construct(
        private readonly LoginEventRecorder $events,
    ) {}

    public function maxAttempts(): int
    {
        return (int) config('hrms.security.max_login_attempts', 5);
    }

    public function lockMinutes(): int
    {
        return (int) config('hrms.security.lockout_minutes', 15);
    }

    public function attempt(AuthArea $area, string $email, #[\SensitiveParameter] string $password, Request $request): LoginResult
    {
        $email = Str::lower(trim($email));
        $throttleKey = $this->throttleKey($area, $email, $request);

        if (RateLimiter::tooManyAttempts($throttleKey, $this->maxAttempts())) {
            $this->events->record(LoginEvent::LOGIN_FAILED, $area, email: $email, request: $request, metadata: ['reason' => 'rate_limited']);

            return LoginResult::Throttled;
        }

        /** @var (SecuredAccount&Model)|null $account */
        $account = $area->accountModel()::query()->where('email', $email)->first();

        if ($account === null) {
            Hash::check($password, $this->dummyHash()); // equalise timing
            $this->fail($area, $throttleKey, $email, $request, 'unknown_account');

            return LoginResult::Failed;
        }

        if ($account->isLocked()) {
            $this->fail($area, $throttleKey, $email, $request, 'locked', $account);

            return LoginResult::Throttled;
        }

        if (! Hash::check($password, $account->password)) {
            $this->registerFailure($area, $account, $request);
            $this->fail($area, $throttleKey, $email, $request, 'bad_password', $account);

            return $account->isLocked() ? LoginResult::Throttled : LoginResult::Failed;
        }

        if (! $account->is_active || ! $this->hasAreaAccess($area, $account)) {
            $this->fail($area, $throttleKey, $email, $request, ! $account->is_active ? 'inactive' : 'no_membership', $account);

            return LoginResult::Failed;
        }

        RateLimiter::clear($throttleKey);
        $account->forceFill(['failed_login_attempts' => 0, 'locked_until' => null]);
        if (Hash::needsRehash($account->password)) {
            $account->password = $password;
        }
        $account->save();

        return $this->startSession($area, $account, $request);
    }

    /**
     * Stateless sign-in for API clients (mobile apps): same throttling,
     * lockout and membership rules as the web, but no session.
     *
     * @return array{0: LoginResult, 1: (SecuredAccount&Model)|null}
     */
    public function attemptStateless(AuthArea $area, string $email, #[\SensitiveParameter] string $password, Request $request): array
    {
        $email = Str::lower(trim($email));
        $throttleKey = $this->throttleKey($area, $email, $request);
        if (RateLimiter::tooManyAttempts($throttleKey, $this->maxAttempts())) {
            $this->events->record(LoginEvent::LOGIN_FAILED, $area, email: $email, request: $request, metadata: ['reason' => 'rate_limited', 'via' => 'api']);

            return [LoginResult::Throttled, null];
        }
        $account = $area->accountModel()::query()->where('email', $email)->first();
        if ($account === null) {
            Hash::check($password, $this->dummyHash());
            $this->fail($area, $throttleKey, $email, $request, 'unknown_account');

            return [LoginResult::Failed, null];
        }
        if ($account->isLocked()) {
            return [LoginResult::Throttled, null];
        }
        if (! Hash::check($password, $account->password)) {
            $this->registerFailure($area, $account, $request);
            $this->fail($area, $throttleKey, $email, $request, 'bad_password', $account);

            return [$account->isLocked() ? LoginResult::Throttled : LoginResult::Failed, null];
        }
        if (! $account->is_active || ! $this->hasAreaAccess($area, $account)) {
            $this->fail($area, $throttleKey, $email, $request, ! $account->is_active ? 'inactive' : 'no_membership', $account);

            return [LoginResult::Failed, null];
        }
        RateLimiter::clear($throttleKey);
        $account->forceFill(['failed_login_attempts' => 0, 'locked_until' => null])->save();
        $this->events->record(LoginEvent::LOGIN_SUCCEEDED, $area, $account, request: $request, metadata: ['via' => 'api']);

        return [LoginResult::Success, $account];
    }

    /** After the password check: sign the account in. */
    public function startSession(AuthArea $area, SecuredAccount&Model $account, Request $request): LoginResult
    {
        $this->completeLogin($area, $account, $request);

        return LoginResult::Success;
    }

    public function completeLogin(AuthArea $area, SecuredAccount&Model $account, Request $request): void
    {
        Auth::guard($area->guard())->login($account);
        $request->session()->regenerate();

        if ($area->isTenant()) {
            $request->session()->put(AuthArea::SESSION_TENANT_KEY, $area->tenant->getKey());
        }

        if ($this->events->isNewDevice($area, $account, $request)) {
            $this->events->record(LoginEvent::NEW_DEVICE, $area, $account, request: $request);
        }

        $this->events->record(LoginEvent::LOGIN_SUCCEEDED, $area, $account, request: $request);
        $account->forceFill(['last_login_at' => now(), 'last_login_ip' => $request->ip()])->save();
    }

    public function logout(AuthArea $area, Request $request): void
    {
        $account = Auth::guard($area->guard())->user();
        if ($account instanceof SecuredAccount) {
            $this->events->record(LoginEvent::LOGOUT, $area, $account, request: $request);
        }

        Auth::guard($area->guard())->logout();
        if ($area->isTenant()) {
            $request->session()->forget(AuthArea::SESSION_TENANT_KEY);
        }

        $otherGuard = $area->isTenant() ? 'platform' : 'web';
        if (Auth::guard($otherGuard)->check()) {
            $request->session()->regenerate();
        } else {
            $request->session()->invalidate();
        }
        $request->session()->regenerateToken();
    }

    /** Tenant users need an active membership in this tenant. */
    public function hasAreaAccess(AuthArea $area, SecuredAccount $account): bool
    {
        if ($area->isPlatform()) {
            return true;
        }

        return $account instanceof User
            && $account->membershipFor($area->tenant)?->status === TenantMembership::STATUS_ACTIVE;
    }

    private function registerFailure(AuthArea $area, SecuredAccount&Model $account, Request $request): void
    {
        $attempts = $account->failed_login_attempts + 1;

        if ($attempts >= $this->maxAttempts()) {
            $account->forceFill([
                'failed_login_attempts' => 0,
                'locked_until' => now()->addMinutes($this->lockMinutes()),
            ])->save();
            $this->events->record(LoginEvent::ACCOUNT_LOCKED, $area, $account, request: $request, metadata: ['minutes' => $this->lockMinutes()]);

            return;
        }

        $account->forceFill(['failed_login_attempts' => $attempts])->save();
    }

    private function fail(AuthArea $area, string $key, string $email, Request $request, string $reason, ?SecuredAccount $account = null): void
    {
        RateLimiter::hit($key, 60);
        $this->events->record(LoginEvent::LOGIN_FAILED, $area, $account, $email, $request, ['reason' => $reason]);
    }

    private function throttleKey(AuthArea $area, string $email, Request $request): string
    {
        return 'login|'.$area->name.'|'.($area->tenant?->getKey() ?? '-').'|'.$email.'|'.$request->ip();
    }

    private function dummyHash(): string
    {
        static $hash = null;

        return $hash ??= Hash::make(Str::random(32));
    }
}
