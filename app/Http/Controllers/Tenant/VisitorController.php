<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\Employee;
use App\Models\Visitor;
use App\Notifications\InfoNotification;
use App\Services\Access\RecordScope;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Front desk log: pre-registration by hosts, walk-ins, check-in (host notified) and check-out. */
class VisitorController extends Controller
{
    public function __construct(private readonly RecordScope $scope, private readonly TenantContext $context) {}

    public function index(Request $request): View
    {
        $tz = $this->context->get()->timezone;
        $day = $this->day($request->query('date'));
        $me = $this->scope->employeeFor($request->user());
        $desk = Gate::allows('visitors.manage');
        [$from, $to] = [Carbon::parse($day->toDateString(), $tz)->startOfDay()->setTimezone(config('app.timezone')), Carbon::parse($day->toDateString(), $tz)->endOfDay()->setTimezone(config('app.timezone'))];

        return view('tenant.visitors.index', [
            'visitors' => Visitor::query()->with(['host:id,display_name', 'branch:id,name'])
                ->when(! $desk, fn ($q) => $q->where(fn ($w) => $w->where('host_employee_id', $me?->id ?? 0)->orWhere('created_by_user_id', $request->user()->id)))
                ->where(fn ($q) => $q->whereBetween('expected_at', [$from, $to])->orWhere(fn ($w) => $w->where('status', 'checked_in')))
                ->orderBy('expected_at')->get(),
            'day' => $day, 'desk' => $desk, 'tz' => $tz, 'me' => $me,
            'hosts' => $desk ? Employee::query()->current()->orderBy('display_name')->pluck('display_name', 'id')->all() : [],
            'branches' => Branch::query()->orderBy('name')->pluck('name', 'id')->all(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $desk = Gate::allows('visitors.manage');
        abort_unless($desk || Gate::allows('visitors.invite'), 403);
        $me = $this->scope->employeeFor($request->user());
        $tid = $this->context->id();
        $v = $request->validate([
            'name' => ['required', 'string', 'max:150'], 'company' => ['nullable', 'string', 'max:150'], 'email' => ['nullable', 'email', 'max:190'],
            'phone' => ['nullable', 'string', 'max:32', 'regex:/^[0-9 +().-]+$/'], 'purpose' => ['required', 'string', 'max:200'],
            'expected_at' => ['required', 'date'], 'branch_id' => ['nullable', Rule::exists('branches', 'id')->where('tenant_id', $tid)],
            'host_employee_id' => ['nullable', Rule::exists('employees', 'id')->where('tenant_id', $tid)],
        ]);
        $v['host_employee_id'] = $desk ? ($v['host_employee_id'] ?? null) : ($me?->id ?? abort(403));
        $v['expected_at'] = Carbon::parse($v['expected_at'], $this->context->get()->timezone)->setTimezone(config('app.timezone'));
        $visitor = Visitor::create($v + ['created_by_user_id' => $request->user()->id]);
        if ($desk && $request->boolean('check_in_now')) {
            $this->doCheckIn($visitor, null);
        }

        return back()->with('status', __('visitors.saved'));
    }

    public function checkIn(Request $request, int $id): RedirectResponse
    {
        $v = $request->validate(['badge_number' => ['nullable', 'string', 'max:30']]);
        $this->doCheckIn(Visitor::query()->findOrFail($id), $v['badge_number'] ?? null);

        return back()->with('status', __('visitors.checked_in'));
    }

    public function checkOut(int $id): RedirectResponse
    {
        $visitor = Visitor::query()->findOrFail($id);
        if ($visitor->status !== 'checked_in') {
            throw ValidationException::withMessages(['action' => __('visitors.errors.not_in')]);
        }
        $visitor->forceFill(['status' => 'checked_out', 'checked_out_at' => now()])->save();

        return back()->with('status', __('visitors.checked_out'));
    }

    public function cancel(Request $request, int $id): RedirectResponse
    {
        $visitor = Visitor::query()->findOrFail($id);
        abort_unless(Gate::allows('visitors.manage') || $visitor->created_by_user_id === $request->user()->id, 403);
        if ($visitor->status !== 'expected') {
            throw ValidationException::withMessages(['action' => __('visitors.errors.not_expected')]);
        }
        $visitor->forceFill(['status' => 'cancelled'])->save();

        return back()->with('status', __('visitors.cancelled'));
    }

    private function doCheckIn(Visitor $visitor, ?string $badge): void
    {
        if ($visitor->status !== 'expected') {
            throw ValidationException::withMessages(['action' => __('visitors.errors.not_expected')]);
        }
        $visitor->forceFill(['status' => 'checked_in', 'checked_in_at' => now(), 'badge_number' => $badge])->save();
        $visitor->loadMissing('host.user');
        $visitor->host?->user?->notify(new InfoNotification('visitor_arrived', ['name' => $visitor->name, 'company' => $visitor->company ?: '—'], route('tenant.visitors.index')));
    }

    private function day(mixed $value): Carbon
    {
        $tz = $this->context->get()->timezone;
        if (is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            try {
                return Carbon::createFromFormat('Y-m-d', $value, $tz)->startOfDay();
            } catch (\Throwable) {
            }
        }

        return now($tz)->startOfDay();
    }
}
