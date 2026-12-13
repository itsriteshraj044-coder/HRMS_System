<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AttendanceRecord extends Model
{
    use BelongsToTenant;

    public const STATUSES = ['present', 'half_day', 'absent', 'on_leave', 'holiday', 'weekly_off', 'incomplete'];

    protected $attributes = ['status' => 'incomplete', 'source' => 'web', 'worked_minutes' => 0, 'late_minutes' => 0, 'early_exit_minutes' => 0, 'overtime_minutes' => 0];

    protected $guarded = ['id', 'tenant_id'];

    protected function casts(): array
    {
        return [
            'work_date' => 'date', 'check_in_at' => 'datetime', 'check_out_at' => 'datetime',
            'worked_minutes' => 'integer', 'late_minutes' => 'integer', 'early_exit_minutes' => 'integer', 'overtime_minutes' => 'integer',
        ];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function shift(): BelongsTo
    {
        return $this->belongsTo(Shift::class);
    }
}
