<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ImprovementPlanObjective extends Model
{
    use BelongsToTenant;

    protected $attributes = ['status' => 'open'];

    protected $guarded = ['id', 'tenant_id'];

    protected function casts(): array
    {
        return [
            'due_date' => 'date',
        ];
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(ImprovementPlan::class, 'improvement_plan_id');
    }
}
