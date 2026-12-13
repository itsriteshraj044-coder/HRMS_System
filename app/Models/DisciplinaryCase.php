<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DisciplinaryCase extends Model
{
    use BelongsToTenant, HasUlids;

    public const TYPES = ['verbal_warning', 'written_warning', 'final_warning', 'suspension', 'termination', 'other'];

    public const STATUSES = ['open', 'hearing', 'action_taken', 'closed', 'withdrawn'];

    protected $attributes = ['status' => 'open', 'shared_with_employee' => false];

    protected $guarded = ['id', 'public_id', 'tenant_id'];

    protected function casts(): array
    {
        return [
            'incident_date' => 'date',
            'hearing_at' => 'datetime',
            'shared_with_employee' => 'boolean',
            'employee_acknowledged_at' => 'datetime',
        ];
    }

    public function uniqueIds(): array
    {
        return ['public_id'];
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }
}
