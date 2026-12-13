<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TaxRate extends Model
{
    protected $attributes = ['is_active' => true, 'is_inclusive' => false, 'is_default' => false];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['rate_bp' => 'integer', 'is_inclusive' => 'boolean', 'is_default' => 'boolean', 'is_active' => 'boolean'];
    }

    public function percent(): string
    {
        return rtrim(rtrim(bcdiv((string) $this->rate_bp, '100', 2), '0'), '.');
    }

    /** Best active rate for a country, falling back to the default rate. */
    public static function forCountry(?string $country): ?self
    {
        return static::query()->where('is_active', true)
            ->where(fn ($q) => $q->where('country_code', $country)->orWhere('is_default', true))
            ->orderByRaw('CASE WHEN country_code = ? THEN 0 ELSE 1 END', [$country])
            ->first();
    }
}
