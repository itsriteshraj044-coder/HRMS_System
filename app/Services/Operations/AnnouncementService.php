<?php

namespace App\Services\Operations;

use App\Models\Announcement;
use App\Models\AnnouncementRead;
use App\Models\Employee;
use App\Models\User;
use App\Services\Access\RecordScope;
use Illuminate\Database\Eloquent\Builder;

/** Audience targeting (everyone, departments or branches) and read/acknowledge tracking. */
class AnnouncementService
{
    public function __construct(private readonly RecordScope $scope) {}

    /** Published, unexpired announcements this user is in the audience of. */
    public function visibleTo(User $user): Builder
    {
        $me = $this->scope->employeeFor($user);

        return Announcement::query()->where('publish_at', '<=', now())
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->where(function ($q) use ($me) {
                $q->where('audience', 'all');
                if ($me?->department_id) {
                    $q->orWhere(fn ($w) => $w->where('audience', 'departments')->whereJsonContains('audience_ids', (int) $me->department_id));
                }
                if ($me?->branch_id) {
                    $q->orWhere(fn ($w) => $w->where('audience', 'branches')->whereJsonContains('audience_ids', (int) $me->branch_id));
                }
            });
    }

    public function isVisibleTo(Announcement $a, User $user): bool
    {
        return $this->visibleTo($user)->whereKey($a->id)->exists();
    }

    public function markRead(Announcement $a, User $user, bool $acknowledge = false): void
    {
        $read = AnnouncementRead::query()->firstOrCreate(['announcement_id' => $a->id, 'user_id' => $user->id], ['read_at' => now()]);
        if ($acknowledge && $a->requires_acknowledgement && $read->acknowledged_at === null) {
            $read->forceFill(['acknowledged_at' => now()])->save();
        }
    }

    /** Users in the audience (portal users of current employees). */
    public function audienceUsers(Announcement $a)
    {
        $q = Employee::query()->current()->whereNotNull('user_id');
        if ($a->audience === 'departments') {
            $q->whereIn('department_id', $a->audience_ids ?: [0]);
        } elseif ($a->audience === 'branches') {
            $q->whereIn('branch_id', $a->audience_ids ?: [0]);
        }

        return User::query()->whereIn('id', $q->pluck('user_id'))->get();
    }
}
