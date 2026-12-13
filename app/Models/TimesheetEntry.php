<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TimesheetEntry extends Model
{
    use BelongsToTenant;

    protected $attributes = ['is_billable' => false];

    protected $guarded = ['id', 'tenant_id'];

    protected function casts(): array
    {
        return [
            'work_date' => 'date',
            'minutes' => 'integer',
            'is_billable' => 'boolean',
        ];
    }

    public function timesheet(): BelongsTo
    {
        return $this->belongsTo(Timesheet::class);
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }
}
