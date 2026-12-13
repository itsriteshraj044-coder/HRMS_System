<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Asset extends Model
{
    use BelongsToTenant, HasUlids;

    public const STATUSES = ['available', 'assigned', 'maintenance', 'retired', 'lost'];

    public const CONDITIONS = ['new', 'good', 'fair', 'poor', 'damaged'];

    protected $attributes = ['status' => 'available', 'condition' => 'good'];

    protected $guarded = ['id', 'public_id', 'tenant_id'];

    protected function casts(): array
    {
        return [
            'purchased_on' => 'date',
            'warranty_until' => 'date',
            'cost_minor' => 'integer',
        ];
    }

    public function uniqueIds(): array
    {
        return ['public_id'];
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(AssetAssignment::class);
    }

    public function currentAssignment(): HasOne
    {
        return $this->hasOne(AssetAssignment::class)->ofMany(['id' => 'max'], fn ($q) => $q->whereNull('returned_on'));
    }

    public function scopeAvailable($query)
    {
        return $query->where('status', 'available');
    }
}
