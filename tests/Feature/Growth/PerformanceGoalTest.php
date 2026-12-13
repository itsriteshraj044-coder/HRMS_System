<?php

namespace Tests\Feature\Growth;

use App\Models\Goal;
use App\Models\PerformanceReview;
use App\Models\ReviewCycle;
use App\Notifications\Hr\RequestSubmittedNotification;
use App\Notifications\InfoNotification;
use App\Services\Modules\ModuleManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\EmployeeHelpers;
use Tests\TestCase;

class PerformanceGoalTest extends TestCase
{
    use EmployeeHelpers, RefreshDatabase;

    protected bool $seed = true;

    private function setupTenant(string $slug = 'acme'): array
    {
        Notification::fake();
        $result = $this->provision(['slug' => $slug]);
        $tenant = $result->tenant;
        app(ModuleManager::class)->enable($tenant, ['performance', 'goals']);
        $mgrUser = $this->member($tenant, ['reporting_manager', 'employee']);
        $mgr = $this->employee($tenant, ['first_name' => 'Maya'], $mgrUser);
        $empUser = $this->member($tenant, ['employee']);
        $emp = $this->employee($tenant, ['first_name' => 'Eli', 'reporting_manager_id' => $mgr->id], $empUser);
        $otherUser = $this->member($tenant, ['employee']);
        $other = $this->employee($tenant, ['first_name' => 'Ola'], $otherUser);

        return [$result, $tenant, $mgrUser, $mgr, $empUser, $emp, $otherUser, $other, $this->owner($result)];
    }

    public function test_review_cycle_end_to_end(): void
    {
        [, $tenant, $mgrUser, $mgr, $empUser, $emp, $otherUser, , $owner] = $this->setupTenant();

        $this->actingAsMember($owner, $tenant)->post('/t/acme/performance/cycles', ['name' => 'H2 2026', 'period_start' => '2026-07-01', 'period_end' => '2026-12-31', 'due_on' => '2027-01-15', 'self_review' => '1'])
            ->assertSessionHasNoErrors();
        $cycle = $this->asTenant($tenant, fn () => ReviewCycle::firstOrFail());
        $this->post("/t/acme/performance/cycles/{$cycle->id}/launch")->assertSessionHasNoErrors();
        $this->assertSame('active', $cycle->fresh()->status);
        $review = $this->asTenant($tenant, fn () => PerformanceReview::where('employee_id', $emp->id)->firstOrFail());
        $this->assertSame($mgr->id, $review->reviewer_employee_id);
        $this->assertSame('self_pending', $review->status);
        Notification::assertSentTo($empUser, InfoNotification::class, fn ($n) => $n->kind === 'review_open');
        $this->post("/t/acme/performance/cycles/{$cycle->id}/launch")->assertSessionHasErrors('action');
        $this->get("/t/acme/performance/cycles/{$cycle->id}")->assertOk()->assertSee('Eli');

        // Manager cannot review before the self-review; other employees cannot see it.
        $this->actingAsMember($mgrUser, $tenant)->post("/t/acme/performance/reviews/{$review->id}/manager", ['manager_rating' => 4, 'manager_comments' => 'x'])->assertSessionHasErrors('action');
        $this->actingAsMember($otherUser, $tenant)->get("/t/acme/performance/reviews/{$review->id}")->assertForbidden();
        $this->post("/t/acme/performance/reviews/{$review->id}/self", ['self_rating' => 5, 'self_comments' => 'hack'])->assertForbidden();

        $this->actingAsMember($empUser, $tenant)->get('/t/acme/performance')->assertOk()->assertSee('H2 2026');
        $this->post("/t/acme/performance/reviews/{$review->id}/self", ['self_rating' => 4, 'self_comments' => 'Shipped the billing module'])->assertSessionHasNoErrors();
        $this->assertSame('manager_pending', $review->fresh()->status);
        Notification::assertSentTo($mgrUser, RequestSubmittedNotification::class);
        // Subject cannot write their own manager review.
        $this->post("/t/acme/performance/reviews/{$review->id}/manager", ['manager_rating' => 5, 'manager_comments' => 'me'])->assertForbidden();

        $this->actingAsMember($mgrUser, $tenant)->get('/t/acme/performance')->assertOk()->assertSee('Eli');
        $this->get("/t/acme/performance/reviews/{$review->id}")->assertOk()->assertSee('Shipped the billing module');
        $this->post("/t/acme/performance/reviews/{$review->id}/manager", ['manager_rating' => 4, 'manager_comments' => 'Strong half', 'strengths' => 'Ownership'])->assertSessionHasNoErrors();
        $this->assertSame('completed', $review->fresh()->status);
        Notification::assertSentTo($empUser, InfoNotification::class, fn ($n) => $n->kind === 'review_completed');

        $this->actingAsMember($empUser, $tenant)->get("/t/acme/performance/reviews/{$review->id}")->assertOk()->assertSee('Strong half');
        $this->post("/t/acme/performance/reviews/{$review->id}/acknowledge")->assertSessionHasNoErrors();
        $this->assertTrue($review->fresh()->acknowledged);
        $this->post("/t/acme/performance/reviews/{$review->id}/acknowledge")->assertSessionHasErrors('action');

        $this->actingAsMember($owner, $tenant)->post("/t/acme/performance/cycles/{$cycle->id}/close")->assertSessionHasNoErrors();
        $this->actingAsMember($mgrUser, $tenant);
        $review2 = $this->asTenant($tenant, fn () => PerformanceReview::where('employee_id', '!=', $emp->id)->where('status', 'self_pending')->first());
        if ($review2) {
            $this->actingAsMember($owner, $tenant)->post("/t/acme/performance/reviews/{$review2->id}/manager", ['manager_rating' => 3, 'manager_comments' => 'late'])->assertSessionHasErrors('action');
        }
    }

