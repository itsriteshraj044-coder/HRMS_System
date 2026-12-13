<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CourseAssignment extends Model
{
    use BelongsToTenant;

    protected $attributes = ['status' => 'assigned', 'progress' => 0];

    protected $guarded = ['id', 'tenant_id'];

    protected function casts(): array
    {
        return [
            'due_on' => 'date',
            'progress' => 'integer',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
            'expires_on' => 'date',
            'score' => 'integer',
        ];
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function assignedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_by_user_id');
    }

    public function isOverdue(): bool
    {
        return $this->status !== 'completed' && $this->due_on !== null && $this->due_on->copy()->endOfDay()->isPast();
    }

    public function isExpired(): bool
    {
        return $this->status === 'completed' && $this->expires_on !== null && $this->expires_on->isPast();
    }
}
