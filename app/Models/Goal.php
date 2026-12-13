<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Goal extends Model
{
    use BelongsToTenant;

    public const STATUSES = ['not_started', 'on_track', 'at_risk', 'behind', 'completed', 'cancelled'];

    protected $attributes = ['status' => 'not_started', 'weight' => 0, 'start_value' => 0, 'target_value' => 100, 'current_value' => 0];

    protected $guarded = ['id', 'tenant_id'];

    protected function casts(): array
    {
        return [
            'due_on' => 'date',
            'weight' => 'integer',
            'start_value' => 'decimal:2',
            'target_value' => 'decimal:2',
            'current_value' => 'decimal:2',
        ];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function cycle(): BelongsTo
    {
        return $this->belongsTo(ReviewCycle::class, 'review_cycle_id');
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(Goal::class, 'parent_goal_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(Goal::class, 'parent_goal_id');
    }

    public function checkIns(): HasMany
    {
        return $this->hasMany(GoalCheckIn::class);
    }

    /** Progress 0–100 from start → target (works for decreasing targets too). */
    public function progress(): int
    {
        $span = (float) $this->target_value - (float) $this->start_value;
        if ($span == 0.0) {
            return (float) $this->current_value >= (float) $this->target_value ? 100 : 0;
        }

        return (int) max(0, min(100, round(((float) $this->current_value - (float) $this->start_value) / $span * 100)));
    }
}
