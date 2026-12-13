<?php

namespace Tests\Feature\Operations;

use App\Models\Announcement;
use App\Models\Asset;
use App\Models\Department;
use App\Models\Document;
use App\Models\Ticket;
use App\Models\TicketCategory;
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

class WorkplaceTest extends TestCase
{
    use EmployeeHelpers, RefreshDatabase;

    protected bool $seed = true;

    private function pdf(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('policy.pdf', "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF");
    }

    private function setupTenant(string $slug = 'acme'): array
    {
        Notification::fake();
        Storage::fake(config('hrms.tenant_disk'));
        $result = $this->provision(['slug' => $slug, 'currency' => 'INR']);
        $tenant = $result->tenant;
        app(ModuleManager::class)->enable($tenant, ['assets', 'documents', 'helpdesk', 'announcements']);
        $empUser = $this->member($tenant, ['employee']);
        $emp = $this->employee($tenant, ['first_name' => 'Eli'], $empUser);
        $otherUser = $this->member($tenant, ['employee']);
        $other = $this->employee($tenant, ['first_name' => 'Ola'], $otherUser);

        return [$result, $tenant, $empUser, $emp, $otherUser, $other, $this->owner($result)];
    }

    public function test_asset_register_assign_acknowledge_return(): void
    {
        [, $tenant, $empUser, $emp, $otherUser, , $owner] = $this->setupTenant();
        $this->actingAsMember($owner, $tenant)->post('/t/acme/assets', ['tag' => 'LT-001', 'name' => 'ThinkPad T14', 'category' => 'Laptop', 'serial_number' => 'SN123',
            'currency' => 'INR', 'cost' => '95000', 'condition' => 'new'])->assertSessionHasNoErrors();
        $asset = $this->asTenant($tenant, fn () => Asset::firstOrFail());
        $this->assertSame(9500000, $asset->cost_minor);
        $this->post('/t/acme/assets', ['tag' => 'LT-001', 'name' => 'Dup', 'condition' => 'good'])->assertSessionHasErrors('tag');

        $this->post("/t/acme/assets/{$asset->public_id}/assign", ['employee_id' => $emp->id, 'assigned_on' => today()->toDateString()])->assertSessionHasNoErrors();
        $this->assertSame('assigned', $asset->fresh()->status);
        Notification::assertSentTo($empUser, InfoNotification::class, fn ($n) => $n->kind === 'asset_assigned');
        $this->post("/t/acme/assets/{$asset->public_id}/assign", ['employee_id' => $emp->id, 'assigned_on' => today()->toDateString()])->assertSessionHasErrors('employee_id');

        $this->actingAsMember($empUser, $tenant)->get('/t/acme/assets')->assertOk()->assertSee('ThinkPad T14');
        $assignment = $this->asTenant($tenant, fn () => $asset->assignments()->firstOrFail());
        $this->post("/t/acme/assets/assignments/{$assignment->id}/acknowledge")->assertSessionHasNoErrors();
        $this->assertTrue($assignment->fresh()->acknowledged);
        $this->post('/t/acme/assets', ['tag' => 'X', 'name' => 'X', 'condition' => 'good'])->assertForbidden();
        $this->actingAsMember($otherUser, $tenant)->get("/t/acme/assets/{$asset->public_id}")->assertForbidden();
        $this->post("/t/acme/assets/assignments/{$assignment->id}/acknowledge")->assertNotFound();

        $this->actingAsMember($owner, $tenant)->post("/t/acme/assets/{$asset->public_id}/return", ['returned_on' => today()->toDateString(), 'condition' => 'damaged'])->assertSessionHasNoErrors();
        $this->assertSame('maintenance', $asset->fresh()->status);
        $this->assertNotNull($assignment->fresh()->returned_on);
    }

