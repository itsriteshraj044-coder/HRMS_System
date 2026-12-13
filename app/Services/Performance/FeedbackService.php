<?php

namespace App\Services\Performance;

use App\Models\Employee;
use App\Models\PerformanceReview;
use App\Models\ReviewFeedback;
use App\Models\User;
use App\Notifications\InfoNotification;
use App\Services\Access\RecordScope;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * 360° feedback inside a review cycle: the reviewer (or HR) asks peers,
 * direct reports or others for structured feedback on an employee. The
 * employee sees submitted feedback only once their review is complete,
 * without names when the cycle is anonymous.
 */
class FeedbackService
{
    public function __construct(private readonly PerformanceService $performance, private readonly RecordScope $scope, private readonly TenantContext $context) {}

    public function canRequest(PerformanceReview $review, User $user): bool
    {
        return $review->cycle->feedback_enabled && $review->cycle->status === 'active'
            && ($this->performance->canManagerReview($review, $user) || Gate::forUser($user)->allows('performance.manage'))
            && ! $this->performance->isSubject($review, $user);
    }

    /** @param list<int> $employeeIds */
    public function request(PerformanceReview $review, array $employeeIds, string $relationship, User $by): int
    {
        if (! $this->canRequest($review, $by)) {
            abort(403);
        }
        $n = 0;
        foreach (Employee::query()->current()->whereIn('id', $employeeIds)->whereKeyNot($review->employee_id)->with('user')->get() as $e) {
            $fb = ReviewFeedback::query()->firstOrCreate(['performance_review_id' => $review->id, 'reviewer_employee_id' => $e->id],
                ['relationship' => $relationship, 'requested_by_user_id' => $by->id]);
            if ($fb->wasRecentlyCreated) {
                $n++;
                $e->user?->notify(new InfoNotification('feedback_requested', ['name' => $review->employee->display_name, 'cycle' => $review->cycle->name],
                    route('tenant.performance.feedback.show', ['tenant' => $this->context->get()->slug, 'id' => $fb->id])));
            }
        }

        return $n;
    }

    public function isReviewer(ReviewFeedback $fb, User $user): bool
    {
        return $fb->reviewer?->user_id !== null && $fb->reviewer->user_id === $user->id;
    }

    public function submit(ReviewFeedback $fb, User $user, array $data): void
    {
        abort_unless($this->isReviewer($fb, $user), 403);
        if ($fb->status !== 'pending' || $fb->review->cycle->status !== 'active') {
            throw ValidationException::withMessages(['action' => __('performance.feedback.errors.closed')]);
        }
        $fb->forceFill(['rating' => $data['rating'], 'strengths' => $data['strengths'], 'improvements' => $data['improvements'] ?? null,
            'status' => 'submitted', 'submitted_at' => now()])->save();
    }

    public function decline(ReviewFeedback $fb, User $user): void
    {
        abort_unless($this->isReviewer($fb, $user) && $fb->status === 'pending', 403);
        $fb->forceFill(['status' => 'declined'])->save();
    }

    /** What the viewer may see of a review's feedback: null = nothing; names hidden for the subject on anonymous cycles. */
    public function visibleTo(PerformanceReview $review, User $user): ?array
    {
        $items = $review->feedback()->with('reviewer:id,display_name')->get();
        if ($this->performance->isSubject($review, $user)) {
            if ($review->status !== 'completed') {
                return null;
            }

            return ['anonymous' => (bool) $review->cycle->feedback_anonymous, 'items' => $items->where('status', 'submitted')->values()];
        }
        if ($this->performance->canManagerReview($review, $user) || Gate::forUser($user)->allows('performance.manage')
            || (Gate::forUser($user)->allows('performance.view') && $this->scope->canSeeEmployee($user, 'performance.view', $review->employee))) {
            return ['anonymous' => false, 'items' => $items];
        }

        return null;
    }
}
