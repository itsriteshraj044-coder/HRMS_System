<?php

namespace Tests\Feature\Customisation;

use App\Models\CustomField;
use App\Models\Department;
use App\Models\Form;
use App\Models\FormSubmission;
use App\Models\HrLetter;
use App\Models\LetterTemplate;
use App\Models\Workflow;
use App\Models\WorkflowInstance;
use App\Models\WorkflowStep;
use App\Notifications\Hr\RequestDecidedNotification;
use App\Notifications\Hr\RequestSubmittedNotification;
use App\Notifications\InfoNotification;
use App\Services\Modules\ModuleManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\EmployeeHelpers;
use Tests\TestCase;

class CustomisationTest extends TestCase
{
    use EmployeeHelpers, RefreshDatabase;

    protected bool $seed = true;

    private function setupTenant(string $slug = 'acme'): array
    {
        Notification::fake();
        $result = $this->provision(['slug' => $slug, 'currency' => 'INR']);
        $tenant = $result->tenant;
        app(ModuleManager::class)->enable($tenant, ['workflows', 'hr_letters', 'reports', 'documents', 'leave', 'attendance']);
        $owner = $this->owner($result);
        $mgrUser = $this->member($tenant, ['reporting_manager', 'employee']);
        $mgr = $this->employee($tenant, ['first_name' => 'Maya'], $mgrUser);
        $empUser = $this->member($tenant, ['employee']);
        $emp = $this->employee($tenant, ['first_name' => 'Eli', 'last_name' => 'Stone', 'reporting_manager_id' => $mgr->id], $empUser);

        return [$result, $tenant, $owner, $mgrUser, $mgr, $empUser, $emp];
    }

    public function test_custom_fields_on_employee_records(): void
    {
        [, $tenant, $owner, , , $empUser, $emp] = $this->setupTenant();
        $this->actingAsMember($owner, $tenant)->post('/t/acme/custom-fields', ['label' => 'T-shirt size', 'type' => 'select', 'options' => "S\nM\nL", 'is_required' => '1', 'visible_to_employee' => '1'])->assertSessionHasNoErrors();
        $this->post('/t/acme/custom-fields', ['label' => 'Internal rating', 'type' => 'number'])->assertSessionHasNoErrors();
        $this->post('/t/acme/custom-fields', ['label' => 'Bad', 'type' => 'select', 'options' => 'Only'])->assertSessionHasErrors('options');
        $this->assertSame('t_shirt_size', $this->asTenant($tenant, fn () => CustomField::orderBy('id')->firstOrFail()->key));

        $base = ['first_name' => 'Eli', 'last_name' => 'Stone', 'employment_type' => 'full_time', 'date_of_joining' => $emp->date_of_joining->toDateString()];
        $this->put("/t/acme/employees/{$emp->public_id}", $base + ['custom' => ['t_shirt_size' => 'XXL']])->assertSessionHasErrors('custom.t_shirt_size');
        $this->put("/t/acme/employees/{$emp->public_id}", $base + ['custom' => ['t_shirt_size' => 'M', 'internal_rating' => '4.5']])->assertSessionHasNoErrors();
        $this->get("/t/acme/employees/{$emp->public_id}")->assertOk()->assertSee('T-shirt size')->assertSee('4.5');
        $this->get("/t/acme/employees/{$emp->public_id}/edit")->assertOk()->assertSee('T-shirt size');

        // The employee sees only fields marked visible to them.
        $this->actingAsMember($empUser, $tenant)->get("/t/acme/employees/{$emp->public_id}")->assertOk()->assertSee('T-shirt size')->assertDontSee('Internal rating');
        $this->get('/t/acme/custom-fields')->assertForbidden();
    }

