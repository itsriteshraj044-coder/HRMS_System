<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Resignation extends Model
{
    use BelongsToTenant;

    protected $attributes = ['status' => 'pending'];

    protected $guarded = ['id', 'tenant_id'];

    protected function casts(): array
    {
        return [
            'submitted_on' => 'date',
            'requested_last_day' => 'date',
            'approved_last_day' => 'date',
            'decided_at' => 'datetime',
        ];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }
}
