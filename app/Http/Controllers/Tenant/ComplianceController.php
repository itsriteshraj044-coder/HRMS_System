<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\ComplianceItem;
use App\Models\ComplianceLog;
use App\Models\Document;
use App\Models\DocumentAcknowledgement;
use App\Models\Employee;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Operations\ComplianceService;
use App\Support\Files\SecureFiles;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * Compliance calendar: the workspace's own list of obligations with due
 * dates, owners, recurrence and evidence. The system tracks what the
 * company enters; it does not know or check any law.
 */
class ComplianceController extends Controller
{
    public function __construct(private readonly ComplianceService $compliance, private readonly TenantContext $context) {}

    public function index(Request $request): View
    {
        $items = ComplianceItem::query()->with('owner:id,name')->where('is_active', true)->orderBy('due_on')->get();
        $policies = Document::query()->whereNull('employee_id')->where('requires_acknowledgement', true)->get();
        $headcount = Employee::query()->current()->count();

        return view('tenant.compliance.index', [
            'items' => $items,
            'byState' => $items->groupBy(fn ($i) => $i->state()),
            'inactive' => ComplianceItem::query()->where('is_active', false)->orderBy('title')->get(),
            'policies' => $policies->map(fn ($d) => ['doc' => $d, 'acks' => DocumentAcknowledgement::query()->where('document_id', $d->id)->where('version', $d->version)->count(), 'total' => $headcount]),
            'owners' => Gate::allows('compliance.manage') ? User::query()->whereHas('memberships', fn ($q) => $q->where('tenant_id', $this->context->id())->where('status', 'active'))->orderBy('name')->pluck('name', 'id')->all() : [],
            'manage' => Gate::allows('compliance.manage'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $item = ComplianceItem::create($this->validated($request));
        app(AuditLogger::class)->log('compliance.created', $item, new: ['title' => $item->title]);

        return back()->with('status', __('compliance.saved'));
    }

    public function show(int $id): View
    {
        $item = ComplianceItem::query()->with(['owner:id,name', 'logs' => fn ($q) => $q->latest('id'), 'logs.user:id,name'])->findOrFail($id);

        return view('tenant.compliance.show', [
            'item' => $item, 'manage' => Gate::allows('compliance.manage'),
            'owners' => Gate::allows('compliance.manage') ? User::query()->whereHas('memberships', fn ($q) => $q->where('tenant_id', $this->context->id())->where('status', 'active'))->orderBy('name')->pluck('name', 'id')->all() : [],
        ]);
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        ComplianceItem::query()->findOrFail($id)->update($this->validated($request) + ['is_active' => $request->boolean('is_active')]);

        return back()->with('status', __('compliance.saved'));
    }

    public function complete(Request $request, int $id): RedirectResponse
    {
        $item = ComplianceItem::query()->findOrFail($id);
        $v = $request->validate(['completed_on' => ['required', 'date', 'before_or_equal:today'], 'note' => ['nullable', 'string', 'max:1000'], 'evidence' => ['nullable', 'file', 'max:10240']]);
        $this->compliance->complete($item, $v['completed_on'], $v['note'] ?? null, $request->file('evidence'), $request->user());

        return back()->with('status', __('compliance.completed'));
    }

    public function evidence(int $logId): Response
    {
        $log = ComplianceLog::query()->with('item')->findOrFail($logId);
        abort_unless($log->evidence_path, 404);

        return SecureFiles::download($log->evidence_path, $log->item->title.'-'.$log->period_due_on->toDateString(), true);
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'title' => ['required', 'string', 'max:200'], 'category' => ['required', Rule::in(ComplianceItem::CATEGORIES)],
            'description' => ['nullable', 'string', 'max:3000'], 'frequency' => ['required', Rule::in(ComplianceItem::FREQUENCIES)],
            'due_on' => ['required', 'date'], 'remind_days_before' => ['required', 'integer', 'between:0,90'],
            'owner_user_id' => ['nullable', Rule::exists('tenant_memberships', 'user_id')->where('tenant_id', $this->context->id())],
        ]);
    }
}
