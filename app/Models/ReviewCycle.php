<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ReviewCycle extends Model
{
    use BelongsToTenant;

    public const STATUSES = ['draft', 'active', 'closed'];

    protected $attributes = ['status' => 'draft', 'self_review' => true];

    protected $guarded = ['id', 'tenant_id'];

    protected function casts(): array
    {
        return [
            'period_start' => 'date',
            'period_end' => 'date',
            'due_on' => 'date',
            'self_review' => 'boolean',
            'launched_at' => 'datetime',
            'closed_at' => 'datetime',
            'rating_scale' => 'array',
            'feedback_enabled' => 'boolean',
            'feedback_anonymous' => 'boolean',
        ];
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(PerformanceReview::class);
    }

    public function goals(): HasMany
    {
        return $this->hasMany(Goal::class);
    }

    /** @return array<int,string> value => label (1-based) */
    public function scale(): array
    {
        $labels = array_values(array_filter((array) ($this->rating_scale ?? [])));
        if ($labels === []) {
            $labels = array_values((array) __('performance.ratings'));
        }

        return array_combine(range(1, count($labels)), $labels);
    }
}
