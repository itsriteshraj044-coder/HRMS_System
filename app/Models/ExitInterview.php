<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ExitInterview extends Model
{
    use BelongsToTenant;

    public const REASONS = ['compensation', 'career_growth', 'manager', 'work_life_balance', 'relocation', 'culture', 'role_fit', 'personal', 'retirement', 'other'];

    protected $guarded = ['id', 'tenant_id'];

    protected function casts(): array
    {
        return [
            'conducted_on' => 'date',
            'would_rejoin' => 'boolean',
            'ratings' => 'array',
        ];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }
}
