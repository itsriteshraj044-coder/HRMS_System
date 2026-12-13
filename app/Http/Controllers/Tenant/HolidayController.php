<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\Holiday;
use App\Models\HolidayCalendar;
use App\Services\Audit\AuditLogger;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class HolidayController extends Controller
{
    public function __construct(private readonly TenantContext $context, private readonly AuditLogger $audit) {}

    public function index(Request $request): View
    {
        $calendars = HolidayCalendar::query()->with('branch:id,name')->orderByDesc('is_default')->orderBy('name')->get();
        $calendar = $calendars->firstWhere('id', (int) $request->query('calendar')) ?? $calendars->first();
        $year = (int) ($request->query('year') ?: now()->year);
        $year = max(2000, min(2100, $year));

        return view('tenant.holidays.index', [
            'calendars' => $calendars,
            'calendar' => $calendar,
            'year' => $year,
            'holidays' => $calendar ? $calendar->holidays()->whereYear('date', $year)->get() : collect(),
            'branches' => Branch::query()->orderBy('name')->pluck('name', 'id'),
        ]);
    }

    public function storeCalendar(Request $request): RedirectResponse
    {
        $tid = $this->context->id();
        $v = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'country_code' => ['nullable', 'string', 'size:2', 'alpha'],
            'branch_id' => ['nullable', Rule::exists('branches', 'id')->where('tenant_id', $tid), Rule::unique('holiday_calendars', 'branch_id')->where('tenant_id', $tid)],
            'is_default' => ['nullable', 'boolean'],
            'copy_from' => ['nullable', Rule::exists('holiday_calendars', 'id')->where('tenant_id', $tid)],
        ]);
        $calendar = DB::transaction(function () use ($v, $request) {
            if ($request->boolean('is_default') || ! HolidayCalendar::query()->exists()) {
                HolidayCalendar::query()->update(['is_default' => false]);
                $v['is_default'] = true;
            }
            $cal = HolidayCalendar::create([
                'name' => $v['name'], 'country_code' => isset($v['country_code']) ? strtoupper($v['country_code']) : null,
                'branch_id' => $v['branch_id'] ?? null, 'is_default' => (bool) ($v['is_default'] ?? false),
            ]);
            if (! empty($v['copy_from'])) {
                foreach (Holiday::query()->where('holiday_calendar_id', $v['copy_from'])->get() as $h) {
                    Holiday::create(['holiday_calendar_id' => $cal->id, 'date' => $h->date->toDateString(), 'name' => $h->name, 'is_optional' => $h->is_optional]);
                }
            }

            return $cal;
        });
        $this->audit->log('holiday_calendar.created', $calendar, new: ['name' => $calendar->name]);

        return redirect()->route('tenant.holidays.index', ['calendar' => $calendar->id])->with('status', __('holidays.calendar_saved'));
    }

    public function destroyCalendar(int $id): RedirectResponse
    {
        $cal = HolidayCalendar::query()->findOrFail($id);
        if ($cal->is_default && HolidayCalendar::query()->count() > 1) {
            throw ValidationException::withMessages(['record' => __('holidays.default_delete')]);
        }
        $this->audit->log('holiday_calendar.deleted', $cal, old: ['name' => $cal->name]);
        $cal->delete();

        return redirect()->route('tenant.holidays.index')->with('status', __('holidays.calendar_deleted'));
    }

    public function store(Request $request, int $calendarId): RedirectResponse
    {
        $cal = HolidayCalendar::query()->findOrFail($calendarId);
        $v = $request->validate([
            'date' => ['required', 'date', Rule::unique('holidays', 'date')->where('holiday_calendar_id', $cal->id)],
            'name' => ['required', 'string', 'max:120'],
            'is_optional' => ['nullable', 'boolean'],
        ]);
        // Normalise to the date-only format used by every other write.
        if (Holiday::query()->where('holiday_calendar_id', $cal->id)->whereDate('date', $v['date'])->exists()) {
            throw ValidationException::withMessages(['date' => __('validation.unique', ['attribute' => 'date'])]);
        }
        $holiday = Holiday::create(['holiday_calendar_id' => $cal->id, 'date' => Carbon::parse($v['date'])->toDateString(), 'name' => $v['name'], 'is_optional' => $request->boolean('is_optional')]);
        $this->audit->log('holiday.created', $holiday, new: ['date' => $v['date'], 'name' => $v['name']]);

        return back()->with('status', __('holidays.saved'));
    }

    public function destroy(int $calendarId, int $id): RedirectResponse
    {
        $holiday = Holiday::query()->where('holiday_calendar_id', $calendarId)->findOrFail($id);
        $this->audit->log('holiday.deleted', $holiday, old: ['date' => $holiday->date->toDateString(), 'name' => $holiday->name]);
        $holiday->delete();

        return back()->with('status', __('holidays.deleted'));
    }
}
