<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Suggestion extends Model
{
    use BelongsToTenant;

    public const STATUSES = ['new', 'under_review', 'planned', 'implemented', 'declined'];

    protected $attributes = ['status' => 'new'];

    protected $guarded = ['id', 'tenant_id'];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }
}
