<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TicketCategory extends Model
{
    use BelongsToTenant;

    protected $attributes = ['sla_hours' => 48, 'is_active' => true];

    protected $guarded = ['id', 'tenant_id'];

    protected function casts(): array
    {
        return [
            'sla_hours' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function defaultAssignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'default_assignee_user_id');
    }

    public function tickets(): HasMany
    {
        return $this->hasMany(Ticket::class);
    }
}
