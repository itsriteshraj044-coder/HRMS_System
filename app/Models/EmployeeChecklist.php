<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class EmployeeChecklist extends Model
{
    use BelongsToTenant;

    protected $attributes = ['status' => 'in_progress'];

    protected $guarded = ['id', 'tenant_id'];

    protected function casts(): array
    {
        return [
            'reference_date' => 'date',
            'completed_at' => 'datetime',
        ];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(EmployeeChecklistTask::class, 'employee_checklist_id');
    }
}
