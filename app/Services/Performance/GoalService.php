<?php

namespace App\Services\Performance;

use App\Models\Employee;
use App\Models\Goal;
use App\Models\GoalCheckIn;
use App\Models\User;
use App\Services\Access\RecordScope;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Goals: employees manage their own (goals.self); managers set and update
 * goals for employees in their goals.manage scope. Check-ins record the
 * current value and status; reaching the target marks the goal completed.
 */
class GoalService
{
    public function __construct(private readonly RecordScope $scope) {}

    public function canManage(User $user, Employee|int $employee): bool
    {
        $id = $employee instanceof Employee ? $employee->id : $employee;
        $me = $this->scope->employeeFor($user);
        if ($me && $me->id === $id && Gate::forUser($user)->allows('goals.self')) {
            return true;
        }

        return Gate::forUser($user)->allows('goals.manage') && $this->scope->canSeeEmployee($user, 'goals.manage', $id);
    }

    public function canView(User $user, Goal $goal): bool
    {
        return $this->canManage($user, $goal->employee_id)
            || (Gate::forUser($user)->allows('goals.view') && $this->scope->canSeeEmployee($user, 'goals.view', $goal->employee_id));
    }

    public function checkIn(Goal $goal, User $user, string $value, ?string $status, ?string $note): GoalCheckIn
    {
        abort_unless($this->canManage($user, $goal->employee_id), 403);

        return DB::transaction(function () use ($goal, $user, $value, $status, $note) {
            $goal->current_value = $value;
            $reached = $goal->progress() >= 100;
            $goal->status = $reached ? 'completed' : ($status ?: ($goal->status === 'not_started' ? 'on_track' : $goal->status));
            $goal->save();

            return GoalCheckIn::create(['goal_id' => $goal->id, 'value' => $value, 'status' => $goal->status, 'note' => $note, 'user_id' => $user->id]);
        });
    }

    /**
     * Weighted progress for a set of goals (cancelled ignored). Unweighted
     * sets fall back to a simple average.
     */
    public static function weightedProgress(iterable $goals): int
    {
        $sum = 0;
        $weights = 0;
        $n = 0;
        $plain = 0;
        foreach ($goals as $g) {
            if ($g->status === 'cancelled') {
                continue;
            }
            $n++;
            $plain += $g->progress();
            $sum += $g->progress() * $g->weight;
            $weights += $g->weight;
        }
        if ($n === 0) {
            return 0;
        }

        return (int) round($weights > 0 ? $sum / $weights : $plain / $n);
    }
}
