<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\Recognition;
use App\Models\Suggestion;
use App\Notifications\InfoNotification;
use App\Services\Access\RecordScope;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Recognition wall with celebrations (birthdays, work anniversaries) and a suggestion box. */
class EngagementController extends Controller
{
    public function __construct(private readonly RecordScope $scope, private readonly TenantContext $context) {}

    public function index(Request $request): View
    {
        $me = $this->scope->employeeFor($request->user());

        return view('tenant.engagement.index', [
            'feed' => Recognition::query()->with(['from:id,public_id,first_name,last_name,display_name,photo_path', 'to:id,public_id,first_name,last_name,display_name,photo_path'])->latest()->paginate(20),
            'me' => $me,
            'colleagues' => $me ? Employee::query()->current()->whereKeyNot($me->id)->orderBy('display_name')->pluck('display_name', 'id')->all() : [],
            'celebrations' => $this->celebrations(),
            'leaders' => Recognition::query()->where('created_at', '>=', now()->subDays(90))->selectRaw('to_employee_id, count(*) as c')
                ->groupBy('to_employee_id')->orderByDesc('c')->limit(5)->get()
                ->map(fn ($r) => ['employee' => Employee::query()->find($r->to_employee_id, ['id', 'display_name']), 'count' => (int) $r->c])->filter(fn ($r) => $r['employee']),
        ]);
    }

    public function recognise(Request $request): RedirectResponse
    {
        abort_unless(Gate::allows('engagement.participate'), 403);
        $me = $this->scope->employeeFor($request->user()) ?? abort(403);
        $v = $request->validate([
            'to_employee_id' => ['required', Rule::exists('employees', 'id')->where('tenant_id', $this->context->id()), Rule::notIn([$me->id])],
            'badge' => ['required', Rule::in(Recognition::BADGES)], 'message' => ['required', 'string', 'max:1000'],
        ]);
        $r = Recognition::create($v + ['from_employee_id' => $me->id]);
        Employee::query()->with('user')->find($v['to_employee_id'])?->user?->notify(new InfoNotification('recognition',
            ['from' => $me->display_name, 'badge' => __('engagement.badges.'.$r->badge)], route('tenant.engagement.index')));

        return back()->with('status', __('engagement.recognised'));
    }

    public function destroyRecognition(int $id): RedirectResponse
    {
        Recognition::query()->findOrFail($id)->delete();

        return back()->with('status', __('engagement.removed'));
    }

    public function suggestions(Request $request): View
    {
        $me = $this->scope->employeeFor($request->user());
        $manage = Gate::allows('engagement.manage');
        $status = in_array($request->query('status'), Suggestion::STATUSES, true) ? $request->query('status') : null;

        return view('tenant.engagement.suggestions', [
            'suggestions' => Suggestion::query()->with('employee:id,display_name')
                ->when(! $manage, fn ($q) => $q->where(fn ($w) => $w->where('employee_id', $me?->id ?? 0)->orWhereIn('status', ['planned', 'implemented'])))
                ->when($status, fn ($q, $s) => $q->where('status', $s))->latest()->paginate(20)->withQueryString(),
            'manage' => $manage, 'status' => $status, 'me' => $me,
        ]);
    }

    public function suggest(Request $request): RedirectResponse
    {
        abort_unless(Gate::allows('engagement.participate'), 403);
        $me = $this->scope->employeeFor($request->user()) ?? abort(403);
        $v = $request->validate(['title' => ['required', 'string', 'max:200'], 'body' => ['required', 'string', 'max:5000']]);
        Suggestion::create($v + ['employee_id' => $request->boolean('anonymous') ? null : $me->id]);

        return back()->with('status', __('engagement.suggested'));
    }

    public function respond(Request $request, int $id): RedirectResponse
    {
        $v = $request->validate(['status' => ['required', Rule::in(Suggestion::STATUSES)], 'response' => ['nullable', 'string', 'max:3000']]);
        Suggestion::query()->findOrFail($id)->update($v);

        return back()->with('status', __('engagement.responded'));
    }

    /** Birthdays (opted-in: date of birth on file) and work anniversaries in the next 14 days. */
    private function celebrations(): array
    {
        $out = [];
        $today = today();
        foreach (Employee::query()->current()->get(['id', 'public_id', 'first_name', 'last_name', 'display_name', 'photo_path', 'date_of_birth', 'date_of_joining']) as $e) {
            foreach (['birthday' => $e->date_of_birth, 'anniversary' => $e->date_of_joining] as $kind => $date) {
                if (! $date) {
                    continue;
                }
                $next = $date->copy()->year($today->year);
                if ($next->lt($today)) {
                    $next->addYear();
                }
                $days = (int) $today->diffInDays($next);
                $years = $next->year - $date->year;
                if ($days <= 14 && ($kind === 'birthday' || $years >= 1)) {
                    $out[] = ['employee' => $e, 'kind' => $kind, 'date' => $next, 'days' => $days, 'years' => $years];
                }
            }
        }
        usort($out, fn ($a, $b) => $a['days'] <=> $b['days']);

        return array_slice($out, 0, 20);
    }
}
