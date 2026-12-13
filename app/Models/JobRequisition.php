<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class JobRequisition extends Model
{
    use BelongsToTenant;

    protected $attributes = ['status' => 'pending', 'openings' => 1, 'employment_type' => 'full_time'];

    protected $guarded = ['id', 'tenant_id'];

    protected function casts(): array
    {
        return [
            'openings' => 'integer',
            'decided_at' => 'datetime',
        ];
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function designation(): BelongsTo
    {
        return $this->belongsTo(Designation::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function requestedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by_user_id');
    }
}