    public function test_documents_policy_acknowledgement_versions_and_privacy(): void
    {
        [, $tenant, $empUser, $emp, $otherUser, $other, $owner] = $this->setupTenant();
        $this->actingAsMember($owner, $tenant)->post('/t/acme/documents', ['title' => 'Code of conduct', 'category' => 'policy', 'requires_acknowledgement' => '1', 'file' => $this->pdf()])
            ->assertSessionHasNoErrors();
        $this->post('/t/acme/documents', ['title' => 'Bad', 'category' => 'policy', 'file' => UploadedFile::fake()->createWithContent('x.pdf', '<?php phpinfo();')])->assertSessionHasErrors('file');
        $policy = $this->asTenant($tenant, fn () => Document::firstOrFail());
        // Private employee document, hidden from the employee.
        $this->post('/t/acme/documents', ['employee_id' => $emp->id, 'title' => 'Background check', 'category' => 'other', 'file' => $this->pdf()])->assertSessionHasNoErrors();
        $hidden = $this->asTenant($tenant, fn () => Document::where('title', 'Background check')->firstOrFail());
        $this->assertFalse($hidden->visible_to_employee);
        $this->post('/t/acme/documents', ['employee_id' => $emp->id, 'title' => 'Offer letter', 'category' => 'contract', 'visible_to_employee' => '1', 'file' => $this->pdf()]);
        Notification::assertSentTo($empUser, InfoNotification::class, fn ($n) => $n->kind === 'document_shared');
        $shared = $this->asTenant($tenant, fn () => Document::where('title', 'Offer letter')->firstOrFail());

        $this->actingAsMember($empUser, $tenant)->get('/t/acme/documents')->assertOk()->assertSee('Code of conduct')->assertSee('Offer letter')->assertDontSee('Background check');
        $this->get("/t/acme/documents/{$hidden->public_id}")->assertForbidden();
        $this->get("/t/acme/documents/{$shared->public_id}/download")->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->post("/t/acme/documents/{$policy->public_id}/acknowledge")->assertSessionHasNoErrors();
        $this->actingAsMember($otherUser, $tenant)->get("/t/acme/documents/{$shared->public_id}")->assertForbidden();
        $this->post('/t/acme/documents', ['title' => 'x', 'category' => 'policy', 'file' => $this->pdf()])->assertForbidden();

        // New version resets acknowledgement for the new version.
        $this->actingAsMember($owner, $tenant)->get("/t/acme/documents/{$policy->public_id}")->assertOk()->assertSee(__('documents.ack_progress', ['count' => 1, 'total' => 2]));
        $this->post("/t/acme/documents/{$policy->public_id}/version", ['file' => $this->pdf()])->assertSessionHasNoErrors();
        $this->assertSame(2, $policy->fresh()->version);
        $this->get("/t/acme/documents/{$policy->public_id}")->assertSee(__('documents.ack_progress', ['count' => 0, 'total' => 2]));
        $this->get("/t/acme/documents/{$policy->public_id}/download/1")->assertOk();
        $this->delete("/t/acme/documents/{$hidden->public_id}")->assertRedirect();
        $this->assertNull($hidden->fresh());
    }

    public function test_helpdesk_ticket_flow_internal_notes_and_sla(): void
    {
        [, $tenant, $empUser, $emp, $otherUser, , $owner] = $this->setupTenant();
        $cat = $this->asTenant($tenant, fn () => TicketCategory::create(['name' => 'Payroll query', 'sla_hours' => 8, 'default_assignee_user_id' => $owner->id]));

        $this->actingAsMember($empUser, $tenant)->post('/t/acme/helpdesk', ['ticket_category_id' => $cat->id, 'subject' => 'Payslip missing', 'description' => 'March payslip not visible', 'priority' => 'high'])
            ->assertRedirect();
        $ticket = $this->asTenant($tenant, fn () => Ticket::firstOrFail());
        $this->assertMatchesRegularExpression('/^HD-\d{4}-000001$/', $ticket->number);
        $this->assertSame($owner->id, $ticket->assigned_user_id);
        $this->assertEqualsWithDelta(now()->addHours(4)->timestamp, $ticket->due_at->timestamp, 5, 'High priority halves the SLA');
        Notification::assertSentTo($owner, RequestSubmittedNotification::class);

        $this->actingAsMember($otherUser, $tenant)->get("/t/acme/helpdesk/{$ticket->public_id}")->assertForbidden();

        $this->actingAsMember($owner, $tenant)->post("/t/acme/helpdesk/{$ticket->public_id}/reply", ['body' => 'Checking with payroll', 'internal' => '1'])->assertSessionHasNoErrors();
        $this->assertNull($ticket->fresh()->first_response_at, 'Internal notes are not a response');
        $this->post("/t/acme/helpdesk/{$ticket->public_id}/reply", ['body' => 'Fixed — please check again'])->assertSessionHasNoErrors();
        $this->assertNotNull($ticket->fresh()->first_response_at);
        $this->assertSame('in_progress', $ticket->fresh()->status);
        Notification::assertSentTo($empUser, InfoNotification::class, fn ($n) => $n->kind === 'ticket_reply');

        $this->actingAsMember($empUser, $tenant)->get("/t/acme/helpdesk/{$ticket->public_id}")->assertOk()->assertSee('Fixed — please check again')->assertDontSee('Checking with payroll');
        $this->put("/t/acme/helpdesk/{$ticket->public_id}", ['status' => 'resolved'])->assertForbidden();

        $this->actingAsMember($owner, $tenant)->put("/t/acme/helpdesk/{$ticket->public_id}", ['status' => 'resolved', 'assigned_user_id' => $owner->id])->assertSessionHasNoErrors();
        $this->actingAsMember($empUser, $tenant)->post("/t/acme/helpdesk/{$ticket->public_id}/rate", ['satisfaction' => 5])->assertSessionHasNoErrors();
        $this->assertSame('closed', $ticket->fresh()->status);

        // SLA breach is flagged once by the hourly tick.
        $this->post('/t/acme/helpdesk', ['subject' => 'Laptop slow', 'description' => 'x', 'priority' => 'urgent']);
        $this->travel(3)->days();
        Artisan::call('hrms:operations-tick');
        $late = $this->asTenant($tenant, fn () => Ticket::where('subject', 'Laptop slow')->firstOrFail());
        $this->assertNotNull($late->sla_breached_at);
        $this->assertTrue($late->isOverdue());
    }

