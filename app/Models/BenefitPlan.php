<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BenefitPlan extends Model
{
    use BelongsToTenant;

    public const CATEGORIES = ['health', 'life', 'meal', 'transport', 'wellness', 'retirement', 'other'];

    protected $attributes = ['employee_contribution_minor' => 0, 'employer_contribution_minor' => 0, 'self_enroll' => true, 'is_active' => true];

    protected $guarded = ['id', 'tenant_id'];

    protected function casts(): array
    {
        return [
            'employee_contribution_minor' => 'integer',
            'employer_contribution_minor' => 'integer',
            'self_enroll' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function enrollments(): HasMany
    {
        return $this->hasMany(BenefitEnrollment::class);
    }
}
