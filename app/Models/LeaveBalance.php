<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LeaveBalance extends Model
{
    use BelongsToTenant;

    protected $attributes = ['entitled' => 0, 'carried_forward' => 0, 'adjusted' => 0, 'used' => 0];

    protected $guarded = ['id', 'tenant_id'];

    protected function casts(): array
    {
        return ['entitled' => 'decimal:1', 'carried_forward' => 'decimal:1', 'adjusted' => 'decimal:1', 'used' => 'decimal:1', 'year' => 'integer'];
    }

    public function leaveType(): BelongsTo
    {
        return $this->belongsTo(LeaveType::class);
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    /** Total credited for the year (string decimal). */
    public function credited(): string
    {
        return bcadd(bcadd((string) $this->entitled, (string) $this->carried_forward, 1), (string) $this->adjusted, 1);
    }
}
