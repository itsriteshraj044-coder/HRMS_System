<?php

namespace Tests\Feature\Operations;

use App\Models\ComplianceItem;
use App\Models\Department;
use App\Models\HeadcountPlan;
use App\Models\SuccessionPlan;
use App\Models\TravelRequest;
use App\Models\Visitor;
use App\Notifications\Hr\RequestDecidedNotification;
use App\Notifications\Hr\RequestSubmittedNotification;
use App\Notifications\InfoNotification;
use App\Services\Modules\ModuleManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\EmployeeHelpers;
use Tests\TestCase;

class TravelPlanningTest extends TestCase
{
    use EmployeeHelpers, RefreshDatabase;

    protected bool $seed = true;

    private function setupTenant(string $slug = 'acme'): array
    {
        Notification::fake();
        Storage::fake(config('hrms.tenant_disk'));
        $result = $this->provision(['slug' => $slug, 'currency' => 'INR']);
        $tenant = $result->tenant;
        app(ModuleManager::class)->enable($tenant, ['travel', 'visitors', 'compliance', 'succession', 'workforce_planning', 'expenses', 'documents', 'performance', 'recruitment']);
        $mgrUser = $this->member($tenant, ['reporting_manager', 'employee']);
        $mgr = $this->employee($tenant, ['first_name' => 'Maya'], $mgrUser);
        $empUser = $this->member($tenant, ['employee']);
        $emp = $this->employee($tenant, ['first_name' => 'Eli', 'reporting_manager_id' => $mgr->id], $empUser);

        return [$result, $tenant, $mgrUser, $mgr, $empUser, $emp, $this->owner($result)];
    }

    public function test_travel_request_approval_advance_and_settlement(): void
    {
        [, $tenant, $mgrUser, , $empUser, , $owner] = $this->setupTenant();
        $base = ['purpose' => 'Client visit', 'from_place' => 'Pune', 'to_place' => 'Delhi', 'depart_on' => today()->addWeek()->toDateString(), 'return_on' => today()->addWeek()->addDays(2)->toDateString(), 'mode' => 'flight', 'currency' => 'INR'];
        $this->actingAsMember($empUser, $tenant)->post('/t/acme/travel', $base + ['estimated_cost' => '20000', 'advance' => '25000'])->assertSessionHasErrors('advance');
        $this->post('/t/acme/travel', $base + ['estimated_cost' => '20000', 'advance' => '10000'])->assertSessionHasNoErrors();
        Notification::assertSentTo($mgrUser, RequestSubmittedNotification::class);
        $t = $this->asTenant($tenant, fn () => TravelRequest::firstOrFail());
        $this->post("/t/acme/travel/{$t->public_id}/decision", ['decision' => 'approve'])->assertForbidden();

        $this->actingAsMember($mgrUser, $tenant)->get('/t/acme/travel')->assertOk()->assertSee('Client visit');
        $this->post("/t/acme/travel/{$t->public_id}/decision", ['decision' => 'approve'])->assertSessionHasNoErrors();
        Notification::assertSentTo($empUser, RequestDecidedNotification::class);
        $this->post("/t/acme/travel/{$t->public_id}/advance")->assertForbidden();

        $this->actingAsMember($owner, $tenant)->post("/t/acme/travel/{$t->public_id}/advance")->assertSessionHasNoErrors();
        $this->post("/t/acme/travel/{$t->public_id}/advance")->assertSessionHasErrors('action');
        $this->post("/t/acme/travel/{$t->public_id}/settle", ['actual_cost' => '8000'])->assertSessionHasNoErrors();
        $this->assertSame('completed', $t->fresh()->status);
        $this->actingAsMember($empUser, $tenant)->get('/t/acme/travel')->assertSee(__('travel.balance_recover', ['amount' => money(200000, 'INR')]));
        $this->post("/t/acme/travel/{$t->public_id}/cancel")->assertSessionHasErrors('action');
    }

    public function test_visitor_preregistration_check_in_notifies_host(): void
    {
        $this->travelTo(today()->setTime(6, 0)); // keep "in an hour" on the same workspace day
        [, $tenant, , , $empUser, $emp, $owner] = $this->setupTenant();
        $this->actingAsMember($empUser, $tenant)->post('/t/acme/visitors', ['name' => 'Priya', 'company' => 'Vendor Co', 'purpose' => 'Demo', 'expected_at' => now()->addHour()->format('Y-m-d\TH:i')])->assertSessionHasNoErrors();
        $v = $this->asTenant($tenant, fn () => Visitor::firstOrFail());
        $this->assertSame($emp->id, $v->host_employee_id, 'Employees can only host their own visitors');
        $this->post("/t/acme/visitors/{$v->id}/check-in")->assertForbidden();

        $this->actingAsMember($owner, $tenant)->get('/t/acme/visitors')->assertOk()->assertSee('Priya');
        $this->post("/t/acme/visitors/{$v->id}/check-in", ['badge_number' => 'V-7'])->assertSessionHasNoErrors();
        Notification::assertSentTo($empUser, InfoNotification::class, fn ($n) => $n->kind === 'visitor_arrived');
        $this->post("/t/acme/visitors/{$v->id}/check-in")->assertSessionHasErrors('action');
        $this->post("/t/acme/visitors/{$v->id}/check-out")->assertSessionHasNoErrors();
        $this->assertSame('checked_out', $v->fresh()->status);
    }

