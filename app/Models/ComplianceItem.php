<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ComplianceItem extends Model
{
    use BelongsToTenant;

    public const CATEGORIES = ['statutory_filing', 'licence', 'audit', 'policy_review', 'training', 'other'];

    public const FREQUENCIES = ['once', 'monthly', 'quarterly', 'half_yearly', 'yearly'];

    protected $attributes = ['frequency' => 'once', 'remind_days_before' => 7, 'is_active' => true];

    protected $guarded = ['id', 'tenant_id'];

    protected function casts(): array
    {
        return [
            'due_on' => 'date',
            'last_completed_on' => 'date',
            'remind_days_before' => 'integer',
            'is_active' => 'boolean',
            'reminded_at' => 'datetime',
        ];
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_user_id');
    }

    public function logs(): HasMany
    {
        return $this->hasMany(ComplianceLog::class);
    }

    public function state(): string
    {
        if (! $this->is_active) {
            return 'inactive';
        }
        if ($this->due_on->copy()->endOfDay()->isPast()) {
            return 'overdue';
        }

        return $this->due_on->lte(today()->addDays($this->remind_days_before)) ? 'due_soon' : 'upcoming';
    }
}
