<?php

namespace Tests\Feature\Operations;

use App\Models\AuditLog;
use App\Models\DisciplinaryCase;
use App\Models\Grievance;
use App\Models\Recognition;
use App\Models\Suggestion;
use App\Models\Survey;
use App\Models\SurveyResponse;
use App\Notifications\InfoNotification;
use App\Services\Modules\ModuleManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\EmployeeHelpers;
use Tests\TestCase;

class EngagementRelationsTest extends TestCase
{
    use EmployeeHelpers, RefreshDatabase;

    protected bool $seed = true;

    private function setupTenant(string $slug = 'acme'): array
    {
        Notification::fake();
        $result = $this->provision(['slug' => $slug]);
        $tenant = $result->tenant;
        app(ModuleManager::class)->enable($tenant, ['engagement', 'surveys', 'grievances', 'disciplinary']);
        $mgrUser = $this->member($tenant, ['reporting_manager', 'employee']);
        $mgr = $this->employee($tenant, ['first_name' => 'Maya'], $mgrUser);
        $empUser = $this->member($tenant, ['employee']);
        $emp = $this->employee($tenant, ['first_name' => 'Eli', 'reporting_manager_id' => $mgr->id, 'date_of_birth' => today()->addDays(3)->subYears(30)->toDateString()], $empUser);
        $otherUser = $this->member($tenant, ['employee']);
        $other = $this->employee($tenant, ['first_name' => 'Ola'], $otherUser);

        return [$result, $tenant, $mgrUser, $mgr, $empUser, $emp, $otherUser, $other, $this->owner($result)];
    }

    public function test_recognition_celebrations_and_suggestions(): void
    {
        [, $tenant, , , $empUser, $emp, $otherUser, $other, $owner] = $this->setupTenant();
        $this->actingAsMember($empUser, $tenant)->post('/t/acme/engagement/recognitions', ['to_employee_id' => $other->id, 'badge' => 'team_player', 'message' => 'Thanks for the help'])->assertSessionHasNoErrors();
        Notification::assertSentTo($otherUser, InfoNotification::class, fn ($n) => $n->kind === 'recognition');
        $this->post('/t/acme/engagement/recognitions', ['to_employee_id' => $emp->id, 'badge' => 'thank_you', 'message' => 'Me'])->assertSessionHasErrors('to_employee_id');
        $this->get('/t/acme/engagement')->assertOk()->assertSee('Thanks for the help')->assertSee(__('engagement.birthday'));

        $this->post('/t/acme/engagement/suggestions', ['title' => 'Standing desks', 'body' => 'Please', 'anonymous' => '1'])->assertSessionHasNoErrors();
        $s = $this->asTenant($tenant, fn () => Suggestion::firstOrFail());
        $this->assertNull($s->employee_id, 'Anonymous suggestions do not store the author');
        $this->put("/t/acme/engagement/suggestions/{$s->id}", ['status' => 'planned'])->assertForbidden();
        $this->actingAsMember($owner, $tenant)->put("/t/acme/engagement/suggestions/{$s->id}", ['status' => 'planned', 'response' => 'Ordering in Q1'])->assertSessionHasNoErrors();
        $this->actingAsMember($otherUser, $tenant)->get('/t/acme/engagement/suggestions')->assertSee('Standing desks')->assertSee('Ordering in Q1');
        $r = $this->asTenant($tenant, fn () => Recognition::firstOrFail());
        $this->delete("/t/acme/engagement/recognitions/{$r->id}")->assertForbidden();
    }

