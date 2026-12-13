<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Successor extends Model
{
    use BelongsToTenant;

    public const READINESS = ['ready_now', 'one_two_years', 'three_plus_years'];

    protected $guarded = ['id', 'tenant_id'];

    public function plan(): BelongsTo
    {
        return $this->belongsTo(SuccessionPlan::class, 'succession_plan_id');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }
}
