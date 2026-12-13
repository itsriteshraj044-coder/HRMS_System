<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ChecklistTemplate extends Model
{
    use BelongsToTenant;

    public const TYPES = ['onboarding', 'offboarding'];

    public const ASSIGNEES = ['hr', 'manager', 'employee', 'it', 'finance'];

    protected $attributes = ['is_default' => false];

    protected $guarded = ['id', 'tenant_id'];

    protected function casts(): array
    {
        return [
            'is_default' => 'boolean',
        ];
    }

    public function items(): HasMany
    {
        return $this->hasMany(ChecklistTemplateItem::class, 'checklist_template_id');
    }
}
