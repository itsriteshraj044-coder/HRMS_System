<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WorkflowStep extends Model
{
    use BelongsToTenant;

    public const APPROVER_TYPES = ['manager', 'department_head', 'role', 'user'];

    public const OPERATORS = ['gt', 'gte', 'lt', 'lte', 'eq', 'neq'];

    protected $guarded = ['id', 'tenant_id'];

    protected function casts(): array
    {
        return [
            'position' => 'integer',
            'condition' => 'array',
            'escalate_after_hours' => 'integer',
        ];
    }

    public function workflow(): BelongsTo
    {
        return $this->belongsTo(Workflow::class);
    }

    public function approverUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approver_user_id');
    }
}
