<?php

namespace App\Services\Platform;

use App\Enums\TenantStatus;
use App\Models\AuditLog;
use App\Models\Industry;
use App\Models\LoginEvent;
use App\Models\PlatformAdmin;
use App\Models\SupportAccessGrant;
use App\Models\Tenant;
use App\Models\TenantDomain;
use App\Models\TenantMembership;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

/**
 * Aggregates for the Super Admin dashboard. Everything here is computed
 * from live data. Money is reported per currency (no FX conversion).
 */
class PlatformMetrics
{
    public function __construct(private readonly TenantContext $context) {}

    public function summary(): array
    {
        return $this->context->bypass(function () {
            $byStatus = Tenant::query()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status')->all();

            return [
                'tenants_total' => array_sum($byStatus),
                'tenants_by_status' => collect(TenantStatus::cases())->mapWithKeys(fn ($s) => [$s->value => (int) ($byStatus[$s->value] ?? 0)])->all(),
                'trials_ending_7d' => Tenant::query()->where('status', TenantStatus::Trial)->whereBetween('trial_ends_at', [now(), now()->addDays(7)])->count(),
                'members_active' => TenantMembership::withoutTenancy()->where('status', TenantMembership::STATUS_ACTIVE)->count(),
                'members_invited' => TenantMembership::withoutTenancy()->where('status', TenantMembership::STATUS_INVITED)->count(),
                'people' => DB::table('tenant_memberships')->where('status', 'active')->distinct()->count('user_id'),
                'platform_staff' => PlatformAdmin::query()->where('is_active', true)->count(),
                'domains_pending' => TenantDomain::withoutTenancy()->whereIn('status', [TenantDomain::STATUS_PENDING, TenantDomain::STATUS_FAILED, TenantDomain::STATUS_VERIFIED])->count(),
                'support_pending' => SupportAccessGrant::withoutTenancy()->where('status', SupportAccessGrant::PENDING)->count(),
                'failed_logins_24h' => LoginEvent::withoutTenancy()->where('event', LoginEvent::LOGIN_FAILED)->where('created_at', '>=', now()->subDay())->count(),
                'lockouts_24h' => LoginEvent::withoutTenancy()->where('event', LoginEvent::ACCOUNT_LOCKED)->where('created_at', '>=', now()->subDay())->count(),
            ];
        });
    }

    /**
     * Commercial KPIs per currency: MRR (monthly-normalised recurring charge of
     * subscriptions in good standing, excluding trials and lifetime plans),
     * ARR = MRR × 12, outstanding and overdue balances, renewals due in 30
     * days and payments collected in the last 30 days.
     */
    public function commercial(): array
    {
        return $this->context->bypass(function () {
            $pricing = app(\App\Services\Billing\Pricing::class);
            $mrr = [];
            $subs = \App\Models\Subscription::withoutTenancy()->with('plan')->whereNull('ended_at')
                ->whereIn('status', [\App\Models\Subscription::ACTIVE, \App\Models\Subscription::PAST_DUE, \App\Models\Subscription::GRACE])->get();
            foreach ($subs as $sub) {
                $mrr[$sub->currency] = ($mrr[$sub->currency] ?? 0) + $pricing->monthlyRecurring($sub);
            }
            $open = \App\Models\Invoice::withoutTenancy()->whereIn('status', \App\Models\Invoice::OPEN)
                ->selectRaw('currency, sum(total_minor - amount_paid_minor) as balance, count(*) as n')->groupBy('currency')->get();
            $overdue = \App\Models\Invoice::withoutTenancy()->whereIn('status', \App\Models\Invoice::OPEN)->whereDate('due_date', '<', now()->toDateString())->count();
            $collected = \App\Models\Payment::withoutTenancy()->where('status', 'succeeded')->where('paid_at', '>=', now()->subDays(30))
                ->selectRaw('currency, sum(amount_minor) as total')->groupBy('currency')->pluck('total', 'currency')->map(fn ($v) => (int) $v)->all();

            return [
                'mrr' => $mrr,
                'arr' => array_map(fn ($v) => $v * 12, $mrr),
                'outstanding' => $open->mapWithKeys(fn ($r) => [$r->currency => (int) $r->balance])->all(),
                'overdue' => $overdue,
                'renewals_30d' => \App\Models\Subscription::withoutTenancy()->whereNull('ended_at')->where('status', \App\Models\Subscription::ACTIVE)
                    ->where('auto_renew', true)->where('cancel_at_period_end', false)->whereBetween('current_period_end', [now(), now()->addDays(30)])->count(),
                'collected_30d' => $collected,
                'subscriptions' => $subs->count(),
            ];
        });
    }

    /** @return list<array{label:string,total:int}> */
    public function industryDistribution(int $limit = 8): array
    {
        // whereHas (not HAVING without GROUP BY) keeps this portable across MySQL/MariaDB/SQLite.
        return Industry::query()
            ->whereHas('tenants')
            ->withCount('tenants')
            ->orderByDesc('tenants_count')
            ->limit($limit)
            ->get()
            ->map(fn ($i) => ['label' => $i->name, 'total' => (int) $i->tenants_count])
            ->all();
    }

    /** New workspaces per month for the last N months (oldest first). */
    public function growth(int $months = 6): array
    {
        $rows = Tenant::query()
            ->where('created_at', '>=', now()->startOfMonth()->subMonths($months - 1))
            ->get(['created_at'])
            ->groupBy(fn ($t) => $t->created_at->format('Y-m'))
            ->map->count();

        $out = [];
        for ($i = $months - 1; $i >= 0; $i--) {
            $key = now()->startOfMonth()->subMonths($i)->format('Y-m');
            $out[] = ['label' => now()->startOfMonth()->subMonths($i)->format('M'), 'total' => (int) ($rows[$key] ?? 0)];
        }

        return $out;
    }

    public function recentActivity(int $limit = 10)
    {
        return $this->context->bypass(fn () => AuditLog::withoutTenancy()->latest('id')->limit($limit)->get());
    }

    public function recentTenants(int $limit = 6)
    {
        return Tenant::query()->with('industry:id,name')->latest('id')->limit($limit)->get();
    }

    /** Lightweight system health for shared hosting (no shell access needed). */
    public function health(): array
    {
        $dbOk = true;
        try {
            DB::select('select 1');
        } catch (\Throwable) {
            $dbOk = false;
        }

        return [
            'database' => $dbOk,
            'db_driver' => DB::connection()->getDriverName(),
            'queue_pending' => DB::table('jobs')->count(),
            'queue_failed' => DB::table('failed_jobs')->count(),
            'php' => PHP_VERSION,
            'laravel' => app()->version(),
            'app_version' => config('hrms.version'),
            'environment' => app()->environment(),
            'debug' => (bool) config('app.debug'),
        ];
    }
}
