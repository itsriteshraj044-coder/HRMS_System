<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class LetterTemplate extends Model
{
    use BelongsToTenant;

    public const CATEGORIES = ['offer', 'appointment', 'confirmation', 'experience', 'relieving', 'salary', 'address', 'warning', 'custom'];

    protected $attributes = ['is_requestable' => false, 'is_active' => true];

    protected $guarded = ['id', 'tenant_id'];

    protected function casts(): array
    {
        return [
            'is_requestable' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function workflow(): BelongsTo
    {
        return $this->belongsTo(Workflow::class);
    }

    public function letters(): HasMany
    {
        return $this->hasMany(HrLetter::class);
    }
}
