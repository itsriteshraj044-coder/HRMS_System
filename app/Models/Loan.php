<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Loan extends Model
{
    use BelongsToTenant, HasUlids;

    protected $attributes = ['status' => 'requested', 'kind' => 'loan', 'interest_bp' => 0, 'total_payable_minor' => 0, 'emi_minor' => 0, 'outstanding_minor' => 0];

    protected $guarded = ['id', 'public_id', 'tenant_id'];

    protected function casts(): array
    {
        return [
            'principal_minor' => 'integer',
            'interest_bp' => 'integer',
            'installments' => 'integer',
            'total_payable_minor' => 'integer',
            'emi_minor' => 'integer',
            'outstanding_minor' => 'integer',
            'decided_at' => 'datetime',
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

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function repayments(): HasMany
    {
        return $this->hasMany(LoanRepayment::class);
    }

    public function decidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by_user_id');
    }
}