    public function test_multi_step_workflow_on_a_form(): void
    {
        [, $tenant, $owner, $mgrUser, , $empUser, $emp] = $this->setupTenant();
        $this->actingAsMember($owner, $tenant)->post('/t/acme/workflows', ['name' => 'Two-step'])->assertRedirect();
        $wf = $this->asTenant($tenant, fn () => Workflow::firstOrFail());
        $this->post("/t/acme/workflows/{$wf->id}/steps", ['name' => 'Manager', 'approver_type' => 'manager'])->assertSessionHasNoErrors();
        $this->post("/t/acme/workflows/{$wf->id}/steps", ['name' => 'HR', 'approver_type' => 'user', 'approver_user_id' => $owner->id])->assertSessionHasNoErrors();
        $this->assertSame(2, $this->asTenant($tenant, fn () => WorkflowStep::count()));

        $this->post('/t/acme/forms', ['title' => 'Equipment request', 'status' => 'published', 'workflow_id' => $wf->id, 'allow_multiple' => '1', 'fields' => [
            ['label' => 'Item', 'type' => 'select', 'options' => "Monitor\nKeyboard", 'required' => '1'],
            ['label' => 'Reason', 'type' => 'textarea'],
            ['label' => 'Urgent', 'type' => 'checkbox'],
        ]])->assertRedirect();
        $form = $this->asTenant($tenant, fn () => Form::firstOrFail());
        $this->assertSame(['item', 'reason', 'urgent'], array_column($form->fields, 'key'));

        $this->actingAsMember($empUser, $tenant)->get('/t/acme/forms')->assertOk()->assertSee('Equipment request');
        $this->post("/t/acme/forms/{$form->public_id}/submit", ['answers' => ['item' => 'Laptop']])->assertSessionHasErrors('answers.item');
        $this->post("/t/acme/forms/{$form->public_id}/submit", ['answers' => ['item' => 'Monitor', 'reason' => 'Eye strain', 'urgent' => '1']])->assertSessionHasNoErrors()->assertRedirect();
        $sub = $this->asTenant($tenant, fn () => FormSubmission::firstOrFail());
        $instance = $this->asTenant($tenant, fn () => WorkflowInstance::firstOrFail());
        $this->assertSame(1, $instance->current_position);
        Notification::assertSentTo($mgrUser, RequestSubmittedNotification::class);
        // Requester cannot approve their own request.
        $this->post("/t/acme/approvals/{$instance->id}/act", ['decision' => 'approve'])->assertSessionHasErrors('workflow');

        // The owner is not the step-1 approver yet.
        $this->actingAsMember($owner, $tenant)->post("/t/acme/approvals/{$instance->id}/act", ['decision' => 'approve'])->assertSessionHasErrors('workflow');

        $this->actingAsMember($mgrUser, $tenant)->get('/t/acme/approvals/inbox')->assertOk()->assertSee('Equipment request');
        $this->get("/t/acme/forms/submissions/{$sub->public_id}")->assertOk()->assertSee('Eye strain');
        $this->post("/t/acme/approvals/{$instance->id}/act", ['decision' => 'approve'])->assertRedirect();
        $this->assertSame(2, $instance->fresh()->current_position);
        Notification::assertSentTo($owner, RequestSubmittedNotification::class);

        $this->actingAsMember($owner, $tenant)->post("/t/acme/approvals/{$instance->id}/act", ['decision' => 'reject'])->assertSessionHasErrors('comment');
        $this->post("/t/acme/approvals/{$instance->id}/act", ['decision' => 'approve', 'comment' => 'Ordered'])->assertRedirect();
        $this->assertSame('approved', $instance->fresh()->status);
        $this->assertSame('approved', $sub->fresh()->status);
        Notification::assertSentTo($empUser, RequestDecidedNotification::class);
        $csv = $this->get("/t/acme/forms/{$form->public_id}/submissions?format=csv");
        $this->assertStringContainsString('Eye strain', $csv->streamedContent());

        // Form fields lock once submissions exist.
        $this->put("/t/acme/forms/{$form->public_id}", ['title' => 'Equipment request', 'status' => 'published', 'workflow_id' => $wf->id, 'allow_multiple' => '1', 'fields' => [['label' => 'Changed', 'type' => 'text']]])->assertRedirect();
        $this->assertSame('item', $form->fresh()->fields[0]['key']);

        // Withdrawing a pending request.
        $this->actingAsMember($empUser, $tenant)->post("/t/acme/forms/{$form->public_id}/submit", ['answers' => ['item' => 'Keyboard']]);
        $second = $this->asTenant($tenant, fn () => WorkflowInstance::where('status', 'pending')->firstOrFail());
        $this->post("/t/acme/approvals/{$second->id}/cancel")->assertSessionHasNoErrors();
        $this->assertSame('withdrawn', $this->asTenant($tenant, fn () => FormSubmission::find($second->subject_id)->status));
    }

