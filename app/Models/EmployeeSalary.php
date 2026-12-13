<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Effective-dated salary revision with a component snapshot. */
class EmployeeSalary extends Model
{
    use BelongsToTenant;

    protected $guarded = ['id', 'tenant_id'];

    protected function casts(): array
    {
        return [
            'effective_from' => 'date',
            'components' => 'array',
            'annual_ctc_minor' => 'integer',
        ];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    /** Monthly amount by component type. */
    public function monthlyTotal(string $type): int
    {
        return (int) collect($this->components)->where('type', $type)->sum('monthly_minor');
    }
}
