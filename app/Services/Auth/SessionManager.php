<?php

namespace App\Services\Auth;

use App\Contracts\SecuredAccount;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Device / session listing and revocation (database session driver).
 *
 * With any other driver these methods are no-ops; production uses the
 * database driver (see DEPLOYMENT.md). Revoking a session row signs out every
 * identity in that browser session (tenant user and platform admin alike).
 */
class SessionManager
{
    public function supported(): bool
    {
        return config('session.driver') === 'database';
    }

    private function column(SecuredAccount $account): string
    {
        return $account->authGuard() === 'platform' ? 'platform_admin_id' : 'user_id';
    }

    private function table()
    {
        return DB::connection(config('session.connection'))->table(config('session.table', 'sessions'));
    }

    /** @return Collection<int,object{id:string,ip_address:?string,user_agent:?string,last_active:Carbon,is_current:bool}> */
    public function forAccount(SecuredAccount&Model $account, ?string $currentId = null): Collection
    {
        if (! $this->supported()) {
            return collect();
        }

        return $this->table()
            ->where($this->column($account), $account->getKey())
            ->orderByDesc('last_activity')
            ->get(['id', 'ip_address', 'user_agent', 'last_activity'])
            ->map(fn ($row) => (object) [
                'id' => $row->id,
                'ip_address' => $row->ip_address,
                'user_agent' => $row->user_agent,
                'last_active' => Carbon::createFromTimestamp($row->last_activity),
                'is_current' => $row->id === $currentId,
            ]);
    }

    public function revoke(SecuredAccount&Model $account, string $sessionId): bool
    {
        if (! $this->supported()) {
            return false;
        }

        return $this->table()
            ->where('id', $sessionId)
            ->where($this->column($account), $account->getKey())
            ->delete() > 0;
    }

    public function revokeOthers(SecuredAccount&Model $account, ?string $currentId): int
    {
        if (! $this->supported()) {
            return 0;
        }

        return $this->table()
            ->where($this->column($account), $account->getKey())
            ->when($currentId, fn ($q) => $q->where('id', '!=', $currentId))
            ->delete();
    }

    public function revokeAll(SecuredAccount&Model $account): int
    {
        return $this->revokeOthers($account, null);
    }
}
