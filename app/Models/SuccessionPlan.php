<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SuccessionPlan extends Model
{
    use BelongsToTenant;

    protected $attributes = ['risk_of_loss' => 'medium', 'impact' => 'high'];

    protected $guarded = ['id', 'tenant_id'];

    public function designation(): BelongsTo
    {
        return $this->belongsTo(Designation::class);
    }

    public function incumbent(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'incumbent_employee_id');
    }

    public function successors(): HasMany
    {
        return $this->hasMany(Successor::class);
    }
}