    public function test_employees_cannot_manage_cycles(): void
    {
        [, $tenant, , , $empUser] = $this->setupTenant();
        $this->actingAsMember($empUser, $tenant)->get('/t/acme/performance/cycles')->assertForbidden();
        $this->post('/t/acme/performance/cycles', ['name' => 'x', 'period_start' => '2026-01-01', 'period_end' => '2026-06-30'])->assertForbidden();
    }

    public function test_goals_self_manager_and_check_ins(): void
    {
        [, $tenant, $mgrUser, , $empUser, $emp, $otherUser, $other] = $this->setupTenant();

        $this->actingAsMember($empUser, $tenant)->get('/t/acme/goals')->assertOk();
        $this->post('/t/acme/goals', ['employee_id' => $emp->id, 'title' => 'Close 20 tickets', 'start_value' => 0, 'target_value' => 20, 'weight' => 60])->assertSessionHasNoErrors();
        $goal = $this->asTenant($tenant, fn () => Goal::firstOrFail());
        $this->assertSame(0, $goal->progress());
        // Cannot create goals for someone else.
        $this->post('/t/acme/goals', ['employee_id' => $other->id, 'title' => 'x', 'start_value' => 0, 'target_value' => 1, 'weight' => 0])->assertForbidden();

        $this->post("/t/acme/goals/{$goal->id}/check-in", ['value' => 10, 'status' => 'on_track', 'note' => 'Halfway'])->assertSessionHasNoErrors();
        $this->assertSame(50, $goal->fresh()->progress());
        $this->assertSame('on_track', $goal->fresh()->status);
        $this->post("/t/acme/goals/{$goal->id}/check-in", ['value' => 20])->assertSessionHasNoErrors();
        $this->assertSame('completed', $goal->fresh()->status);
        $this->assertSame(2, $this->asTenant($tenant, fn () => $goal->checkIns()->count()));

        // Manager sets a goal for a report (notifies them) and sees the report's goals.
        $this->actingAsMember($mgrUser, $tenant)->get('/t/acme/goals?employee='.$emp->id)->assertOk()->assertSee('Close 20 tickets');
        $this->post('/t/acme/goals', ['employee_id' => $emp->id, 'title' => 'Reduce churn', 'start_value' => 10, 'target_value' => 5, 'weight' => 40])->assertSessionHasNoErrors();
        Notification::assertSentTo($empUser, InfoNotification::class, fn ($n) => $n->kind === 'goal_set');
        $down = $this->asTenant($tenant, fn () => Goal::where('title', 'Reduce churn')->firstOrFail());
        $this->post("/t/acme/goals/{$down->id}/check-in", ['value' => 7.5])->assertSessionHasNoErrors();
        $this->assertSame(50, $down->fresh()->progress(), 'Decreasing targets measure progress downward');

        // Manager cannot see or touch an unrelated employee's goals.
        $this->get('/t/acme/goals?employee='.$other->id)->assertOk()->assertDontSee($other->display_name.'</h1>', false);
        $this->actingAsMember($otherUser, $tenant)->post('/t/acme/goals', ['employee_id' => $other->id, 'title' => 'Mine', 'start_value' => 0, 'target_value' => 1, 'weight' => 0]);
        $otherGoal = $this->asTenant($tenant, fn () => Goal::where('title', 'Mine')->firstOrFail());
        $this->actingAsMember($mgrUser, $tenant)->post("/t/acme/goals/{$otherGoal->id}/check-in", ['value' => 1])->assertForbidden();
        $this->delete("/t/acme/goals/{$otherGoal->id}")->assertForbidden();

        // Weighted overall progress: 100% × 60 + 50% × 40 = 80%.
        $this->actingAsMember($empUser, $tenant)->get('/t/acme/goals')->assertOk()->assertSee('80%');
    }

    public function test_performance_and_goals_are_isolated(): void
    {
        [, $tenantA, , , $empUser, $emp, , , $ownerA] = $this->setupTenant('acme');
        $this->actingAsMember($empUser, $tenantA)->post('/t/acme/goals', ['employee_id' => $emp->id, 'title' => 'Secret goal', 'start_value' => 0, 'target_value' => 1, 'weight' => 0]);
        $goal = $this->asTenant($tenantA, fn () => Goal::firstOrFail());
        $this->actingAsMember($ownerA, $tenantA)->post('/t/acme/performance/cycles', ['name' => 'C', 'period_start' => '2026-01-01', 'period_end' => '2026-06-30']);
        $cycle = $this->asTenant($tenantA, fn () => ReviewCycle::firstOrFail());
        auth()->logout();

        $resultB = $this->provision(['slug' => 'beta']);
        app(ModuleManager::class)->enable($resultB->tenant, ['performance', 'goals']);
        $this->actingAsMember($this->owner($resultB), $resultB->tenant);
        $this->get("/t/beta/performance/cycles/{$cycle->id}")->assertNotFound();
        $this->post("/t/beta/performance/cycles/{$cycle->id}/launch")->assertNotFound();
        $this->post("/t/beta/goals/{$goal->id}/check-in", ['value' => 1])->assertNotFound();
        $this->post('/t/beta/goals', ['employee_id' => $emp->id, 'title' => 'x', 'start_value' => 0, 'target_value' => 1, 'weight' => 0])->assertSessionHasErrors('employee_id');
    }
}
