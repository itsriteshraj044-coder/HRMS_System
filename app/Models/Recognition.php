<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Recognition extends Model
{
    use BelongsToTenant;

    public const BADGES = ['thank_you', 'team_player', 'innovator', 'above_beyond', 'customer_hero', 'leadership'];

    protected $guarded = ['id', 'tenant_id'];

    public function from(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'from_employee_id');
    }

    public function to(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'to_employee_id');
    }
}
