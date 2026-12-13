<?php

namespace App\Services\Audit;

use App\Models\AuditLog;
use App\Models\PlatformAdmin;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

/**
 * Append-only audit trail writer.
 *
 * Sensitive attributes are always redacted before storage.
 */
class AuditLogger
{
    private const REDACT = ['password', 'remember_token', 'mfa_secret', 'mfa_recovery_codes', 'token', 'token_hash', 'verification_token', 'bank_account_number', 'api_key', 'secret'];

    public function __construct(private readonly TenantContext $context) {}

    /**
     * @param  array<string,mixed>|null  $old
     * @param  array<string,mixed>|null  $new
     * @param  array<string,mixed>  $metadata
     */
    public function log(
        string $event,
        ?Model $auditable = null,
        ?Tenant $tenant = null,
        ?array $old = null,
        ?array $new = null,
        array $metadata = [],
    ): AuditLog {
        [$actorType, $actorId] = $this->actor();
        $tenantId = $tenant?->getKey() ?? $this->context->id();
        $request = app()->runningInConsole() && ! app()->runningUnitTests() ? null : request();

        $log = $this->context->bypass(function () use ($event, $auditable, $tenantId, $old, $new, $metadata, $actorType, $actorId, $request) {
            $log = new AuditLog([
                'actor_type' => $actorType,
                'actor_id' => $actorId,
                'event' => $event,
                'auditable_type' => $auditable ? $auditable->getMorphClass() : null,
                'auditable_id' => $auditable?->getKey(),
                'old_values' => $old ? $this->redact($old) : null,
                'new_values' => $new ? $this->redact($new) : null,
                'metadata' => $metadata ?: null,
                'ip_address' => $request?->ip(),
                'user_agent' => $request ? mb_substr((string) $request->userAgent(), 0, 500) : null,
            ]);
            $log->tenant_id = $tenantId;
            $log->save();

            return $log;
        });
        try {
            app(\App\Services\Integrations\WebhookService::class)->record($event, $auditable, $tenantId);
        } catch (\Throwable $e) {
            report($e); // webhooks must never break the audited action
        }

        return $log;
    }

    /** @return array{0:?string,1:?int} */
    private function actor(): array
    {
        $platform = Auth::guard('platform')->user();
        if ($platform instanceof PlatformAdmin) {
            return ['platform_admin', $platform->getKey()];
        }

        $user = Auth::guard('web')->user();
        if ($user instanceof User) {
            return ['user', $user->getKey()];
        }

        return ['system', null];
    }

    /** @param array<string,mixed> $values */
    private function redact(array $values): array
    {
        foreach ($values as $key => $value) {
            if (is_string($key) && in_array(strtolower($key), self::REDACT, true)) {
                $values[$key] = '[redacted]';
            } elseif (is_array($value)) {
                $values[$key] = $this->redact($value);
            }
        }

        return $values;
    }
}