    public function test_step_without_approver_falls_back_to_workflow_managers(): void
    {
        [, $tenant, $owner, $mgrUser] = $this->setupTenant();
        $wf = $this->asTenant($tenant, function () {
            $w = Workflow::create(['name' => 'Manager only']);
            WorkflowStep::create(['workflow_id' => $w->id, 'position' => 1, 'name' => 'Manager', 'approver_type' => 'manager']);

            return $w;
        });
        $form = $this->asTenant($tenant, fn () => Form::create(['title' => 'Note', 'status' => 'published', 'workflow_id' => $wf->id, 'fields' => [['key' => 'text', 'label' => 'Text', 'type' => 'text', 'required' => true]]]));
        // Maya has no manager: the owner (workflows.manage) gets it.
        $this->actingAsMember($mgrUser, $tenant)->post("/t/acme/forms/{$form->public_id}/submit", ['answers' => ['text' => 'hi']])->assertRedirect();
        $instance = $this->asTenant($tenant, fn () => WorkflowInstance::firstOrFail());
        $this->actingAsMember($owner, $tenant)->get('/t/acme/approvals/inbox')->assertSee('Note');
        $this->post("/t/acme/approvals/{$instance->id}/act", ['decision' => 'approve'])->assertRedirect();
        $this->assertSame('approved', $instance->fresh()->status);
    }

    public function test_hr_letter_request_approval_issue_and_pdf(): void
    {
        [, $tenant, $owner, $mgrUser, , $empUser, $emp] = $this->setupTenant();
        $this->asTenant($tenant, fn () => CustomField::create(['key' => 'passport_name', 'label' => 'Name on passport', 'type' => 'text']));
        $this->actingAsMember($owner, $tenant)->post('/t/acme/letters/templates', ['name' => 'Address proof', 'category' => 'address', 'body' => 'Dear {{unknown.thing}}'])->assertSessionHasErrors('body');
        $wf = $this->asTenant($tenant, function () {
            $w = Workflow::create(['name' => 'Manager OK']);
            WorkflowStep::create(['workflow_id' => $w->id, 'position' => 1, 'name' => 'Manager', 'approver_type' => 'manager']);

            return $w;
        });
        $this->post('/t/acme/letters/templates', ['name' => 'Address proof', 'category' => 'address', 'is_requestable' => '1', 'workflow_id' => $wf->id,
            'body' => "Ref {{letter.number}}\nThis certifies that {{employee.name}} ({{employee.code}}) works at {{company.name}}. Passport: {{custom.passport_name}}."])->assertSessionHasNoErrors();
        $tpl = $this->asTenant($tenant, fn () => LetterTemplate::firstOrFail());

        $this->actingAsMember($empUser, $tenant)->post('/t/acme/letters/request', ['letter_template_id' => $tpl->id, 'purpose' => 'Bank account'])->assertSessionHasNoErrors();
        $letter = $this->asTenant($tenant, fn () => HrLetter::firstOrFail());
        $this->assertSame('pending_approval', $letter->status);
        $this->get("/t/acme/letters/{$letter->public_id}/pdf")->assertNotFound();

        $instance = $this->asTenant($tenant, fn () => WorkflowInstance::firstOrFail());
        $this->actingAsMember($mgrUser, $tenant)->post("/t/acme/approvals/{$instance->id}/act", ['decision' => 'approve'])->assertRedirect();
        $this->assertSame('requested', $letter->fresh()->status);
        $this->get("/t/acme/letters/{$letter->public_id}")->assertNotFound();

        $this->actingAsMember($owner, $tenant)->get('/t/acme/letters')->assertSee('Bank account');
        $this->get("/t/acme/letters/compose?letter={$letter->public_id}")->assertOk()->assertSee('This certifies that Eli Stone');
        $this->post('/t/acme/letters/issue', ['letter' => $letter->public_id, 'employee_id' => $emp->id, 'letter_template_id' => $tpl->id, 'title' => 'Address proof',
            'body' => "Ref {{letter.number}}\nThis certifies that Eli Stone works here.", 'visible_to_employee' => '1'])->assertRedirect();
        $letter->refresh();
        $this->assertSame('issued', $letter->status);
        $this->assertMatchesRegularExpression('/^LTR-\d{4}-000001$/', $letter->number);
        $this->assertStringContainsString('Ref '.$letter->number, $letter->body);
        Notification::assertSentTo($empUser, InfoNotification::class, fn ($n) => $n->kind === 'letter_issued');

        $this->actingAsMember($empUser, $tenant)->get("/t/acme/letters/{$letter->public_id}")->assertOk()->assertSee('works here');
        $pdf = $this->get("/t/acme/letters/{$letter->public_id}/pdf");
        $pdf->assertOk();
        $this->assertStringStartsWith('%PDF', $pdf->getContent());
        $this->actingAsMember($mgrUser, $tenant)->get("/t/acme/letters/{$letter->public_id}")->assertNotFound();
        $this->get('/t/acme/letters/templates')->assertForbidden();
    }

