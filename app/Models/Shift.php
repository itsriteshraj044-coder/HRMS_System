<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

class Shift extends Model
{
    use BelongsToTenant;

    protected $attributes = [
        'crosses_midnight' => false, 'break_minutes' => 0, 'grace_minutes' => 0, 'full_day_minutes' => 480,
        'half_day_minutes' => 240, 'flexible' => false, 'overtime_enabled' => false, 'is_default' => false, 'is_active' => true,
        'weekly_off' => '[6,7]',
    ];

    protected $guarded = ['id', 'tenant_id'];

    protected function casts(): array
    {
        return [
            'crosses_midnight' => 'boolean', 'flexible' => 'boolean', 'overtime_enabled' => 'boolean',
            'is_default' => 'boolean', 'is_active' => 'boolean', 'weekly_off' => 'array',
            'break_minutes' => 'integer', 'grace_minutes' => 'integer', 'full_day_minutes' => 'integer', 'half_day_minutes' => 'integer',
        ];
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(ShiftAssignment::class);
    }

    public function isWeeklyOff(Carbon $date): bool
    {
        return in_array($date->isoWeekday(), array_map('intval', $this->weekly_off ?? []), true);
    }

    /** Scheduled start/end instants for a work date in the given time zone. */
    public function window(Carbon $workDate, string $tz): array
    {
        $start = Carbon::parse($workDate->toDateString().' '.$this->start_time, $tz);
        $end = Carbon::parse($workDate->toDateString().' '.$this->end_time, $tz);
        if ($this->crosses_midnight || $end->lessThanOrEqualTo($start)) {
            $end->addDay();
        }

        return [$start, $end];
    }

    public function label(): string
    {
        return $this->name.' ('.substr($this->start_time, 0, 5).'–'.substr($this->end_time, 0, 5).')';
    }
}