    public function test_compliance_completion_rolls_forward_and_reminds(): void
    {
        [, $tenant, , , $empUser, , $owner] = $this->setupTenant();
        $this->actingAsMember($owner, $tenant)->post('/t/acme/compliance', ['title' => 'Quarterly return', 'category' => 'statutory_filing', 'frequency' => 'quarterly',
            'due_on' => today()->addDays(3)->toDateString(), 'remind_days_before' => 7, 'owner_user_id' => $owner->id])->assertSessionHasNoErrors();
        $item = $this->asTenant($tenant, fn () => ComplianceItem::firstOrFail());
        $this->assertSame('due_soon', $item->state());

        Artisan::call('hrms:operations-tick');
        Notification::assertSentTo($owner, InfoNotification::class, fn ($n) => $n->kind === 'compliance_due');
        $this->assertNotNull($item->fresh()->reminded_at);

        $due = $item->due_on->copy();
        $this->post("/t/acme/compliance/{$item->id}/complete", ['completed_on' => today()->toDateString(), 'note' => 'Filed', 'evidence' => UploadedFile::fake()->createWithContent('ack.pdf', "%PDF-1.4\n%%EOF")])->assertSessionHasNoErrors();
        $item->refresh();
        $this->assertSame($due->addMonthsNoOverflow(3)->toDateString(), $item->due_on->toDateString());
        $this->assertNull($item->reminded_at);
        $log = $this->asTenant($tenant, fn () => $item->logs()->firstOrFail());
        $this->get("/t/acme/compliance/evidence/{$log->id}")->assertOk();
        $this->get('/t/acme/compliance')->assertOk()->assertSee(__('compliance.disclaimer'));

        $this->actingAsMember($empUser, $tenant)->get('/t/acme/compliance')->assertForbidden();
    }

    public function test_succession_and_workforce_planning(): void
    {
        [, $tenant, , $mgr, $empUser, $emp, $owner] = $this->setupTenant();
        $eng = $this->asTenant($tenant, function () use ($emp, $mgr) {
            $d = Department::create(['name' => 'Engineering', 'code' => 'ENG']);
            $emp->forceFill(['department_id' => $d->id])->save();
            $mgr->forceFill(['department_id' => $d->id])->save();

            return $d;
        });
        $this->actingAsMember($owner, $tenant)->post('/t/acme/succession', ['role_title' => 'Head of Engineering', 'incumbent_employee_id' => $mgr->id, 'risk_of_loss' => 'high', 'impact' => 'high'])->assertSessionHasNoErrors();
        $plan = $this->asTenant($tenant, fn () => SuccessionPlan::firstOrFail());
        $this->post("/t/acme/succession/{$plan->id}/successors", ['employee_id' => $mgr->id, 'readiness' => 'ready_now'])->assertSessionHasErrors('employee_id');
        $this->get('/t/acme/succession')->assertSee(__('planning.uncovered', ['count' => 1]));
        $this->post("/t/acme/succession/{$plan->id}/successors", ['employee_id' => $emp->id, 'readiness' => 'ready_now', 'development_notes' => 'Lead a team'])->assertSessionHasNoErrors();
        $this->get('/t/acme/succession')->assertOk()->assertSee('Eli')->assertDontSee(__('planning.uncovered', ['count' => 1]));

        $this->post('/t/acme/workforce', ['period' => 'FY2027', 'department_id' => $eng->id, 'planned_headcount' => 5, 'currency' => 'INR', 'budget' => '5000000'])->assertRedirect();
        $this->post('/t/acme/workforce', ['period' => 'FY2027', 'department_id' => $eng->id, 'planned_headcount' => 6])->assertRedirect();
        $this->assertSame(1, $this->asTenant($tenant, fn () => HeadcountPlan::count()), 'Same period+department updates the line');
        $this->get('/t/acme/workforce?period=FY2027')->assertOk()->assertSee('Engineering')->assertSee('+4');

        $this->actingAsMember($empUser, $tenant)->get('/t/acme/succession')->assertForbidden();
        $this->get('/t/acme/workforce')->assertForbidden();
    }

    public function test_isolation(): void
    {
        [, $tenantA, , , $empUser, $emp, $ownerA] = $this->setupTenant('acme');
        $this->actingAsMember($empUser, $tenantA)->post('/t/acme/travel', ['purpose' => 'x', 'from_place' => 'a', 'to_place' => 'b', 'depart_on' => today()->toDateString(), 'return_on' => today()->toDateString(), 'mode' => 'car', 'currency' => 'INR']);
        $t = $this->asTenant($tenantA, fn () => TravelRequest::firstOrFail());
        $item = $this->asTenant($tenantA, fn () => ComplianceItem::create(['title' => 'A item', 'category' => 'audit', 'due_on' => today()]));
        auth()->logout();
        $resultB = $this->provision(['slug' => 'beta']);
        app(ModuleManager::class)->enable($resultB->tenant, ['travel', 'compliance', 'expenses', 'documents', 'succession', 'performance']);
        $this->actingAsMember($this->owner($resultB), $resultB->tenant);
        $this->post("/t/beta/travel/{$t->public_id}/advance")->assertNotFound();
        $this->get("/t/beta/compliance/{$item->id}")->assertNotFound();
        $this->post('/t/beta/succession', ['role_title' => 'x', 'incumbent_employee_id' => $emp->id, 'risk_of_loss' => 'low', 'impact' => 'low'])->assertSessionHasErrors('incumbent_employee_id');
    }
}