    public function test_anonymous_survey_one_response_and_hidden_small_results(): void
    {
        [, $tenant, $mgrUser, , $empUser, , $otherUser, , $owner] = $this->setupTenant();
        $this->actingAsMember($owner, $tenant)->post('/t/acme/surveys', ['title' => 'Pulse', 'is_anonymous' => '1'])->assertRedirect();
        $survey = $this->asTenant($tenant, fn () => Survey::firstOrFail());
        $this->post("/t/acme/surveys/{$survey->public_id}/status", ['status' => 'open'])->assertSessionHasErrors('action');
        $this->post("/t/acme/surveys/{$survey->public_id}/questions", ['type' => 'rating', 'label' => 'How happy are you?', 'is_required' => '1'])->assertSessionHasNoErrors();
        $this->post("/t/acme/surveys/{$survey->public_id}/questions", ['type' => 'single', 'label' => 'Team?', 'options' => "Eng\nSales"])->assertSessionHasNoErrors();
        $this->post("/t/acme/surveys/{$survey->public_id}/questions", ['type' => 'nps', 'label' => 'Recommend us?', 'is_required' => '1'])->assertSessionHasNoErrors();
        $this->post("/t/acme/surveys/{$survey->public_id}/status", ['status' => 'open', 'notify' => '1'])->assertSessionHasNoErrors();
        Notification::assertSentTo($empUser, InfoNotification::class, fn ($n) => $n->kind === 'survey_open');
        $qs = $this->asTenant($tenant, fn () => $survey->questions()->orderBy('sort_order')->get());
        [$q1, $q2, $q3] = [$qs[0]->id, $qs[1]->id, $qs[2]->id];

        $this->actingAsMember($empUser, $tenant)->post("/t/acme/surveys/{$survey->public_id}/respond", ['answers' => [$q2 => 'Eng']])->assertSessionHasErrors("answers.$q1");
        $this->post("/t/acme/surveys/{$survey->public_id}/respond", ['answers' => [$q1 => 4, $q2 => 'Hacker', $q3 => 10]])->assertSessionHasNoErrors();
        $this->post("/t/acme/surveys/{$survey->public_id}/respond", ['answers' => [$q1 => 1, $q3 => 0]])->assertSessionHasErrors('answers');
        $resp = $this->asTenant($tenant, fn () => SurveyResponse::firstOrFail());
        $this->assertNull($resp->employee_id, 'Anonymous responses never store the employee');
        $this->assertSame(1, $this->asTenant($tenant, fn () => $resp->answers()->count() === 2 ? 1 : 0), 'Invalid choice ignored on optional question');

        $this->actingAsMember($owner, $tenant)->get("/t/acme/surveys/{$survey->public_id}/results")->assertOk()->assertSee(__('surveys.hidden', ['min' => 3]));
        $this->actingAsMember($otherUser, $tenant)->post("/t/acme/surveys/{$survey->public_id}/respond", ['answers' => [$q1 => 2, $q3 => 5]]);
        $this->actingAsMember($mgrUser, $tenant)->post("/t/acme/surveys/{$survey->public_id}/respond", ['answers' => [$q1 => 3, $q3 => 9]]);
        // eNPS: promoters 2 (10, 9), detractors 1 (5) of 3 → 33.
        $this->actingAsMember($owner, $tenant)->get("/t/acme/surveys/{$survey->public_id}/results")->assertOk()->assertSee(__('surveys.average', ['avg' => '3.00']))->assertSee('Score 33', false);
        $this->actingAsMember($empUser, $tenant)->get("/t/acme/surveys/{$survey->public_id}/results")->assertForbidden();
    }

