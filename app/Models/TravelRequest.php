<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TravelRequest extends Model
{
    use BelongsToTenant, HasUlids;

    public const MODES = ['flight', 'train', 'bus', 'car', 'other'];

    protected $attributes = ['status' => 'submitted', 'needs_accommodation' => false, 'estimated_cost_minor' => 0, 'advance_minor' => 0];

    protected $guarded = ['id', 'public_id', 'tenant_id'];

    protected function casts(): array
    {
        return [
            'depart_on' => 'date',
            'return_on' => 'date',
            'needs_accommodation' => 'boolean',
            'estimated_cost_minor' => 'integer',
            'advance_minor' => 'integer',
            'actual_cost_minor' => 'integer',
            'decided_at' => 'datetime',
            'advance_paid_at' => 'datetime',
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

    public function decidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by_user_id');
    }
}
