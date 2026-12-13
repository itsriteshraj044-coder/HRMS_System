<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

class TenantBranding extends Model
{
    use BelongsToTenant;

    protected $table = 'tenant_branding';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'social_links' => 'array',
            'terminology' => 'array',
            'module_labels' => 'array',
            'tenant_editable_fields' => 'array',
            'show_powered_by' => 'boolean',
        ];
    }
}
