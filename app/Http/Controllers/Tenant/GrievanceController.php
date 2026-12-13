<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\Grievance;
use App\Models\GrievanceNote;
use App\Models\User;
use App\Notifications\InfoNotification;
use App\Services\Access\RecordScope;
use App\Services\Audit\AuditLogger;
use App\Services\Support\NumberSequence;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Confidential grievances: only the reporter and grievances.manage holders
 * can open a case; every case view by a handler is audit-logged. Internal
 * notes are hidden from the reporter.
 */
class GrievanceController extends Controller
{
    public function __construct(private readonly RecordScope $scope, private readonly TenantContext $context, private readonly AuditLogger $audit) {}

    public function index(Request $request): View
    {
        $me = $this->scope->employeeFor($request->user());
        $manage = Gate::allows('grievances.manage');
        $status = in_array($request->query('status'), Grievance::STATUSES, true) ? $request->query('status') : null;

        return view('tenant.grievances.index', [
            'mine' => $me ? Grievance::query()->where('employee_id', $me->id)->latest()->get() : collect(),
            'cases' => $manage ? Grievance::query()->with(['employee:id,display_name', 'assignee:id,name'])->when($status, fn ($q, $s) => $q->where('status', $s), fn ($q) => $q->whereIn('status', ['submitted', 'under_review']))
                ->latest()->paginate(25)->withQueryString() : null,
            'manage' => $manage, 'status' => $status, 'me' => $me,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless(Gate::allows('grievances.submit'), 403);
        $me = $this->scope->employeeFor($request->user()) ?? abort(403);
        $v = $request->validate([
            'category' => ['required', Rule::in(Grievance::CATEGORIES)], 'subject' => ['required', 'string', 'max:200'],
            'description' => ['required', 'string', 'max:10000'], 'against' => ['nullable', 'string', 'max:200'], 'incident_date' => ['nullable', 'date', 'before_or_equal:today'],
        ]);
        $g = DB::transaction(fn () => Grievance::create($v + ['employee_id' => $me->id, 'number' => app(NumberSequence::class)->formatted('GRV', 'grievance', $this->context->id())]));
        $this->audit->log('grievance.submitted', $g);

        return redirect()->route('tenant.grievances.show', $g)->with('status', __('grievances.submitted', ['number' => $g->number]));
    }

    public function show(Request $request, Grievance $grievance): View
    {
        $grievance->load('employee');
        $isReporter = $grievance->employee->user_id === $request->user()->id;
        $manage = Gate::allows('grievances.manage');
        abort_unless($isReporter || $manage, 404);
        if (! $isReporter) {
            $this->audit->log('grievance.viewed', $grievance);
        }

        return view('tenant.grievances.show', [
            'g' => $grievance->load('assignee:id,name'), 'isReporter' => $isReporter, 'manage' => $manage && ! $isReporter,
            'notes' => $grievance->notes()->with('user:id,name')->when(! $manage || $isReporter, fn ($q) => $q->where('is_internal', false))->orderBy('id')->get(),
            'handlers' => $manage ? User::query()->whereHas('memberships', fn ($q) => $q->where('tenant_id', $this->context->id())->where('status', 'active'))->get()
                ->filter(fn (User $u) => Gate::forUser($u)->allows('grievances.manage') && $u->id !== $grievance->employee->user_id)->pluck('name', 'id')->all() : [],
        ]);
    }

    public function note(Request $request, Grievance $grievance): RedirectResponse
    {
        $grievance->load('employee.user');
        $isReporter = $grievance->employee->user_id === $request->user()->id;
        abort_unless($isReporter || Gate::allows('grievances.manage'), 404);
        $v = $request->validate(['body' => ['required', 'string', 'max:5000']]);
        $internal = ! $isReporter && $request->boolean('internal');
        GrievanceNote::create(['grievance_id' => $grievance->id, 'user_id' => $request->user()->id, 'body' => $v['body'], 'is_internal' => $internal]);
        if (! $isReporter && ! $internal) {
            $grievance->employee->user?->notify(new InfoNotification('grievance_update', ['number' => $grievance->number, 'status' => __('grievances.statuses.'.$grievance->status)], route('tenant.grievances.show', $grievance)));
        }

        return back()->with('status', __('grievances.noted'));
    }

    public function update(Request $request, Grievance $grievance): RedirectResponse
    {
        $grievance->load('employee.user');
        abort_if($grievance->employee->user_id === $request->user()->id, 403);
        $v = $request->validate([
            'status' => ['required', Rule::in(Grievance::STATUSES)], 'assigned_user_id' => ['nullable', 'integer'],
            'resolution' => ['nullable', 'required_if:status,resolved', 'string', 'max:5000'],
        ]);
        if (isset($v['assigned_user_id'])) {
            $assignee = User::query()->find($v['assigned_user_id']);
            abort_unless($assignee && $assignee->membershipFor($this->context->get()) && Gate::forUser($assignee)->allows('grievances.manage') && $assignee->id !== $grievance->employee->user_id, 422);
        }
        $old = $grievance->status;
        $grievance->forceFill([
            'status' => $v['status'], 'assigned_user_id' => $v['assigned_user_id'] ?? null, 'resolution' => $v['resolution'] ?? $grievance->resolution,
            'resolved_at' => in_array($v['status'], ['resolved', 'closed', 'rejected'], true) ? ($grievance->resolved_at ?? now()) : null,
        ])->save();
        $this->audit->log('grievance.updated', $grievance, old: ['status' => $old], new: ['status' => $grievance->status]);
        if ($old !== $grievance->status) {
            $grievance->employee->user?->notify(new InfoNotification('grievance_update', ['number' => $grievance->number, 'status' => __('grievances.statuses.'.$grievance->status)], route('tenant.grievances.show', $grievance)));
        }

        return back()->with('status', __('grievances.updated'));
    }
}
