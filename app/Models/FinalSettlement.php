<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FinalSettlement extends Model
{
    use BelongsToTenant;

    protected $attributes = ['status' => 'draft'];

    protected $guarded = ['id', 'tenant_id'];

    protected function casts(): array
    {
        return [
            'last_working_day' => 'date',
            'items' => 'array',
            'net_minor' => 'integer',
            'approved_at' => 'datetime',
            'paid_at' => 'datetime',
        ];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }
}
