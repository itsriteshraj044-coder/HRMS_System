<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class JobOpening extends Model
{
    use BelongsToTenant, HasUlids;

    protected $attributes = ['status' => 'draft', 'is_public' => true, 'show_salary' => false, 'openings' => 1, 'employment_type' => 'full_time'];

    protected $guarded = ['id', 'public_id', 'tenant_id'];

    protected function casts(): array
    {
        return [
            'is_public' => 'boolean',
            'show_salary' => 'boolean',
            'openings' => 'integer',
            'published_at' => 'datetime',
            'closes_on' => 'date',
            'salary_min_minor' => 'integer',
            'salary_max_minor' => 'integer',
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

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function designation(): BelongsTo
    {
        return $this->belongsTo(Designation::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function applications(): HasMany
    {
        return $this->hasMany(JobApplication::class);
    }

    public function requisition(): BelongsTo
    {
        return $this->belongsTo(JobRequisition::class, 'job_requisition_id');
    }

    public function isAcceptingApplications(): bool
    {
        return $this->status === 'open' && ($this->closes_on === null || ! $this->closes_on->copy()->endOfDay()->isPast());
    }
}
