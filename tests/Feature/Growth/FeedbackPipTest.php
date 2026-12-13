<?php

namespace Tests\Feature\Growth;

use App\Models\ImprovementPlan;
use App\Models\PerformanceReview;
use App\Models\ReviewCycle;
use App\Models\ReviewFeedback;
use App\Notifications\InfoNotification;
use App\Services\Modules\ModuleManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\EmployeeHelpers;
use Tests\TestCase;

class FeedbackPipTest extends TestCase
{
    use EmployeeHelpers, RefreshDatabase;

    protected bool $seed = true;

    private function setupTenant(): array
    {
        Notification::fake();
        $result = $this->provision(['slug' => 'acme']);
        $tenant = $result->tenant;
        app(ModuleManager::class)->enable($tenant, ['performance', 'goals']);
        $mgrUser = $this->member($tenant, ['reporting_manager', 'employee']);
        $mgr = $this->employee($tenant, ['first_name' => 'Maya'], $mgrUser);
        $empUser = $this->member($tenant, ['employee']);
        $emp = $this->employee($tenant, ['first_name' => 'Eli', 'reporting_manager_id' => $mgr->id], $empUser);
        $peerUser = $this->member($tenant, ['employee']);
        $peer = $this->employee($tenant, ['first_name' => 'Pia'], $peerUser);

        return [$tenant, $this->owner($result), $mgrUser, $empUser, $emp, $peerUser, $peer];
    }

    public function test_custom_scale_and_anonymous_360_feedback(): void
    {
        [$tenant, $owner, $mgrUser, $empUser, $emp, $peerUser, $peer] = $this->setupTenant();
        $this->actingAsMember($owner, $tenant)->post('/t/acme/performance/cycles', ['name' => 'H2', 'period_start' => '2026-07-01', 'period_end' => '2026-12-31',
            'rating_scale' => "Only one"])->assertSessionHasErrors('rating_scale');
        $this->post('/t/acme/performance/cycles', ['name' => 'H2', 'period_start' => '2026-07-01', 'period_end' => '2026-12-31',
            'rating_scale' => "Below\nMeets\nAbove", 'self_review' => '1', 'feedback_enabled' => '1', 'feedback_anonymous' => '1'])->assertSessionHasNoErrors();
        $cycle = $this->asTenant($tenant, fn () => ReviewCycle::firstOrFail());
        $this->assertSame([1 => 'Below', 2 => 'Meets', 3 => 'Above'], $cycle->scale());
        $this->post("/t/acme/performance/cycles/{$cycle->id}/launch")->assertSessionHasNoErrors();
        $review = $this->asTenant($tenant, fn () => PerformanceReview::where('employee_id', $emp->id)->firstOrFail());

        // Subject cannot request feedback on themself; manager can.
        $this->actingAsMember($empUser, $tenant)->post("/t/acme/performance/reviews/{$review->id}/feedback", ['employee_ids' => [$peer->id], 'relationship' => 'peer'])->assertForbidden();
        $this->actingAsMember($mgrUser, $tenant)->post("/t/acme/performance/reviews/{$review->id}/feedback", ['employee_ids' => [$peer->id, $emp->id], 'relationship' => 'peer'])->assertSessionHasNoErrors();
        $fb = $this->asTenant($tenant, fn () => ReviewFeedback::sole());
        $this->assertSame($peer->id, $fb->reviewer_employee_id, 'Subject is never asked about themself');
        Notification::assertSentTo($peerUser, InfoNotification::class, fn ($n) => $n->kind === 'feedback_requested');

        // Only the asked colleague can open / submit; rating limited to the cycle's scale.
        $this->actingAsMember($empUser, $tenant)->get("/t/acme/performance/feedback/{$fb->id}")->assertNotFound();
        $this->actingAsMember($peerUser, $tenant)->get('/t/acme/performance')->assertOk()->assertSee(__('performance.feedback.give'));
        $this->get("/t/acme/performance/feedback/{$fb->id}")->assertOk()->assertSee('Above');
        $this->post("/t/acme/performance/feedback/{$fb->id}", ['rating' => 5, 'strengths' => 'x'])->assertSessionHasErrors('rating');
        $this->post("/t/acme/performance/feedback/{$fb->id}", ['rating' => 3, 'strengths' => 'Great mentor to juniors'])->assertSessionHasNoErrors();
        $this->assertSame('submitted', $fb->fresh()->status);

        // Manager sees name; the subject sees nothing until complete, then anonymously.
        $this->actingAsMember($mgrUser, $tenant)->get("/t/acme/performance/reviews/{$review->id}")->assertSee('Great mentor to juniors')->assertSee('Pia');
        $this->actingAsMember($empUser, $tenant)->get("/t/acme/performance/reviews/{$review->id}")->assertDontSee('Great mentor to juniors');
        $this->post("/t/acme/performance/reviews/{$review->id}/self", ['self_rating' => 4, 'self_comments' => 'x'])->assertSessionHasErrors('self_rating');
        $this->post("/t/acme/performance/reviews/{$review->id}/self", ['self_rating' => 2, 'self_comments' => 'Did fine'])->assertSessionHasNoErrors();
        $this->actingAsMember($mgrUser, $tenant)->post("/t/acme/performance/reviews/{$review->id}/manager", ['manager_rating' => 3, 'manager_comments' => 'Good'])->assertSessionHasNoErrors();
        $this->actingAsMember($empUser, $tenant)->get("/t/acme/performance/reviews/{$review->id}")->assertSee('Great mentor to juniors')->assertDontSee('Pia')->assertSee('Above');
    }

