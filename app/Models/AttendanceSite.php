<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AttendanceSite extends Model
{
    use BelongsToTenant;

    protected $attributes = ['is_active' => true, 'qr_enabled' => false];

    protected $guarded = ['id', 'tenant_id'];

    protected function casts(): array
    {
        return [
            'latitude' => 'float',
            'longitude' => 'float',
            'radius_m' => 'integer',
            'ip_ranges' => 'array',
            'qr_secret' => 'encrypted',
            'qr_enabled' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    protected $hidden = ['qr_secret'];

    public function hasGeofence(): bool
    {
        return $this->latitude !== null && $this->longitude !== null && $this->radius_m;
    }
}
