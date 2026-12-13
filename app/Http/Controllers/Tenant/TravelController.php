<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\TravelRequest;
use App\Notifications\Hr\RequestDecidedNotification;
use App\Notifications\Hr\RequestSubmittedNotification;
use App\Services\Access\RecordScope;
use App\Services\Audit\AuditLogger;
use App\Services\Support\NumberSequence;
use App\Support\Money;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Travel: request → manager approval (travel.approve in scope, never own)
 * → advance paid (travel.manage) → settlement with actual cost; the
 * balance (advance − actual) is shown for recovery or reimbursement.
 */
class TravelController extends Controller
{
    public function __construct(private readonly RecordScope $scope, private readonly TenantContext $context, private readonly AuditLogger $audit) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        $me = $this->scope->employeeFor($user);
        $ids = Gate::allows('travel.approve') ? $this->scope->visibleEmployeeIds($user, 'travel.approve') : [];

        return view('tenant.travel.index', [
            'mine' => $me ? TravelRequest::query()->where('employee_id', $me->id)->latest()->limit(30)->get() : collect(),
            'pending' => Gate::allows('travel.approve') ? TravelRequest::query()->with('employee:id,public_id,display_name')->where('status', 'submitted')
                ->when($ids !== null, fn ($q) => $q->whereIn('employee_id', $ids ?: [0]))->when($me, fn ($q) => $q->where('employee_id', '!=', $me->id))->orderBy('depart_on')->get() : collect(),
            'finance' => Gate::allows('travel.manage') ? TravelRequest::query()->with('employee:id,display_name')->where('status', 'approved')->orderBy('depart_on')->get() : collect(),
            'me' => $me, 'currency' => $this->context->get()->currency,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless(Gate::allows('travel.request'), 403);
        $me = $this->scope->employeeFor($request->user()) ?? abort(403);
        $money = ['nullable', 'regex:/^\d{1,12}(\.\d{1,3})?$/'];
        $v = $request->validate([
            'purpose' => ['required', 'string', 'max:200'], 'from_place' => ['required', 'string', 'max:150'], 'to_place' => ['required', 'string', 'max:150'],
            'depart_on' => ['required', 'date', 'after_or_equal:today'], 'return_on' => ['required', 'date', 'after_or_equal:depart_on'],
            'mode' => ['required', Rule::in(TravelRequest::MODES)], 'currency' => ['required', 'string', 'size:3', 'alpha'],
            'estimated_cost' => $money, 'advance' => $money,
        ]);
        $cur = strtoupper($v['currency']);
        $est = Money::toMinor($v['estimated_cost'] ?? '0', $cur);
        $adv = Money::toMinor($v['advance'] ?? '0', $cur);
        if ($adv > $est && $est > 0) {
            throw ValidationException::withMessages(['advance' => __('travel.errors.advance')]);
        }
        $t = DB::transaction(fn () => TravelRequest::create([
            'number' => app(NumberSequence::class)->formatted('TRV', 'travel', $this->context->id()), 'employee_id' => $me->id,
            'purpose' => $v['purpose'], 'from_place' => $v['from_place'], 'to_place' => $v['to_place'], 'depart_on' => $v['depart_on'], 'return_on' => $v['return_on'],
            'mode' => $v['mode'], 'needs_accommodation' => $request->boolean('needs_accommodation'), 'currency' => $cur, 'estimated_cost_minor' => $est, 'advance_minor' => $adv,
        ]));
        $me->loadMissing('manager.user');
        $me->manager?->user?->notify(new RequestSubmittedNotification('travel', $me->display_name, $t->number.' · '.$t->to_place.' · '.$t->depart_on->toFormattedDateString(), route('tenant.travel.index')));

        return back()->with('status', __('travel.submitted', ['number' => $t->number]));
    }

    public function decide(Request $request, TravelRequest $travel): RedirectResponse
    {
        $travel->load('employee.user');
        abort_unless($travel->employee->user_id !== $request->user()->id && $this->scope->canSeeEmployee($request->user(), 'travel.approve', $travel->employee), 403);
        if ($travel->status !== 'submitted') {
            throw ValidationException::withMessages(['action' => __('travel.errors.decided')]);
        }
        $v = $request->validate(['decision' => ['required', Rule::in(['approve', 'reject'])], 'note' => ['nullable', 'string', 'max:500']]);
        $approve = $v['decision'] === 'approve';
        $travel->forceFill(['status' => $approve ? 'approved' : 'rejected', 'decided_by_user_id' => $request->user()->id, 'decided_at' => now(), 'decision_note' => $v['note'] ?? null])->save();
        $this->audit->log('travel.'.$travel->status, $travel);
        $travel->employee->user?->notify(new RequestDecidedNotification('travel', $approve, $travel->number, $v['note'] ?? null, route('tenant.travel.index')));

        return back()->with('status', __('travel.decided'));
    }

    public function cancel(Request $request, TravelRequest $travel): RedirectResponse
    {
        abort_unless($travel->employee->user_id === $request->user()->id, 403);
        if (! in_array($travel->status, ['submitted', 'approved'], true) || $travel->advance_paid_at) {
            throw ValidationException::withMessages(['action' => __('travel.errors.cannot_cancel')]);
        }
        $travel->forceFill(['status' => 'cancelled'])->save();

        return back()->with('status', __('travel.cancelled'));
    }

    public function payAdvance(TravelRequest $travel): RedirectResponse
    {
        if ($travel->status !== 'approved' || $travel->advance_minor <= 0 || $travel->advance_paid_at) {
            throw ValidationException::withMessages(['action' => __('travel.errors.advance_state')]);
        }
        $travel->forceFill(['advance_paid_at' => now()])->save();
        $this->audit->log('travel.advance_paid', $travel);

        return back()->with('status', __('travel.advance_paid'));
    }

    public function settle(Request $request, TravelRequest $travel): RedirectResponse
    {
        if ($travel->status !== 'approved') {
            throw ValidationException::withMessages(['action' => __('travel.errors.settle_state')]);
        }
        $v = $request->validate(['actual_cost' => ['required', 'regex:/^\d{1,12}(\.\d{1,3})?$/'], 'settlement_note' => ['nullable', 'string', 'max:1000']]);
        $travel->forceFill(['actual_cost_minor' => Money::toMinor($v['actual_cost'], $travel->currency), 'settlement_note' => $v['settlement_note'] ?? null, 'status' => 'completed'])->save();
        $this->audit->log('travel.settled', $travel);

        return back()->with('status', __('travel.settled'));
    }
}