    public function test_grievances_are_confidential_and_access_is_audited(): void
    {
        [, $tenant, $mgrUser, , $empUser, , , , $owner] = $this->setupTenant();
        $this->actingAsMember($empUser, $tenant)->post('/t/acme/grievances', ['category' => 'manager', 'subject' => 'Unfair shifts', 'description' => 'Details…', 'against' => 'Maya'])->assertRedirect();
        $g = $this->asTenant($tenant, fn () => Grievance::firstOrFail());
        $this->assertMatchesRegularExpression('/^GRV-\d{4}-000001$/', $g->number);

        // The manager (named in it) cannot see it.
        $this->actingAsMember($mgrUser, $tenant)->get("/t/acme/grievances/{$g->public_id}")->assertNotFound();
        $this->get('/t/acme/grievances')->assertOk()->assertDontSee('Unfair shifts');

        $this->actingAsMember($owner, $tenant)->get("/t/acme/grievances/{$g->public_id}")->assertOk()->assertSee('Unfair shifts');
        $this->assertTrue($this->asTenant($tenant, fn () => AuditLog::where('event', 'grievance.viewed')->exists()));
        $this->post("/t/acme/grievances/{$g->public_id}/notes", ['body' => 'Spoke to witnesses', 'internal' => '1'])->assertSessionHasNoErrors();
        $this->post("/t/acme/grievances/{$g->public_id}/notes", ['body' => 'We are looking into it'])->assertSessionHasNoErrors();
        Notification::assertSentTo($empUser, InfoNotification::class, fn ($n) => $n->kind === 'grievance_update');
        $this->put("/t/acme/grievances/{$g->public_id}", ['status' => 'resolved'])->assertSessionHasErrors('resolution');
        $this->put("/t/acme/grievances/{$g->public_id}", ['status' => 'resolved', 'resolution' => 'Rota changed', 'assigned_user_id' => $owner->id])->assertSessionHasNoErrors();

        $this->actingAsMember($empUser, $tenant)->get("/t/acme/grievances/{$g->public_id}")->assertOk()->assertSee('We are looking into it')->assertDontSee('Spoke to witnesses')->assertSee('Rota changed');
        $this->put("/t/acme/grievances/{$g->public_id}", ['status' => 'closed'])->assertForbidden();
    }

    public function test_disciplinary_scope_sharing_and_acknowledgement(): void
    {
        [, $tenant, $mgrUser, , $empUser, $emp, $otherUser, $other, $owner] = $this->setupTenant();
        $this->actingAsMember($owner, $tenant)->post('/t/acme/disciplinary', ['employee_id' => $emp->id, 'type' => 'written_warning', 'incident_date' => today()->toDateString(), 'title' => 'Repeated lateness', 'description' => 'Late 5 times'])
            ->assertRedirect();
        $case = $this->asTenant($tenant, fn () => DisciplinaryCase::firstOrFail());

        $this->actingAsMember($empUser, $tenant)->get("/t/acme/disciplinary/{$case->public_id}")->assertNotFound();
        $this->actingAsMember($mgrUser, $tenant)->get("/t/acme/disciplinary/{$case->public_id}")->assertOk(); // team scope
        $this->post('/t/acme/disciplinary', ['employee_id' => $emp->id, 'type' => 'other', 'incident_date' => today()->toDateString(), 'title' => 'x', 'description' => 'x'])->assertForbidden();
        $this->actingAsMember($otherUser, $tenant)->get('/t/acme/disciplinary')->assertOk()->assertDontSee('Repeated lateness');
        $this->get("/t/acme/disciplinary/{$case->public_id}")->assertNotFound();

        $this->actingAsMember($owner, $tenant)->put("/t/acme/disciplinary/{$case->public_id}", ['status' => 'action_taken', 'outcome' => 'Written warning issued', 'shared_with_employee' => '1'])->assertSessionHasNoErrors();
        Notification::assertSentTo($empUser, InfoNotification::class, fn ($n) => $n->kind === 'disciplinary_shared');
        $this->actingAsMember($empUser, $tenant)->get("/t/acme/disciplinary/{$case->public_id}")->assertOk()->assertSee('Written warning issued');
        $this->post("/t/acme/disciplinary/{$case->public_id}/acknowledge", ['employee_response' => 'Traffic issues; will improve'])->assertSessionHasNoErrors();
        $this->assertNotNull($case->fresh()->employee_acknowledged_at);
        $this->put("/t/acme/disciplinary/{$case->public_id}", ['status' => 'closed'])->assertForbidden();
    }
}
