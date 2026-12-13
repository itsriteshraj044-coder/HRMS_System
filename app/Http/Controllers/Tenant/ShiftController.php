<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Shift;
use App\Models\ShiftAssignment;
use App\Services\Audit\AuditLogger;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ShiftController extends Controller
{
    public function __construct(private readonly TenantContext $context, private readonly AuditLogger $audit) {}

    public function index(): View
    {
        return view('tenant.shifts.index', [
            'shifts' => Shift::query()->withCount(['assignments as active_assignments_count' => fn ($q) => $q->where(fn ($w) => $w->whereNull('effective_to')->orWhereDate('effective_to', '>=', today()))])->orderByDesc('is_default')->orderBy('name')->get(),
            'employees' => Employee::query()->current()->orderBy('display_name')->get(['id', 'display_name', 'employee_code', 'department_id']),
            'departments' => Department::query()->orderBy('name')->pluck('name', 'id'),
            'recent' => ShiftAssignment::query()->with(['employee:id,display_name', 'shift:id,name'])->latest('id')->limit(15)->get(),
        ]);
    }

    public function create(): View
    {
        return view('tenant.shifts.form', ['shift' => new Shift(['start_time' => '09:00', 'end_time' => '18:00', 'break_minutes' => 60, 'weekly_off' => [6, 7]])]);
    }

    public function store(Request $request): RedirectResponse
    {
        $shift = new Shift($this->validated($request, null));
        $this->saveDefault($shift);
        $this->audit->log('shift.created', $shift, new: $shift->only(['name', 'start_time', 'end_time']));

        return redirect()->route('tenant.shifts.index')->with('status', __('shifts.saved'));
    }

    public function edit(int $id): View
    {
        return view('tenant.shifts.form', ['shift' => Shift::query()->findOrFail($id)]);
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        $shift = Shift::query()->findOrFail($id);
        $shift->fill($this->validated($request, $shift));
        $this->saveDefault($shift);
        $this->audit->log('shift.updated', $shift, new: $shift->only(['name', 'start_time', 'end_time']));

        return redirect()->route('tenant.shifts.index')->with('status', __('shifts.saved'));
    }

    public function destroy(int $id): RedirectResponse
    {
        $shift = Shift::query()->findOrFail($id);
        if ($shift->assignments()->exists() || \App\Models\AttendanceRecord::query()->where('shift_id', $shift->id)->exists()) {
            throw ValidationException::withMessages(['record' => __('shifts.in_use')]);
        }
        $this->audit->log('shift.deleted', $shift, old: ['name' => $shift->name]);
        $shift->delete();

        return redirect()->route('tenant.shifts.index')->with('status', __('shifts.deleted'));
    }

    /** Assign a shift to employees (or a whole department) from a date; closes their previous assignment. */
    public function assign(Request $request): RedirectResponse
    {
        $tid = $this->context->id();
        $v = $request->validate([
            'shift_id' => ['required', Rule::exists('shifts', 'id')->where('tenant_id', $tid)->where('is_active', true)],
            'effective_from' => ['required', 'date'],
            'effective_to' => ['nullable', 'date', 'after_or_equal:effective_from'],
            'employee_ids' => ['nullable', 'array', 'required_without:department_id'],
            'employee_ids.*' => [Rule::exists('employees', 'id')->where('tenant_id', $tid)],
            'department_id' => ['nullable', Rule::exists('departments', 'id')->where('tenant_id', $tid)],
        ]);
        $ids = ! empty($v['department_id'])
            ? Employee::query()->current()->where('department_id', $v['department_id'])->pluck('id')->all()
            : $v['employee_ids'];
        $from = Carbon::parse($v['effective_from']);

        DB::transaction(function () use ($ids, $v, $from) {
            foreach ($ids as $id) {
                ShiftAssignment::query()->where('employee_id', $id)->whereDate('effective_from', '>=', $from)->delete();
                ShiftAssignment::query()->where('employee_id', $id)->whereDate('effective_from', '<', $from)
                    ->where(fn ($q) => $q->whereNull('effective_to')->orWhereDate('effective_to', '>=', $from))
                    ->update(['effective_to' => $from->copy()->subDay()->toDateString(), 'updated_at' => now()]);
                ShiftAssignment::create(['employee_id' => $id, 'shift_id' => $v['shift_id'], 'effective_from' => $from->toDateString(), 'effective_to' => $v['effective_to'] ?? null]);
            }
        });
        $this->audit->log('shift.assigned', null, new: ['shift_id' => (int) $v['shift_id'], 'employees' => count($ids), 'from' => $from->toDateString()]);

        return back()->with('status', __('shifts.assigned', ['count' => count($ids)]));
    }

    private function saveDefault(Shift $shift): void
    {
        DB::transaction(function () use ($shift) {
            if ($shift->is_default) {
                Shift::query()->whereKeyNot($shift->id ?? 0)->update(['is_default' => false]);
            }
            $shift->save();
        });
    }

    private function validated(Request $request, ?Shift $shift): array
    {
        $v = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'code' => ['required', 'string', 'max:32', 'regex:/^[A-Za-z0-9_.-]+$/', Rule::unique('shifts', 'code')->where('tenant_id', $this->context->id())->ignore($shift?->id)],
            'start_time' => ['required', 'date_format:H:i'],
            'end_time' => ['required', 'date_format:H:i', 'different:start_time'],
            'break_minutes' => ['nullable', 'integer', 'min:0', 'max:240'],
            'grace_minutes' => ['nullable', 'integer', 'min:0', 'max:180'],
            'full_day_minutes' => ['required', 'integer', 'min:60', 'max:1440'],
            'half_day_minutes' => ['required', 'integer', 'min:30', 'lte:full_day_minutes'],
            'flexible' => ['nullable', 'boolean'],
            'core_start' => ['nullable', 'date_format:H:i', 'required_with:core_end'],
            'core_end' => ['nullable', 'date_format:H:i', 'after:core_start'],
            'weekly_off' => ['nullable', 'array'],
            'weekly_off.*' => ['integer', 'between:1,7'],
            'overtime_enabled' => ['nullable', 'boolean'],
            'is_default' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
        ]);
        $crosses = $v['end_time'] <= $v['start_time'];

        return [
            'name' => $v['name'], 'code' => strtoupper($v['code']),
            'start_time' => $v['start_time'], 'end_time' => $v['end_time'], 'crosses_midnight' => $crosses,
            'break_minutes' => (int) ($v['break_minutes'] ?? 0), 'grace_minutes' => (int) ($v['grace_minutes'] ?? 0),
            'full_day_minutes' => (int) $v['full_day_minutes'], 'half_day_minutes' => (int) $v['half_day_minutes'],
            'flexible' => $request->boolean('flexible'), 'core_start' => $v['core_start'] ?? null, 'core_end' => $v['core_end'] ?? null,
            'weekly_off' => array_values(array_unique(array_map('intval', $v['weekly_off'] ?? []))),
            'overtime_enabled' => $request->boolean('overtime_enabled'),
            'is_default' => $request->boolean('is_default'), 'is_active' => $request->boolean('is_active'),
        ];
    }
}
