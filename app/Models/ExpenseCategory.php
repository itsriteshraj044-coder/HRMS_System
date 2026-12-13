<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

class ExpenseCategory extends Model
{
    use BelongsToTenant;

    protected $attributes = ['requires_receipt' => false, 'is_active' => true];

    protected $guarded = ['id', 'tenant_id'];

    protected function casts(): array
    {
        return [
            'max_amount_minor' => 'integer',
            'requires_receipt' => 'boolean',
            'is_active' => 'boolean',
        ];
    }
}
