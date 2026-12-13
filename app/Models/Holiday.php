<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Holiday extends Model
{
    use BelongsToTenant;

    protected $attributes = ['is_optional' => false];

    protected $guarded = ['id', 'tenant_id'];

    protected function casts(): array
    {
        return ['date' => 'date', 'is_optional' => 'boolean'];
    }

    public function calendar(): BelongsTo
    {
        return $this->belongsTo(HolidayCalendar::class, 'holiday_calendar_id');
    }
}
