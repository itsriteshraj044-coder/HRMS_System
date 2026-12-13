<?php

namespace App\Services\Learning;

use App\Models\Course;
use App\Models\CourseAssignment;
use App\Models\Employee;
use App\Models\TrainingAttendee;
use App\Models\TrainingSession;
use App\Models\User;
use App\Notifications\InfoNotification;
use App\Services\Audit\AuditLogger;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Courses and assignments (self-paced learning) plus scheduled training
 * sessions with capacity, registration and attendance. Attending a session
 * linked to a course completes that course for the attendee.
 */
class LearningService
{
    public function __construct(private readonly AuditLogger $audit, private readonly TenantContext $context) {}

    // ---- Courses ----

    /** @param list<int> $employeeIds  @return int newly assigned */
    public function assign(Course $course, array $employeeIds, ?string $dueOn, User $by): int
    {
        if ($course->status !== 'published') {
            throw ValidationException::withMessages(['employee_ids' => __('learning.errors.not_published')]);
        }
        $new = 0;
        $employees = Employee::query()->current()->whereIn('id', $employeeIds)->with('user')->get();
        foreach ($employees as $e) {
            $a = CourseAssignment::query()->firstOrCreate(['course_id' => $course->id, 'employee_id' => $e->id], ['due_on' => $dueOn, 'assigned_by_user_id' => $by->id]);
            if ($a->wasRecentlyCreated) {
                $new++;
                $e->user?->notify(new InfoNotification('course_assigned', ['course' => $course->title, 'due' => $dueOn ? \Illuminate\Support\Carbon::parse($dueOn)->toFormattedDateString() : '—'],
                    route('tenant.learning.show', ['tenant' => $this->context->get()->slug, 'course' => $course->public_id])));
            } elseif ($dueOn && $a->status !== 'completed') {
                $a->forceFill(['due_on' => $dueOn])->save();
            }
        }
        $this->audit->log('learning.assigned', $course, new: ['count' => $new]);

        return $new;
    }

    public function enroll(Course $course, Employee $employee): CourseAssignment
    {
        if ($course->status !== 'published' || ! $course->self_enroll) {
            throw ValidationException::withMessages(['action' => __('learning.errors.no_self_enroll')]);
        }

        return CourseAssignment::query()->firstOrCreate(['course_id' => $course->id, 'employee_id' => $employee->id]);
    }

    public function progress(CourseAssignment $a, int $progress): void
    {
        if ($a->status === 'completed') {
            throw ValidationException::withMessages(['action' => __('learning.errors.completed')]);
        }
        if ($progress >= 100) {
            $this->complete($a, null);

            return;
        }
        $a->forceFill(['progress' => max($a->progress, $progress), 'status' => 'in_progress', 'started_at' => $a->started_at ?? now()])->save();
    }

    public function complete(CourseAssignment $a, ?int $score): void
    {
        $a->loadMissing('course');
        $months = $a->course->validity_months;
        $a->forceFill([
            'status' => 'completed', 'progress' => 100, 'started_at' => $a->started_at ?? now(), 'completed_at' => now(),
            'expires_on' => $months ? today()->addMonths($months)->toDateString() : null, 'score' => $score ?? $a->score,
        ])->save();
    }

    // ---- Training sessions ----

    public function register(TrainingSession $session, Employee $employee, bool $byAdmin = false): TrainingAttendee
    {
        if ($session->status !== 'scheduled' || $session->starts_at->isPast()) {
            throw ValidationException::withMessages(['action' => __('learning.errors.session_closed')]);
        }
        if (! $byAdmin && ! $session->open_registration) {
            throw ValidationException::withMessages(['action' => __('learning.errors.invite_only')]);
        }

        $attendee = DB::transaction(function () use ($session, $employee) {
            // Lock the session row so concurrent registrations cannot exceed capacity.
            TrainingSession::query()->whereKey($session->id)->lockForUpdate()->first();
            $existing = TrainingAttendee::query()->where('training_session_id', $session->id)->where('employee_id', $employee->id)->first();
            if ($existing && $existing->status !== 'cancelled') {
                throw ValidationException::withMessages(['action' => __('learning.errors.already_registered')]);
            }
            if ($session->capacity !== null) {
                $taken = TrainingAttendee::query()->where('training_session_id', $session->id)->whereIn('status', ['registered', 'attended'])->count();
                if ($taken >= $session->capacity) {
                    throw ValidationException::withMessages(['action' => __('learning.errors.full')]);
                }
            }
            if ($existing) {
                $existing->forceFill(['status' => 'registered'])->save();

                return $existing;
            }

            return TrainingAttendee::create(['training_session_id' => $session->id, 'employee_id' => $employee->id]);
        });
        $employee->loadMissing('user');
        $employee->user?->notify(new InfoNotification('training_enrolled', ['session' => $session->title, 'at' => $session->starts_at->setTimezone($this->context->get()->timezone)->format('d M Y H:i')],
            route('tenant.training.index', ['tenant' => $this->context->get()->slug])));

        return $attendee;
    }

    public function cancelRegistration(TrainingAttendee $attendee): void
    {
        $attendee->loadMissing('session');
        if ($attendee->status !== 'registered' || $attendee->session->starts_at->isPast()) {
            throw ValidationException::withMessages(['action' => __('learning.errors.cannot_cancel')]);
        }
        $attendee->forceFill(['status' => 'cancelled'])->save();
    }

    /** @param array<int, string> $marks employee_id => attended|absent */
    public function markAttendance(TrainingSession $session, array $marks): void
    {
        DB::transaction(function () use ($session, $marks) {
            foreach ($session->attendees()->whereIn('status', ['registered', 'attended', 'absent'])->get() as $att) {
                $mark = $marks[$att->employee_id] ?? null;
                if (! in_array($mark, ['attended', 'absent'], true)) {
                    continue;
                }
                $att->forceFill(['status' => $mark])->save();
                if ($mark === 'attended' && $session->course_id) {
                    $a = CourseAssignment::query()->firstOrCreate(['course_id' => $session->course_id, 'employee_id' => $att->employee_id]);
                    if ($a->status !== 'completed') {
                        $this->complete($a, null);
                    }
                }
            }
            if ($session->starts_at->isPast() && $session->status === 'scheduled') {
                $session->forceFill(['status' => 'completed'])->save();
            }
        });
        $this->audit->log('training.attendance', $session);
    }

    public function feedback(TrainingAttendee $attendee, int $rating, ?string $feedback): void
    {
        if ($attendee->status !== 'attended') {
            throw ValidationException::withMessages(['action' => __('learning.errors.feedback_after')]);
        }
        $attendee->forceFill(['rating' => $rating, 'feedback' => $feedback])->save();
    }
}
