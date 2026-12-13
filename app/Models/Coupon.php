<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Coupon extends Model
{
    protected $attributes = ['is_active' => true, 'redeemed_count' => 0];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'value' => 'integer',
            'max_redemptions' => 'integer',
            'redeemed_count' => 'integer',
            'valid_from' => 'datetime',
            'valid_until' => 'datetime',
            'plan_keys' => 'array',
            'is_active' => 'boolean',
        ];
    }

    public function setCodeAttribute(string $value): void
    {
        $this->attributes['code'] = strtoupper(trim($value));
    }

    /** Null when usable, otherwise a translation key explaining why not. */
    public function unusableReason(?Plan $plan, string $currency): ?string
    {
        return match (true) {
            ! $this->is_active => 'billing.coupon.inactive',
            $this->valid_from !== null && $this->valid_from->isFuture() => 'billing.coupon.not_started',
            $this->valid_until !== null && $this->valid_until->isPast() => 'billing.coupon.expired',
            $this->max_redemptions !== null && $this->redeemed_count >= $this->max_redemptions => 'billing.coupon.exhausted',
            $this->type === 'fixed' && $this->currency !== $currency => 'billing.coupon.currency_mismatch',
            $plan !== null && ! empty($this->plan_keys) && ! in_array($plan->key, $this->plan_keys, true) => 'billing.coupon.plan',
            default => null,
        };
    }
}
