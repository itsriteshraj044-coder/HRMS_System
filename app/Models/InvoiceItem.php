<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

class InvoiceItem extends Model
{
    use BelongsToTenant;

    public const TYPES = ['plan', 'seats', 'module', 'setup', 'custom', 'maintenance', 'proration_credit', 'proration_charge'];

    /** Types a platform admin may add by hand on a manual invoice. */
    public const MANUAL_TYPES = ['custom', 'setup', 'maintenance', 'module'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['quantity' => 'integer', 'unit_minor' => 'integer', 'amount_minor' => 'integer'];
    }
}
