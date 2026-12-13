<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\AttendanceRecord;
use App\Models\AttendanceRegularization;
use App\Models\Document;
use App\Models\DocumentAcknowledgement;
use App\Models\Employee;
use App\Models\EmployeeChecklistTask;
use App\Models\ExpenseClaim;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\Payslip;
use App\Models\Survey;
use App\Models\SurveyResponse;
use App\Models\Timesheet;
use App\Models\TravelRequest;
use App\Models\WorkflowInstance;
use App\Services\Access\RecordScope;
use App\Services\Hr\EmployeeService;
use App\Services\Modules\ModuleManager;
use App\Services\Time\LeaveService;
use App\Services\Workflow\WorkflowService;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/** Employee self-service (ESS) and manager self-service (MSS) portals. */
class PortalController extends Controller
{
    public function __construct(private readonly RecordScope $scope, private readonly ModuleManager $modules, private readonly TenantContext $context) {}

    public function ess(Request $request, LeaveService $leave): View
    {
        $user = $request->user();
        $me = $this->scope->employeeFor($user) ?? abort(404, __('attendance.errors.no_employee'));
        $u = fn (string $m) => $this->modules->isUsable($m);
        $tz = $this->context->get()->timezone;

        $todo = [];
        if ($u('onboarding') || $u('offboarding')) {
            $n = EmployeeChecklistTask::query()->where('assignee', 'employee')->whereNull('completed_at')->whereHas('checklist', fn ($q) => $q->where('employee_id', $me->id))->count();
            if ($n) {
                $todo[] = ['label' => __('portal.todo.tasks', ['count' => $n]), 'url' => route('tenant.lifecycle.my')];
            }
        }
        if ($u('documents')) {
            $acked = DocumentAcknowledgement::query()->where('employee_id', $me->id)->get()->map(fn ($a) => $a->document_id.':'.$a->version)->all();
            $n = Document::query()->whereNull('employee_id')->where('requires_acknowledgement', true)->get()->reject(fn ($d) => in_array($d->id.':'.$d->version, $acked, true))->count();
            if ($n) {
                $todo[] = ['label' => __('portal.todo.documents', ['count' => $n]), 'url' => route('tenant.documents.index')];
            }
        }
        if ($u('surveys')) {
            $open = Survey::query()->where('status', 'open')->where(fn ($q) => $q->whereNull('closes_on')->orWhereDate('closes_on', '>=', today()))->get();
            $n = $open->reject(fn ($s) => SurveyResponse::query()->where('survey_id', $s->id)->where('respondent_hash', hash_hmac('sha256', 'survey:'.$s->id.':employee:'.$me->id, (string) config('app.key')))->exists())->count();
            if ($n) {
                $todo[] = ['label' => __('portal.todo.surveys', ['count' => $n]), 'url' => route('tenant.surveys.index')];
            }
        }

        $balances = [];
        if ($u('leave')) {
            $year = $leave->yearOf(today());
            foreach (LeaveType::query()->where('is_active', true)->orderBy('name')->get()->filter(fn ($t) => ! $t->gender || $t->gender === $me->gender)->take(4) as $t) {
                $balances[] = ['type' => $t->name, 'available' => $t->isUnlimited() ? null : $leave->available($me, $t, $year)];
            }
        }

        return view('tenant.portal.ess', [
            'me' => $me->load('department', 'designation', 'manager'),
            'today' => $u('attendance') ? AttendanceRecord::query()->where('employee_id', $me->id)->whereDate('work_date', now($tz)->toDateString())->first() : null,
            'attendanceOn' => $u('attendance') && Gate::allows('attendance.punch'),
            'balances' => $balances,
            'todo' => $todo,
            'payslip' => $u('payroll') && Gate::allows('payroll.payslips') ? Payslip::query()->with('run:id,period,status')->where('employee_id', $me->id)->whereHas('run', fn ($q) => $q->where('status', 'paid'))->latest('id')->first() : null,
            'pending' => [
                'leave' => $u('leave') ? LeaveRequest::query()->where('employee_id', $me->id)->where('status', 'pending')->count() : null,
                'workflow' => $u('workflows') ? WorkflowInstance::query()->where('requester_user_id', $user->id)->where('status', 'pending')->count() : null,
            ],
            'links' => $this->essLinks(),
        ]);
    }

    /** @return list<array{label:string,url:string,icon:string}> */
    private function essLinks(): array
    {
        $u = fn (string $m) => $this->modules->isUsable($m);
        $l = [
            [$u('leave') && Gate::allows('leave.apply'), 'nav.my_leave', 'tenant.leave.my', 'calendar-days'],
            [$u('attendance'), 'nav.my_attendance', 'tenant.attendance.my', 'clock'],
            [$u('payroll') && Gate::allows('payroll.payslips'), 'nav.my_payslips', 'tenant.payslips.my', 'wallet'],
            [$u('expenses') && Gate::allows('expenses.submit'), 'nav.my_expenses', 'tenant.expenses.my', 'receipt'],
            [$u('timesheets') && Gate::allows('timesheets.submit'), 'nav.my_timesheet', 'tenant.timesheets.my', 'timer'],
            [$u('hr_letters') && Gate::allows('hr_letters.request'), 'nav.letters', 'tenant.letters.index', 'mail'],
            [$u('helpdesk') && Gate::allows('helpdesk.submit'), 'nav.helpdesk', 'tenant.helpdesk.index', 'life-buoy'],
            [$u('documents') && Gate::allows('documents.view'), 'nav.documents', 'tenant.documents.index', 'file-text'],
            [$u('learning') && Gate::allows('learning.view'), 'nav.learning', 'tenant.learning.index', 'graduation-cap'],
            [$u('goals') && Gate::allows('goals.self'), 'nav.goals', 'tenant.goals.index', 'target'],
            [true, 'nav.my_profile', 'tenant.profile', 'user-round'],
        ];

        return array_values(array_map(fn ($x) => ['label' => __($x[1]), 'url' => route($x[2]), 'icon' => $x[3]], array_filter($l, fn ($x) => $x[0])));
    }