    public function test_reports_scope_builder_and_csv(): void
    {
        [, $tenant, $owner, $mgrUser, $mgr, , $emp] = $this->setupTenant();
        $other = $this->employee($tenant, ['first_name' => 'Ola']);
        $this->asTenant($tenant, function () use ($emp, $mgr) {
            $d = Department::create(['name' => 'Sales', 'code' => 'SAL']);
            $emp->forceFill(['department_id' => $d->id])->save();
            $mgr->forceFill(['department_id' => $d->id])->save();
            CustomField::create(['key' => 'shirt', 'label' => 'Shirt', 'type' => 'text']);
        });
        app(\App\Services\Customisation\CustomFieldService::class);
        $this->asTenant($tenant, fn () => app(\App\Services\Customisation\CustomFieldService::class)->save('employee', $emp->id, ['shirt' => 'M']));

        $this->actingAsMember($owner, $tenant)->get('/t/acme/reports')->assertOk()->assertSee(__('reports.catalogue.headcount')[0]);
        $this->get('/t/acme/reports/headcount?by=department')->assertOk()->assertSee('Sales');
        $this->get('/t/acme/reports/movement?from='.today()->subYears(2)->toDateString().'&to='.today()->toDateString())->assertOk()->assertSee(__('reports.attrition'));
        $this->get('/t/acme/reports/analytics')->assertOk()->assertSee(__('reports.kpi.headcount'));
        $this->get('/t/acme/reports/payroll')->assertNotFound();
        $this->get('/t/acme/reports/builder?columns[]=display_name&columns[]=custom:shirt')->assertOk()->assertSee('Eli Stone')->assertSee('Ola');
        $csv = $this->get('/t/acme/reports/builder?columns[]=display_name&columns[]=custom:shirt&format=csv');
        $this->assertStringContainsString('"Eli Stone",M', $csv->streamedContent());
        $this->post('/t/acme/reports/builder', ['name' => 'Shirts', 'columns' => ['display_name', 'custom:shirt'], 'status' => 'current', 'is_shared' => '1'])->assertRedirect();

        // Manager: team scope only, and cannot export (no reports.export).
        $this->actingAsMember($mgrUser, $tenant)->get('/t/acme/reports/builder?columns[]=display_name')->assertOk()->assertSee('Eli Stone')->assertDontSee('Ola');
        $this->get('/t/acme/reports/builder?format=csv')->assertForbidden();
        $this->get('/t/acme/reports')->assertSee('Shirts');
    }

    public function test_dashboard_layout_preferences(): void
    {
        [, $tenant, $owner] = $this->setupTenant();
        $this->actingAsMember($owner, $tenant)->get('/t/acme/dashboard/customize')->assertOk();
        $this->post('/t/acme/dashboard/customize', ['order' => ['people', 'approvals', 'my_day'], 'visible' => ['approvals', 'my_day']])->assertRedirect('/t/acme/dashboard');
        $pref = $this->asTenant($tenant, fn () => \App\Models\UserPreference::firstOrFail());
        $this->assertSame(['people'], $pref->value['hidden']);
        $this->get('/t/acme/dashboard')->assertOk();
    }

    public function test_customisation_isolation(): void
    {
        [, $tenantA, $ownerA, , , , $emp] = $this->setupTenant('acme');
        $wf = $this->asTenant($tenantA, fn () => Workflow::create(['name' => 'A wf']));
        $tpl = $this->asTenant($tenantA, fn () => LetterTemplate::create(['name' => 'A tpl', 'category' => 'custom', 'body' => 'x', 'is_requestable' => true]));
        auth()->logout();
        $resultB = $this->provision(['slug' => 'beta']);
        app(ModuleManager::class)->enable($resultB->tenant, ['workflows', 'hr_letters', 'reports']);
        $this->actingAsMember($this->owner($resultB), $resultB->tenant);
        $this->get("/t/beta/workflows/{$wf->id}")->assertNotFound();
        $this->post('/t/beta/forms', ['title' => 'x', 'status' => 'draft', 'workflow_id' => $wf->id, 'fields' => [['label' => 'a', 'type' => 'text']]])->assertSessionHasErrors('workflow_id');
        $this->post('/t/beta/letters/issue', ['employee_id' => $emp->id, 'title' => 'x', 'body' => 'x'])->assertSessionHasErrors('employee_id');
        $this->get('/t/beta/reports/builder?columns[]=display_name')->assertOk()->assertDontSee($emp->display_name);
    }
}
