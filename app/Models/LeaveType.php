<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class LeaveType extends Model
{
    use BelongsToTenant;

    protected $attributes = [
        'color' => '#4F46E5', 'is_paid' => true, 'accrual' => 'yearly', 'prorate_joiners' => true, 'carry_forward' => false,
        'allow_half_day' => true, 'allow_negative' => false, 'min_notice_days' => 0, 'is_active' => true,
    ];

    protected $guarded = ['id', 'tenant_id'];

    protected function casts(): array
    {
        return [
            'is_paid' => 'boolean', 'prorate_joiners' => 'boolean', 'carry_forward' => 'boolean', 'allow_half_day' => 'boolean',
            'allow_negative' => 'boolean', 'is_active' => 'boolean', 'annual_quota' => 'decimal:1', 'max_carry_forward' => 'decimal:1',
            'min_notice_days' => 'integer', 'max_consecutive_days' => 'integer',
        ];
    }

    public function isUnlimited(): bool
    {
        return $this->annual_quota === null;
    }

    public function requests(): HasMany
    {
        return $this->hasMany(LeaveRequest::class);
    }
}
