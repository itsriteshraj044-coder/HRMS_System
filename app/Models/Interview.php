<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Interview extends Model
{
    use BelongsToTenant;

    protected $attributes = ['status' => 'scheduled', 'mode' => 'video', 'duration_minutes' => 60];

    protected $guarded = ['id', 'tenant_id'];

    protected function casts(): array
    {
        return [
            'scheduled_at' => 'datetime',
            'interviewer_ids' => 'array',
            'rating' => 'integer',
            'duration_minutes' => 'integer',
        ];
    }

    public function application(): BelongsTo
    {
        return $this->belongsTo(JobApplication::class, 'job_application_id');
    }
}
