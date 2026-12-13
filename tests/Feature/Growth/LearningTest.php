<?php

namespace Tests\Feature\Growth;

use App\Models\Course;
use App\Models\CourseAssignment;
use App\Models\TrainingAttendee;
use App\Models\TrainingSession;
use App\Notifications\InfoNotification;
use App\Services\Modules\ModuleManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\EmployeeHelpers;
use Tests\TestCase;

class LearningTest extends TestCase
{
    use EmployeeHelpers, RefreshDatabase;

    protected bool $seed = true;

    private function setupTenant(string $slug = 'acme'): array
    {
        Notification::fake();
        $result = $this->provision(['slug' => $slug]);
        $tenant = $result->tenant;
        app(ModuleManager::class)->enable($tenant, ['learning', 'training']);
        $empUser = $this->member($tenant, ['employee']);
        $emp = $this->employee($tenant, ['first_name' => 'Eli'], $empUser);
        $otherUser = $this->member($tenant, ['employee']);
        $other = $this->employee($tenant, ['first_name' => 'Ola'], $otherUser);

        return [$result, $tenant, $empUser, $emp, $otherUser, $other, $this->owner($result)];
    }

    public function test_courses_assignment_progress_and_certification_expiry(): void
    {
        [, $tenant, $empUser, $emp, $otherUser, $other, $owner] = $this->setupTenant();
        $this->actingAsMember($owner, $tenant)->post('/t/acme/learning/manage', ['title' => 'Data protection basics', 'status' => 'draft', 'validity_months' => 12, 'is_mandatory' => '1', 'content' => 'Lesson text'])
            ->assertSessionHasNoErrors();
        $course = $this->asTenant($tenant, fn () => Course::firstOrFail());
        $this->post("/t/acme/learning/manage/{$course->public_id}/assign", ['employee_ids' => [$emp->id]])->assertSessionHasErrors('employee_ids');
        $this->put("/t/acme/learning/manage/{$course->public_id}", ['title' => 'Data protection basics', 'status' => 'published', 'validity_months' => 12, 'is_mandatory' => '1'])->assertSessionHasNoErrors();
        $this->post("/t/acme/learning/manage/{$course->public_id}/assign", ['employee_ids' => [$emp->id], 'due_on' => today()->addWeek()->toDateString()])->assertSessionHasNoErrors();
        Notification::assertSentTo($empUser, InfoNotification::class, fn ($n) => $n->kind === 'course_assigned');
        // Re-assigning doesn't duplicate.
        $this->post("/t/acme/learning/manage/{$course->public_id}/assign", ['everyone' => '1'])->assertSessionHasNoErrors();
        $this->assertSame(1, $this->asTenant($tenant, fn () => CourseAssignment::where('employee_id', $emp->id)->count()));

        $this->actingAsMember($empUser, $tenant)->get('/t/acme/learning')->assertOk()->assertSee('Data protection basics');
        $this->get("/t/acme/learning/{$course->public_id}")->assertOk()->assertSee('Lesson text');
        $this->post("/t/acme/learning/{$course->public_id}/progress", ['progress' => 40])->assertSessionHasNoErrors();
        $a = $this->asTenant($tenant, fn () => CourseAssignment::where('employee_id', $emp->id)->firstOrFail());
        $this->assertSame('in_progress', $a->status);
        $this->post("/t/acme/learning/{$course->public_id}/progress", ['progress' => 100])->assertSessionHasNoErrors();
        $a->refresh();
        $this->assertSame('completed', $a->status);
        $this->assertSame(today()->addMonths(12)->toDateString(), $a->expires_on->toDateString());
        $this->travel(13)->months();
        $this->assertTrue($a->fresh()->isExpired());
        $this->travelBack();

        // Employees cannot manage courses.
        $this->get('/t/acme/learning/manage')->assertForbidden();
        $this->post("/t/acme/learning/manage/{$course->public_id}/assign", ['employee_ids' => [$other->id]])->assertForbidden();
    }