    public function test_improvement_plan_lifecycle_and_access(): void
    {
        [$tenant, , $mgrUser, $empUser, $emp, $peerUser] = $this->setupTenant();
        $this->actingAsMember($peerUser, $tenant)->post('/t/acme/performance/pips', ['employee_id' => $emp->id, 'title' => 'x', 'reason' => 'x',
            'start_date' => '2026-12-01', 'end_date' => '2027-02-01'])->assertForbidden();

        $this->actingAsMember($mgrUser, $tenant)->post('/t/acme/performance/pips', ['employee_id' => $emp->id, 'title' => 'Delivery PIP', 'reason' => 'Missed deadlines',
            'start_date' => '2026-12-01', 'end_date' => '2027-02-01'])->assertRedirect();
        $plan = $this->asTenant($tenant, fn () => ImprovementPlan::sole());
        $this->post("/t/acme/performance/pips/{$plan->id}/objectives", ['objective' => 'Ship sprint goals on time', 'due_date' => '2027-01-15'])->assertSessionHasNoErrors();
        $this->post("/t/acme/performance/pips/{$plan->id}/checkins", ['checkin_date' => today()->toDateString(), 'notes' => 'Week 1 on track'])->assertSessionHasNoErrors();

        // Not visible to the employee until shared.
        $this->actingAsMember($empUser, $tenant)->get("/t/acme/performance/pips/{$plan->id}")->assertNotFound();
        $this->actingAsMember($peerUser, $tenant)->get("/t/acme/performance/pips/{$plan->id}")->assertNotFound();

        $this->actingAsMember($mgrUser, $tenant)->put("/t/acme/performance/pips/{$plan->id}", ['status' => 'active', 'end_date' => '2027-02-01', 'shared_with_employee' => '1'])->assertSessionHasNoErrors();
        Notification::assertSentTo($empUser, InfoNotification::class, fn ($n) => $n->kind === 'pip_shared');
        $this->put("/t/acme/performance/pips/{$plan->id}", ['status' => 'succeeded', 'end_date' => '2027-02-01', 'shared_with_employee' => '1'])->assertSessionHasErrors('outcome');

        $this->actingAsMember($empUser, $tenant)->get("/t/acme/performance/pips/{$plan->id}")->assertOk()->assertSee('Week 1 on track');
        $this->get('/t/acme/performance/pips')->assertOk()->assertSee('Delivery PIP');
        $this->post("/t/acme/performance/pips/{$plan->id}/checkins", ['checkin_date' => today()->toDateString(), 'notes' => 'self'])->assertForbidden();
        $this->post("/t/acme/performance/pips/{$plan->id}/acknowledge", ['employee_comments' => 'I will improve'])->assertSessionHasNoErrors();
        $this->assertNotNull($plan->fresh()->employee_acknowledged_at);
    }
}
