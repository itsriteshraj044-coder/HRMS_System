<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

/** Earning, deduction or employer contribution used in salary structures. */
class SalaryComponent extends Model
{
    use BelongsToTenant;

    public const TYPES = ['earning', 'deduction', 'employer_contribution'];

    public const CALCULATIONS = ['fixed', 'percent_of_basic', 'percent_of_gross'];

    protected $attributes = ['calculation' => 'fixed', 'percent_bp' => 0, 'is_basic' => false, 'taxable' => true, 'prorate' => true, 'is_active' => true, 'sort_order' => 0];

    protected $guarded = ['id', 'tenant_id'];

    protected function casts(): array
    {
        return [
            'percent_bp' => 'integer',
            'is_basic' => 'boolean',
            'taxable' => 'boolean',
            'prorate' => 'boolean',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }
}
