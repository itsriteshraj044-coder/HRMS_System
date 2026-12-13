<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class JobOffer extends Model
{
    use BelongsToTenant, HasUlids;

    protected $attributes = ['status' => 'draft'];

    protected $guarded = ['id', 'public_id', 'tenant_id'];

    protected $hidden = ['token_hash', 'prejoin_token_hash', 'prejoin_data'];

    protected function casts(): array
    {
        return [
            'annual_salary_minor' => 'integer',
            'joining_date' => 'date',
            'expires_on' => 'date',
            'sent_at' => 'datetime',
            'responded_at' => 'datetime',
            'prejoin_expires_at' => 'datetime',
            'prejoin_submitted_at' => 'datetime',
            'prejoin_data' => 'encrypted:array',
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

    public function application(): BelongsTo
    {
        return $this->belongsTo(JobApplication::class, 'job_application_id');
    }

    public function designation(): BelongsTo
    {
        return $this->belongsTo(Designation::class);
    }

    public function prejoinDocuments(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(PrejoinDocument::class);
    }
}
