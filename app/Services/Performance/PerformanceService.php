<?php

namespace App\Services\Performance;

use App\Models\Employee;
use App\Models\PerformanceReview;
use App\Models\ReviewCycle;
use App\Models\User;
use App\Notifications\Hr\RequestSubmittedNotification;
use App\Services\Access\RecordScope;
use App\Services\Audit\AuditLogger;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Review cycles: draft → active (one review per current employee, the
 * reporting manager as reviewer) → closed. Each review goes
 * self_pending → manager_pending → completed (self step skipped when the
 * cycle has no self-review), and the employee acknowledges at the end.
 */
class PerformanceService
{
    public function __construct(
        private readonly RecordScope $scope,
        private readonly AuditLogger $audit,
        private readonly TenantContext $context,
    ) {}

    /**
     * Launch a cycle for all current employees (optionally one department).
     *
     * @return int number of reviews created
     */
    public function launch(ReviewCycle $cycle, ?int $departmentId = null): int
    {
        if ($cycle->status !== 'draft') {
            throw ValidationException::withMessages(['action' => __('performance.errors.not_draft')]);
        }
        $count = DB::transaction(function () use ($cycle, $departmentId) {
            $employees = Employee::query()->current()->when($departmentId, fn ($q, $d) => $q->where('department_id', $d))->get(['id', 'reporting_manager_id']);
            foreach ($employees as $e) {
                PerformanceReview::query()->firstOrCreate(['review_cycle_id' => $cycle->id, 'employee_id' => $e->id], [
                    'reviewer_employee_id' => $e->reporting_manager_id,
                    'status' => $cycle->self_review ? 'self_pending' : 'manager_pending',
                ]);
            }
            $cycle->forceFill(['status' => 'active', 'launched_at' => now()])->save();

            return $employees->count();
        });
        $this->audit->log('performance.cycle_launched', $cycle, new: ['reviews' => $count]);

        return $count;
    }

    public function close(ReviewCycle $cycle): void
    {
        if ($cycle->status !== 'active') {
            throw ValidationException::withMessages(['action' => __('performance.errors.not_active')]);
        }
        $cycle->forceFill(['status' => 'closed', 'closed_at' => now()])->save();
        $this->audit->log('performance.cycle_closed', $cycle);
    }

    public function isSubject(PerformanceReview $review, User $user): bool
    {
        return $review->employee->user_id !== null && $review->employee->user_id === $user->id;
    }

    /** Manager review: the assigned reviewer, or anyone with performance.review over the employee. Never one's own. */
    public function canManagerReview(PerformanceReview $review, User $user): bool
    {
        if ($this->isSubject($review, $user)) {
            return false;
        }
        $me = $this->scope->employeeFor($user);
        if ($me && $review->reviewer_employee_id === $me->id) {
            return true;
        }

        return Gate::forUser($user)->allows('performance.review') && $this->scope->canSeeEmployee($user, 'performance.review', $review->employee);
    }

    public function canView(PerformanceReview $review, User $user): bool
    {
        return $this->isSubject($review, $user)
            || $this->canManagerReview($review, $user)
            || (Gate::forUser($user)->allows('performance.view') && $this->scope->canSeeEmployee($user, 'performance.view', $review->employee));
    }

    public function submitSelf(PerformanceReview $review, User $user, int $rating, string $comments): void
    {
        abort_unless($this->isSubject($review, $user), 403);
        $this->assertCycleActive($review);
        if ($review->status !== 'self_pending') {
            throw ValidationException::withMessages(['action' => __('performance.errors.self_done')]);
        }
        $review->forceFill(['self_rating' => $rating, 'self_comments' => $comments, 'self_submitted_at' => now(), 'status' => 'manager_pending'])->save();
        $review->loadMissing('reviewer.user', 'employee');
        $review->reviewer?->user?->notify(new RequestSubmittedNotification('review', $review->employee->display_name, $review->cycle->name,
            route('tenant.performance.reviews.show', ['tenant' => $this->context->get()->slug, 'id' => $review->id])));
    }

    /** @param array{manager_rating:int, manager_comments:string, strengths?:?string, improvements?:?string} $data */
    public function submitManager(PerformanceReview $review, User $user, array $data): void
    {
        abort_unless($this->canManagerReview($review, $user), 403);
        $this->assertCycleActive($review);
        if ($review->status === 'completed') {
            throw ValidationException::withMessages(['action' => __('performance.errors.completed')]);
        }
        if ($review->status === 'self_pending') {
            throw ValidationException::withMessages(['action' => __('performance.errors.awaiting_self')]);
        }
        $review->forceFill([
            'manager_rating' => $data['manager_rating'], 'manager_comments' => $data['manager_comments'],
            'strengths' => $data['strengths'] ?? null, 'improvements' => $data['improvements'] ?? null,
            'reviewed_by_user_id' => $user->id, 'manager_submitted_at' => now(), 'status' => 'completed',
        ])->save();
        $this->audit->log('performance.review_completed', $review);
        $review->employee->user?->notify(new \App\Notifications\InfoNotification('review_completed', ['cycle' => $review->cycle->name],
            route('tenant.performance.reviews.show', ['tenant' => $this->context->get()->slug, 'id' => $review->id])));
    }

    public function acknowledge(PerformanceReview $review, User $user): void
    {
        abort_unless($this->isSubject($review, $user), 403);
        if ($review->status !== 'completed' || $review->acknowledged) {
            throw ValidationException::withMessages(['action' => __('performance.errors.cannot_ack')]);
        }
        $review->forceFill(['acknowledged' => true, 'acknowledged_at' => now()])->save();
    }

    private function assertCycleActive(PerformanceReview $review): void
    {
        if ($review->cycle->status !== 'active') {
            throw ValidationException::withMessages(['action' => __('performance.errors.not_active')]);
        }
    }
}