    public function test_self_enrolment_rules(): void
    {
        [, $tenant, $empUser] = $this->setupTenant();
        [$open, $closed, $draft] = $this->asTenant($tenant, fn () => [
            Course::create(['title' => 'Excel', 'status' => 'published', 'self_enroll' => true]),
            Course::create(['title' => 'Compliance', 'status' => 'published', 'self_enroll' => false]),
            Course::create(['title' => 'Secret draft', 'status' => 'draft']),
        ]);
        $this->actingAsMember($empUser, $tenant)->get('/t/acme/learning')->assertSee('Excel')->assertDontSee('Secret draft');
        $this->get("/t/acme/learning/{$draft->public_id}")->assertNotFound();
        $this->post("/t/acme/learning/{$open->public_id}/enroll")->assertSessionHasNoErrors();
        $this->post("/t/acme/learning/{$closed->public_id}/enroll")->assertSessionHasErrors('action');
    }

    public function test_training_sessions_capacity_attendance_and_feedback(): void
    {
        [, $tenant, $empUser, $emp, $otherUser, $other, $owner] = $this->setupTenant();
        $course = $this->asTenant($tenant, fn () => Course::create(['title' => 'First aid', 'status' => 'published']));
        $start = now()->addDays(3)->setTime(10, 0);
        $this->actingAsMember($owner, $tenant)->post('/t/acme/training', ['title' => 'First aid workshop', 'course_id' => $course->id, 'mode' => 'onsite', 'capacity' => 1,
            'starts_at' => $start->format('Y-m-d\TH:i'), 'ends_at' => $start->copy()->addHours(3)->format('Y-m-d\TH:i'), 'open_registration' => '1'])->assertSessionHasNoErrors();
        $session = $this->asTenant($tenant, fn () => TrainingSession::firstOrFail());

        $this->actingAsMember($empUser, $tenant)->get('/t/acme/training')->assertOk()->assertSee('First aid workshop');
        $this->post("/t/acme/training/{$session->public_id}/register")->assertSessionHasNoErrors();
        Notification::assertSentTo($empUser, InfoNotification::class, fn ($n) => $n->kind === 'training_enrolled');
        $this->post("/t/acme/training/{$session->public_id}/register")->assertSessionHasErrors('action');
        $this->actingAsMember($otherUser, $tenant)->post("/t/acme/training/{$session->public_id}/register")->assertSessionHasErrors('action');
        $this->assertSame(1, $this->asTenant($tenant, fn () => TrainingAttendee::count()), 'Capacity enforced');

        // Cancel frees the seat.
        $this->actingAsMember($empUser, $tenant)->post("/t/acme/training/{$session->public_id}/cancel")->assertSessionHasNoErrors();
        $this->actingAsMember($otherUser, $tenant)->post("/t/acme/training/{$session->public_id}/register")->assertSessionHasNoErrors();
        $this->post("/t/acme/training/{$session->public_id}/feedback", ['rating' => 5])->assertSessionHasErrors('action');

        $this->travel(4)->days();
        $this->actingAsMember($owner, $tenant)->post("/t/acme/training/{$session->public_id}/attendance", ['marks' => [$other->id => 'attended']])->assertSessionHasNoErrors();
        $this->assertSame('completed', $session->fresh()->status);
        $a = $this->asTenant($tenant, fn () => CourseAssignment::where('employee_id', $other->id)->firstOrFail());
        $this->assertSame('completed', $a->status, 'Attending completes the linked course');

        $this->actingAsMember($otherUser, $tenant)->post("/t/acme/training/{$session->public_id}/feedback", ['rating' => 4, 'feedback' => 'Useful'])->assertSessionHasNoErrors();
        $this->assertSame(4, $this->asTenant($tenant, fn () => TrainingAttendee::where('employee_id', $other->id)->value('rating')));
        $this->post("/t/acme/training/{$session->public_id}/attendance", ['marks' => [$other->id => 'absent']])->assertForbidden();
    }

    public function test_learning_is_isolated(): void
    {
        [, $tenantA] = $this->setupTenant('acme');
        $course = $this->asTenant($tenantA, fn () => Course::create(['title' => 'A course', 'status' => 'published']));
        $resultB = $this->provision(['slug' => 'beta']);
        app(ModuleManager::class)->enable($resultB->tenant, ['learning', 'training']);
        $this->actingAsMember($this->owner($resultB), $resultB->tenant)->get("/t/beta/learning/{$course->public_id}")->assertNotFound();
        $this->get('/t/beta/learning')->assertOk()->assertDontSee('A course');
    }
}
