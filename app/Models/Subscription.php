<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Subscription extends Model
{
    use BelongsToTenant;

    public const TRIALING = 'trialing';

    public const ACTIVE = 'active';

    public const PAST_DUE = 'past_due';

    public const GRACE = 'grace';

    public const EXPIRED = 'expired';

    public const CANCELLED = 'cancelled';

    public const REPLACED = 'replaced';

    /** Statuses in which the workspace keeps full access. */
    public const IN_GOOD_STANDING = [self::TRIALING, self::ACTIVE, self::PAST_DUE, self::GRACE];

    protected $attributes = ['auto_renew' => true, 'cancel_at_period_end' => false, 'quantity' => 0, 'per_employee_minor' => 0, 'included_employees' => 0];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'price_minor' => 'integer',
            'per_employee_minor' => 'integer',
            'included_employees' => 'integer',
            'quantity' => 'integer',
            'module_keys' => 'array',
            'reminders_sent' => 'array',
            'auto_renew' => 'boolean',
            'cancel_at_period_end' => 'boolean',
            'trial_ends_at' => 'datetime',
            'current_period_start' => 'datetime',
            'current_period_end' => 'datetime',
            'grace_ends_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'expired_at' => 'datetime',
            'ended_at' => 'datetime',
        ];
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    public function scheduledPlan(): BelongsTo
    {
        return $this->belongsTo(Plan::class, 'scheduled_plan_id');
    }

    public function coupon(): BelongsTo
    {
        return $this->belongsTo(Coupon::class);
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    public function scopeCurrent(Builder $q): Builder
    {
        return $q->whereNull('ended_at');
    }

    public function isInGoodStanding(): bool
    {
        return in_array($this->status, self::IN_GOOD_STANDING, true);
    }
}
