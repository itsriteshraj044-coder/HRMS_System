<?php

namespace App\Services\Time;

use App\Models\Employee;
use App\Models\Holiday;
use App\Models\HolidayCalendar;
use App\Models\Shift;
use App\Models\ShiftAssignment;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Who works when: time zone, shift, weekly offs and holidays per employee.
 * Results are memoised per request.
 */
class WorkCalendar
{
    private array $shiftCache = [];

    private array $holidayCache = [];

    private ?Shift $defaultShift = null;

    private bool $defaultLoaded = false;

    public function __construct(private readonly TenantContext $context) {}

    /** Branch time zone, else the company's. */
    public function timezone(Employee $employee): string
    {
        return $employee->branch?->timezone ?: ($this->context->get()?->timezone ?: config('app.timezone'));
    }

    public function today(Employee $employee): Carbon
    {
        return now($this->timezone($employee))->startOfDay();
    }

    public function shiftFor(Employee $employee, Carbon $date): ?Shift
    {
        $key = $employee->id.':'.$date->toDateString();
        if (array_key_exists($key, $this->shiftCache)) {
            return $this->shiftCache[$key];
        }
        $assignment = ShiftAssignment::query()->with('shift')
            ->where('employee_id', $employee->id)
            ->whereDate('effective_from', '<=', $date->toDateString())
            ->where(fn ($q) => $q->whereNull('effective_to')->orWhereDate('effective_to', '>=', $date->toDateString()))
            ->orderByDesc('effective_from')->first();

        return $this->shiftCache[$key] = $assignment?->shift ?? $this->defaultShift();
    }

    public function defaultShift(): ?Shift
    {
        if (! $this->defaultLoaded) {
            $this->defaultShift = Shift::query()->where('is_active', true)->orderByDesc('is_default')->orderBy('id')->first();
            $this->defaultLoaded = true;
        }

        return $this->defaultShift;
    }

    public function isWeeklyOff(Employee $employee, Carbon $date): bool
    {
        $shift = $this->shiftFor($employee, $date);

        return $shift ? $shift->isWeeklyOff($date) : $date->isWeekend();
    }

    /** Mandatory (non-optional) holiday on a date for the employee's calendar. */
    public function holidayOn(Employee $employee, Carbon $date): ?Holiday
    {
        return $this->holidays($employee, $date->copy()->startOfYear(), $date->copy()->endOfYear())->get($date->toDateString());
    }

    /** @return Collection<string,Holiday> keyed by Y-m-d, mandatory holidays only */
    public function holidays(Employee $employee, Carbon $from, Carbon $to): Collection
    {
        $calendarId = $this->calendarId($employee);
        if ($calendarId === null) {
            return collect();
        }
        $key = $calendarId.':'.$from->toDateString().':'.$to->toDateString();

        return $this->holidayCache[$key] ??= Holiday::query()->where('holiday_calendar_id', $calendarId)->where('is_optional', false)
            ->whereBetween('date', [$from->toDateString(), $to->toDateString()])->get()->keyBy(fn ($h) => $h->date->toDateString());
    }

    public function calendarId(Employee $employee): ?int
    {
        if ($employee->branch_id) {
            $id = HolidayCalendar::query()->where('branch_id', $employee->branch_id)->value('id');
            if ($id) {
                return (int) $id;
            }
        }
        $id = HolidayCalendar::query()->orderByDesc('is_default')->orderBy('id')->value('id');

        return $id ? (int) $id : null;
    }

    /**
     * Working dates in [from, to] (no weekly offs, no mandatory holidays).
     *
     * @return list<string>
     */
    public function workingDates(Employee $employee, Carbon $from, Carbon $to): array
    {
        $holidays = $this->holidays($employee, $from, $to);
        $out = [];
        for ($d = $from->copy(); $d->lessThanOrEqualTo($to); $d->addDay()) {
            if (! $this->isWeeklyOff($employee, $d) && ! $holidays->has($d->toDateString())) {
                $out[] = $d->toDateString();
            }
        }

        return $out;
    }

    public function flush(): void
    {
        $this->shiftCache = $this->holidayCache = [];
        $this->defaultLoaded = false;
        $this->defaultShift = null;
    }
}
