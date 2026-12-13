<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Platform-level webhook log; the unique (gateway, event_id) makes processing idempotent. */
class PaymentGatewayEvent extends Model
{
    protected $attributes = ['status' => 'received'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['payload' => 'array', 'processed_at' => 'datetime'];
    }
}
