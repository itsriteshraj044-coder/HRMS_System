<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CustomField extends Model
{
    use BelongsToTenant;

    public const TYPES = ['text', 'textarea', 'number', 'date', 'select', 'checkbox'];

    public const ENTITIES = ['employee'];

    protected $attributes = ['entity' => 'employee', 'is_required' => false, 'visible_to_employee' => true, 'sort_order' => 0, 'is_active' => true];

    protected $guarded = ['id', 'tenant_id'];

    protected function casts(): array
    {
        return [
            'options' => 'array',
            'is_required' => 'boolean',
            'visible_to_employee' => 'boolean',
            'sort_order' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function values(): HasMany
    {
        return $this->hasMany(CustomFieldValue::class);
    }
}
