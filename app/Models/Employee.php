<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Employee extends Model
{
    use BelongsToTenant, HasUlids;

    public const EMPLOYMENT_TYPES = ['full_time', 'part_time', 'contract', 'intern', 'consultant', 'temporary'];

    public const STATUSES = ['probation', 'active', 'notice', 'inactive', 'resigned', 'terminated', 'retired'];

    /** Statuses that count as current headcount (and towards the employee limit). */
    public const CURRENT = ['probation', 'active', 'notice'];

    public const EXITED = ['resigned', 'terminated', 'retired'];

    public const GENDERS = ['female', 'male', 'non_binary', 'other', 'undisclosed'];

    public const MARITAL = ['single', 'married', 'divorced', 'widowed', 'separated', 'undisclosed'];

    /** Encrypted at rest; shown only with employees.sensitive. */
    public const SENSITIVE = ['national_id', 'tax_id', 'bank_name', 'bank_account_number', 'bank_routing_code'];

    /** Changes to these fields are written to the employee's lifecycle history. */
    public const TRACKED = ['branch_id', 'department_id', 'designation_id', 'grade_id', 'cost_centre_id', 'legal_entity_id', 'business_unit_id', 'reporting_manager_id', 'employment_type', 'status', 'work_location'];

    protected $attributes = ['status' => 'active', 'employment_type' => 'full_time'];

    protected $guarded = ['id', 'public_id', 'tenant_id', 'user_id', 'employee_code', 'photo_path'];

    protected $hidden = self::SENSITIVE;

    protected function casts(): array
    {
        return [
            'date_of_birth' => 'date',
            'date_of_joining' => 'date',
            'probation_end_date' => 'date',
            'confirmation_date' => 'date',
            'notice_start_date' => 'date',
            'exit_date' => 'date',
            'emergency_contacts' => 'array',
            'custom_fields' => 'array',
            'national_id' => 'encrypted',
            'tax_id' => 'encrypted',
            'bank_name' => 'encrypted',
            'bank_account_number' => 'encrypted',
            'bank_routing_code' => 'encrypted',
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

    protected static function booted(): void
    {
        static::saving(function (Employee $e) {
            $e->display_name = trim(preg_replace('/\s+/', ' ', implode(' ', array_filter([$e->first_name, $e->middle_name, $e->last_name]))));
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function designation(): BelongsTo
    {
        return $this->belongsTo(Designation::class);
    }

    public function grade(): BelongsTo
    {
        return $this->belongsTo(Grade::class);
    }

    public function costCentre(): BelongsTo
    {
        return $this->belongsTo(CostCentre::class);
    }

    public function manager(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'reporting_manager_id');
    }

    public function legalEntity(): BelongsTo
    {
        return $this->belongsTo(LegalEntity::class);
    }

    public function businessUnit(): BelongsTo
    {
        return $this->belongsTo(BusinessUnit::class);
    }

    public function educations(): HasMany
    {
        return $this->hasMany(EmployeeEducation::class)->orderByDesc('end_year');
    }

    public function experiences(): HasMany
    {
        return $this->hasMany(EmployeeExperience::class)->orderByDesc('start_date');
    }

    public function reports(): HasMany
    {
        return $this->hasMany(Employee::class, 'reporting_manager_id');
    }

    public function histories(): HasMany
    {
        return $this->hasMany(EmployeeHistory::class)->latest('effective_date')->latest('id');
    }

    public function scopeCurrent(Builder $q): Builder
    {
        return $q->whereIn('status', self::CURRENT);
    }

    public function isCurrent(): bool
    {
        return in_array($this->status, self::CURRENT, true);
    }

    public function initials(): string
    {
        return mb_strtoupper(mb_substr($this->first_name, 0, 1).mb_substr((string) $this->last_name, 0, 1));
    }

    /** "•••• 1234" style masking for sensitive values. */
    public static function mask(?string $value): string
    {
        if ($value === null || $value === '') {
            return '—';
        }

        return '•••• '.mb_substr($value, -4);
    }
}
