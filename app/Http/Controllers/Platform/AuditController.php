<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Tenant;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Platform-wide audit log viewer (runs inside platform.context bypass). */
class AuditController extends Controller
{
    public function __invoke(Request $request): View
    {
        $filters = $request->validate([
            'tenant' => ['nullable', 'string', 'max:63'],
            'event' => ['nullable', 'string', 'max:128', 'regex:/^[a-z0-9_.]+$/'],
            'actor' => ['nullable', 'in:user,platform_admin,system'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
        ]);

        $tenant = isset($filters['tenant']) ? Tenant::query()->where('slug', $filters['tenant'])->first() : null;

        $logs = AuditLog::query()
            ->when($tenant, fn ($q) => $q->where('tenant_id', $tenant->id))
            ->when(isset($filters['tenant']) && ! $tenant, fn ($q) => $q->whereRaw('1 = 0'))
            ->when($filters['event'] ?? null, fn ($q, $e) => $q->where('event', 'like', str_replace(['%', '_'], ['\%', '\_'], $e).'%'))
            ->when($filters['actor'] ?? null, fn ($q, $a) => $q->where('actor_type', $a))
            ->when($filters['from'] ?? null, fn ($q, $d) => $q->where('created_at', '>=', $d))
            ->when($filters['to'] ?? null, fn ($q, $d) => $q->where('created_at', '<=', $d.' 23:59:59'))
            ->latest('id')
            ->paginate(50)
            ->withQueryString();

        $tenantNames = Tenant::query()->whereIn('id', $logs->pluck('tenant_id')->filter()->unique())->pluck('slug', 'id');

        return view('platform.audit.index', ['logs' => $logs, 'filters' => $filters, 'tenantNames' => $tenantNames]);
    }
}