    public function test_announcement_audience_and_acknowledgement(): void
    {
        [, $tenant, $empUser, $emp, $otherUser, $other, $owner] = $this->setupTenant();
        $sales = $this->asTenant($tenant, function () use ($emp) {
            $d = Department::create(['name' => 'Sales', 'code' => 'SAL']);
            $emp->forceFill(['department_id' => $d->id])->save();

            return $d;
        });
        $this->actingAsMember($owner, $tenant)->post('/t/acme/announcements', ['title' => 'Sales kickoff', 'body' => 'Friday 10am', 'audience' => 'departments', 'department_ids' => [$sales->id], 'requires_acknowledgement' => '1', 'notify' => '1'])
            ->assertSessionHasNoErrors();
        $this->post('/t/acme/announcements', ['title' => 'Office closed', 'body' => 'Holiday', 'audience' => 'all'])->assertSessionHasNoErrors();
        $this->post('/t/acme/announcements', ['title' => 'Future news', 'body' => 'Later', 'audience' => 'all', 'publish_at' => now()->addDays(2)->format('Y-m-d\TH:i')])->assertSessionHasNoErrors();
        Notification::assertSentTo($empUser, InfoNotification::class, fn ($n) => $n->kind === 'announcement');
        Notification::assertNotSentTo($otherUser, InfoNotification::class);
        $kickoff = $this->asTenant($tenant, fn () => Announcement::where('title', 'Sales kickoff')->firstOrFail());

        $this->actingAsMember($empUser, $tenant)->get('/t/acme/announcements')->assertOk()->assertSee('Sales kickoff')->assertSee('Office closed')->assertDontSee('Future news');
        $this->get("/t/acme/announcements/{$kickoff->id}")->assertOk();
        $this->post("/t/acme/announcements/{$kickoff->id}/acknowledge")->assertSessionHasNoErrors();
        $this->actingAsMember($otherUser, $tenant)->get('/t/acme/announcements')->assertDontSee('Sales kickoff');
        $this->get("/t/acme/announcements/{$kickoff->id}")->assertNotFound();
        $this->actingAsMember($owner, $tenant)->get("/t/acme/announcements/{$kickoff->id}")->assertSee(__('announcements.stats', ['reads' => 2, 'acks' => 1, 'audience' => 1]));
    }

    public function test_workplace_isolation(): void
    {
        [, $tenantA, , $emp, , , $ownerA] = $this->setupTenant('acme');
        $this->actingAsMember($ownerA, $tenantA)->post('/t/acme/documents', ['title' => 'A policy', 'category' => 'policy', 'file' => $this->pdf()]);
        $doc = $this->asTenant($tenantA, fn () => Document::firstOrFail());
        $asset = $this->asTenant($tenantA, fn () => Asset::create(['tag' => 'A1', 'name' => 'A asset']));
        auth()->logout();
        $resultB = $this->provision(['slug' => 'beta']);
        app(ModuleManager::class)->enable($resultB->tenant, ['assets', 'documents', 'helpdesk', 'announcements']);
        $this->actingAsMember($this->owner($resultB), $resultB->tenant);
        $this->get("/t/beta/documents/{$doc->public_id}")->assertNotFound();
        $this->get("/t/beta/documents/{$doc->public_id}/download")->assertNotFound();
        $this->get("/t/beta/assets/{$asset->public_id}")->assertNotFound();
        $this->post('/t/beta/documents', ['employee_id' => $emp->id, 'title' => 'x', 'category' => 'other', 'file' => $this->pdf()])->assertSessionHasErrors('employee_id');
    }
}
