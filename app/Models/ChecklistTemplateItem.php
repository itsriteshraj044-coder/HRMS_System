<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

class ChecklistTemplateItem extends Model
{
    use BelongsToTenant;

    protected $attributes = ['assignee' => 'hr', 'due_offset_days' => 0, 'sort_order' => 0];

    protected $guarded = ['id', 'tenant_id'];

    protected function casts(): array
    {
        return [
            'due_offset_days' => 'integer',
            'sort_order' => 'integer',
        ];
    }
}
