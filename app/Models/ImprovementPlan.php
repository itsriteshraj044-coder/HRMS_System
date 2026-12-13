<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ImprovementPlan extends Model
{
    use BelongsToTenant;

    public const STATUSES = ['draft', 'active', 'extended', 'succeeded', 'not_met', 'cancelled'];

    protected $attributes = ['status' => 'draft', 'shared_with_employee' => false];

    protected $guarded = ['id', 'tenant_id'];

    protected function casts(): array
    {
        return [
            'start_date' => 'date',
            'end_date' => 'date',
            'shared_with_employee' => 'boolean',
            'employee_acknowledged_at' => 'datetime',
        ];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'owner_employee_id');
    }

    public function objectives(): HasMany
    {
        return $this->hasMany(ImprovementPlanObjective::class);
    }

    public function checkins(): HasMany
    {
        return $this->hasMany(ImprovementPlanCheckin::class);
    }

    public function isOpen(): bool
    {
        return in_array($this->status, ['draft', 'active', 'extended'], true);
    }
}
