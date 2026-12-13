<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

class PayrollRulePack extends Model
{
    use BelongsToTenant;

    public const STATUSES = ['draft', 'active', 'retired'];

    protected $attributes = ['status' => 'draft'];

    protected $guarded = ['id', 'tenant_id'];

    protected function casts(): array
    {
        return ['effective_from' => 'date', 'rules' => 'array'];
    }
}
