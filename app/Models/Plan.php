<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Global subscription plan catalogue (platform-owned, not tenant-scoped). */
class Plan extends Model
{
    public const MODELS = ['fixed', 'per_employee', 'module_based', 'custom', 'lifetime'];

    public const INTERVALS = ['monthly', 'quarterly', 'yearly', 'lifetime'];

    public const FEATURES = ['api_access', 'custom_domain', 'white_label', 'data_export', 'priority_support'];

    public const LIMITS = ['max_employees', 'max_admins', 'max_branches', 'storage_limit_mb'];

    protected $attributes = ['is_active' => true, 'is_public' => true, 'grace_days' => 7, 'trial_days' => 0, 'price_minor' => 0, 'per_employee_minor' => 0, 'included_employees' => 0, 'setup_fee_minor' => 0, 'sort_order' => 0];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'modules' => 'array',
            'module_prices' => 'array',
            'features' => 'array',
            'is_public' => 'boolean',
            'is_active' => 'boolean',
            'price_minor' => 'integer',
            'per_employee_minor' => 'integer',
            'setup_fee_minor' => 'integer',
            'included_employees' => 'integer',
            'trial_days' => 'integer',
            'grace_days' => 'integer',
            'max_employees' => 'integer',
            'max_admins' => 'integer',
            'max_branches' => 'integer',
            'storage_limit_mb' => 'integer',
        ];
    }

    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class);
    }

    public function hasFeature(string $feature): bool
    {
        return (bool) ($this->features[$feature] ?? false);
    }

    public function isLifetime(): bool
    {
        return $this->billing_interval === 'lifetime' || $this->billing_model === 'lifetime';
    }

    /** Months per billing period (0 = lifetime). */
    public function intervalMonths(): int
    {
        return match ($this->billing_interval) {
            'monthly' => 1,
            'quarterly' => 3,
            'yearly' => 12,
            default => 0,
        };
    }
}
