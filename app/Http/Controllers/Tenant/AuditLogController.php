<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Company audit log (tenant-scoped automatically). */
class AuditLogController extends Controller
{
    public function __invoke(Request $request): View
    {
        $filters = $request->validate([
            'event' => ['nullable', 'string', 'max:128', 'regex:/^[a-z0-9_.]+$/'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
        ]);

        $logs = AuditLog::query()
            ->when($filters['event'] ?? null, fn ($q, $e) => $q->where('event', 'like', str_replace(['%', '_'], ['\%', '\_'], $e).'%'))
            ->when($filters['from'] ?? null, fn ($q, $d) => $q->where('created_at', '>=', $d))
            ->when($filters['to'] ?? null, fn ($q, $d) => $q->where('created_at', '<=', $d.' 23:59:59'))
            ->latest('id')
            ->paginate(50)
            ->withQueryString();

        $userIds = $logs->where('actor_type', 'user')->pluck('actor_id')->unique();

        // Platform staff actions are labelled generically ("Platform support"),
        // not by staff name, inside a client workspace.
        return view('tenant.audit.index', [
            'logs' => $logs,
            'filters' => $filters,
            'users' => User::query()->whereIn('id', $userIds)->pluck('name', 'id'),
        ]);
    }
}
