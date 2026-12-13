<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SupportAccessGrant extends Model
{
    use BelongsToTenant;

    public const PENDING = 'pending';

    public const APPROVED = 'approved';

    public const DENIED = 'denied';

    public const REVOKED = 'revoked';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'duration_minutes' => 'integer',
            'decided_at' => 'datetime',
            'expires_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    public function platformAdmin(): BelongsTo
    {
        return $this->belongsTo(PlatformAdmin::class);
    }

    public function decidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by_user_id');
    }

    public function isActive(): bool
    {
        return $this->status === self::APPROVED && $this->expires_at !== null && $this->expires_at->isFuture();
    }

    /** Status shown to people: approved grants past expiry read as "expired". */
    public function displayStatus(): string
    {
        return $this->status === self::APPROVED && ! $this->isActive() ? 'expired' : $this->status;
    }
}
