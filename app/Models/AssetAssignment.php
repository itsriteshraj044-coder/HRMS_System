<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AssetAssignment extends Model
{
    use BelongsToTenant;

    protected $attributes = ['acknowledged' => false];

    protected $guarded = ['id', 'tenant_id'];

    protected function casts(): array
    {
        return [
            'assigned_on' => 'date',
            'expected_return_on' => 'date',
            'returned_on' => 'date',
            'acknowledged' => 'boolean',
        ];
    }

    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class);
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function assignedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_by_user_id');
    }
}