    public function editContact(Request $request): View
    {
        return view('tenant.portal.contact', ['me' => $this->scope->employeeFor($request->user()) ?? abort(404)]);
    }

    /** Employees update their own contact details; identity, bank and job fields stay with HR. */
    public function updateContact(Request $request, EmployeeService $employees): RedirectResponse
    {
        $me = $this->scope->employeeFor($request->user()) ?? abort(404);
        $v = $request->validate([
            'phone' => ['nullable', 'string', 'max:32', 'regex:/^[0-9 +().-]+$/'],
            'personal_email' => ['nullable', 'email', 'max:190'],
            'current_address' => ['nullable', 'string', 'max:1000'],
            'emergency_contacts' => ['nullable', 'array', 'max:3'],
            'emergency_contacts.*.name' => ['nullable', 'string', 'max:120'],
            'emergency_contacts.*.relation' => ['nullable', 'string', 'max:60'],
            'emergency_contacts.*.phone' => ['nullable', 'string', 'max:32', 'regex:/^[0-9 +().-]*$/'],
        ]);
        $v['emergency_contacts'] = array_values(array_filter($v['emergency_contacts'] ?? [], fn ($c) => ! empty($c['name']) || ! empty($c['phone'])));
        $employees->update($me, $v, today()->toDateString(), __('portal.self_update'));

        return redirect()->route('tenant.ess')->with('status', __('portal.contact_saved'));
    }

    public function mss(Request $request, WorkflowService $workflows): View
    {
        $user = $request->user();
        $me = $this->scope->employeeFor($user);
        $ids = array_values(array_diff($this->scope->visibleEmployeeIds($user, 'mss.portal') ?? Employee::query()->current()->pluck('id')->all(), [$me?->id]));
        $u = fn (string $m) => $this->modules->isUsable($m);
        $tz = $this->context->get()->timezone;
        $todayStr = now($tz)->toDateString();

        $team = Employee::query()->current()->whereIn('id', $ids ?: [0])->with('designation:id,name')->orderBy('display_name')
            ->get(['id', 'public_id', 'first_name', 'last_name', 'display_name', 'photo_path', 'designation_id', 'status', 'probation_end_date', 'date_of_birth', 'date_of_joining']);
        $onLeave = $u('leave') ? LeaveRequest::query()->whereIn('employee_id', $team->pluck('id'))->where('status', 'approved')->whereDate('start_date', '<=', $todayStr)->whereDate('end_date', '>=', $todayStr)->pluck('employee_id')->all() : [];
        $present = $u('attendance') ? AttendanceRecord::query()->whereIn('employee_id', $team->pluck('id'))->whereDate('work_date', $todayStr)->whereNotNull('check_in_at')->pluck('employee_id')->all() : [];

        $approvals = array_filter([
            'leave' => $u('leave') && Gate::allows('leave.approve') ? [LeaveRequest::query()->whereIn('employee_id', $ids ?: [0])->where('status', 'pending')->count(), route('tenant.leave.approvals')] : null,
            'attendance' => $u('attendance') && Gate::allows('attendance.approve') ? [AttendanceRegularization::query()->whereIn('employee_id', $ids ?: [0])->where('status', 'pending')->count(), route('tenant.attendance.approvals')] : null,
            'expenses' => $u('expenses') && Gate::allows('expenses.approve') ? [ExpenseClaim::query()->whereIn('employee_id', $ids ?: [0])->where('status', 'submitted')->count(), route('tenant.expenses.approvals')] : null,
            'timesheets' => $u('timesheets') && Gate::allows('timesheets.approve') ? [Timesheet::query()->whereIn('employee_id', $ids ?: [0])->where('status', 'submitted')->count(), route('tenant.timesheets.approvals')] : null,
            'travel' => $u('travel') && Gate::allows('travel.approve') ? [TravelRequest::query()->whereIn('employee_id', $ids ?: [0])->where('status', 'submitted')->count(), route('tenant.travel.index')] : null,
            'workflow' => $u('workflows') ? [$workflows->inbox($user)->count(), route('tenant.workflows.inbox')] : null,
        ]);

        return view('tenant.portal.mss', [
            'team' => $team, 'onLeave' => $onLeave, 'present' => $present, 'approvals' => $approvals,
            'attendanceOn' => $u('attendance'), 'leaveOn' => $u('leave'),
            'probation' => $team->filter(fn ($e) => $e->status === 'probation' && $e->probation_end_date && $e->probation_end_date->lte(today()->addDays(30))),
        ]);
    }
}
