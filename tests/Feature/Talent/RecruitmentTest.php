<?php

namespace Tests\Feature\Talent;

use App\Models\Candidate;
use App\Models\ChecklistTemplate;
use App\Models\ChecklistTemplateItem;
use App\Models\Employee;
use App\Models\EmployeeChecklist;
use App\Models\JobApplication;
use App\Models\JobOffer;
use App\Models\JobOpening;
use App\Models\JobRequisition;
use App\Notifications\Talent\InterviewScheduledNotification;
use App\Notifications\Talent\OfferLetterNotification;
use App\Services\Modules\ModuleManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\EmployeeHelpers;
use Tests\TestCase;

class RecruitmentTest extends TestCase
{
    use EmployeeHelpers, RefreshDatabase;

    protected bool $seed = true;

    private function pdf(string $name = 'cv.pdf'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF");
    }

    private function setupTenant(string $slug = 'acme'): array
    {
        Notification::fake();
        Storage::fake(config('hrms.tenant_disk'));
        $result = $this->provision(['slug' => $slug, 'currency' => 'INR']);
        $tenant = $result->tenant;
        app(ModuleManager::class)->enable($tenant, ['recruitment', 'onboarding', 'offboarding']);

        return [$result, $tenant, $this->owner($result)];
    }

    private function opening($tenant, array $data = []): JobOpening
    {
        return $this->asTenant($tenant, fn () => JobOpening::create(array_merge([
            'title' => 'Backend Engineer', 'slug' => 'backend-engineer', 'employment_type' => 'full_time', 'description' => 'Build things.',
            'status' => 'open', 'is_public' => true, 'published_at' => now(), 'currency' => 'INR',
        ], $data)));
    }

    public function test_hr_creates_and_publishes_an_opening(): void
    {
        [, $tenant, $owner] = $this->setupTenant();
        $this->actingAsMember($owner, $tenant)->get('/t/acme/recruitment')->assertOk()->assertSee(__('recruitment.empty'));
        $this->get('/t/acme/recruitment/openings/create')->assertOk();
        $this->post('/t/acme/recruitment/openings', ['title' => 'QA Lead', 'employment_type' => 'full_time', 'openings' => 2, 'description' => 'Test all the things',
            'currency' => 'inr', 'salary_min' => '1200000', 'salary_max' => '1800000.50', 'show_salary' => '1', 'is_public' => '1'])->assertSessionHasNoErrors();
        $o = $this->asTenant($tenant, fn () => JobOpening::firstOrFail());
        $this->assertSame('qa-lead', $o->slug);
        $this->assertSame('draft', $o->status);
        $this->assertSame(120000000, $o->salary_min_minor);
        $this->assertSame(180000050, $o->salary_max_minor);

        // Draft openings are not on the career page.
        $this->get('/t/acme/careers/qa-lead')->assertNotFound();
        $this->post("/t/acme/recruitment/openings/{$o->public_id}/status", ['status' => 'open'])->assertSessionHasNoErrors();
        $this->assertNotNull($o->fresh()->published_at);
        $this->get('/t/acme/careers')->assertOk()->assertSee('QA Lead');
        $this->get('/t/acme/careers/qa-lead')->assertOk()->assertSee('1,800,000.50', false);

        // Duplicate titles get unique slugs.
        $this->post('/t/acme/recruitment/openings', ['title' => 'QA Lead', 'employment_type' => 'full_time', 'openings' => 1, 'description' => 'x'])->assertSessionHasNoErrors();
        $this->assertTrue($this->asTenant($tenant, fn () => JobOpening::where('slug', 'qa-lead-2')->exists()));
        $this->get("/t/acme/recruitment/openings/{$o->public_id}")->assertOk()->assertSee(__('recruitment.stages.applied'));
    }

    public function test_career_page_application_with_resume_consent_and_honeypot(): void
    {
        [, $tenant, $owner] = $this->setupTenant();
        $o = $this->opening($tenant);

        $this->post('/t/acme/careers/backend-engineer/apply', ['first_name' => 'Asha', 'email' => 'asha@example.test', 'resume' => $this->pdf()])
            ->assertSessionHasErrors('consent');
        // Disguised file is rejected by content sniffing.
        $this->post('/t/acme/careers/backend-engineer/apply', ['first_name' => 'Asha', 'email' => 'asha@example.test', 'consent' => '1',
            'resume' => UploadedFile::fake()->createWithContent('cv.pdf', '<?php echo 1;')])->assertSessionHasErrors('resume');
        // Honeypot: silently dropped.
        $this->post('/t/acme/careers/backend-engineer/apply', ['first_name' => 'Bot', 'email' => 'bot@example.test', 'consent' => '1', 'website' => 'http://spam', 'resume' => $this->pdf()])
            ->assertRedirect();
        $this->assertSame(0, $this->asTenant($tenant, fn () => Candidate::count()));

        $this->post('/t/acme/careers/backend-engineer/apply', ['first_name' => 'Asha', 'last_name' => 'Rao', 'email' => 'Asha@Example.test', 'consent' => '1', 'resume' => $this->pdf()])
            ->assertSessionHasNoErrors()->assertSessionHas('status', __('careers.thanks'));
        $c = $this->asTenant($tenant, fn () => Candidate::firstOrFail());
        $this->assertSame('career_page', $c->source);
        $this->assertNotNull($c->consent_at);
        $this->assertNotNull($c->resume_path);
        Storage::disk(config('hrms.tenant_disk'))->assertExists($c->resume_path);

        // Second application to the same job is refused.
        $this->post('/t/acme/careers/backend-engineer/apply', ['first_name' => 'Asha', 'email' => 'asha@example.test', 'consent' => '1', 'resume' => $this->pdf()])
            ->assertSessionHasErrors();
        $this->assertSame(1, $this->asTenant($tenant, fn () => JobApplication::count()));

        // HR can download the résumé; the career page is unavailable when the module is off.
        $this->actingAsMember($owner, $tenant)->get("/t/acme/recruitment/candidates/{$c->public_id}/resume")->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->get('/t/acme/recruitment/candidates')->assertOk()->assertSee('Asha Rao');
        app(ModuleManager::class)->disable($tenant, ['recruitment']);
        auth()->logout();
        $this->get('/t/acme/careers')->assertNotFound();
    }

    public function test_closed_openings_reject_applications(): void
    {
        [, $tenant] = $this->setupTenant();
        $this->opening($tenant, ['closes_on' => today()->subDay()]);
        $this->get('/t/acme/careers')->assertOk()->assertDontSee('Backend Engineer');
        $this->post('/t/acme/careers/backend-engineer/apply', ['first_name' => 'Late', 'email' => 'late@example.test', 'consent' => '1', 'resume' => $this->pdf()])
            ->assertSessionHasErrors();
        $this->assertSame(0, $this->asTenant($tenant, fn () => JobApplication::count()));
    }

    public function test_full_pipeline_interview_offer_accept_and_hire(): void
    {
        [, $tenant, $owner] = $this->setupTenant();
        $o = $this->opening($tenant);
        $panelUser = $this->member($tenant, ['employee']);
        $panel = $this->employee($tenant, ['first_name' => 'Pan'], $panelUser);
        $this->asTenant($tenant, function () {
            $t = ChecklistTemplate::create(['type' => 'onboarding', 'name' => 'Standard onboarding', 'is_default' => true]);
            ChecklistTemplateItem::create(['checklist_template_id' => $t->id, 'title' => 'Laptop', 'assignee' => 'it', 'due_offset_days' => 0]);
            ChecklistTemplateItem::create(['checklist_template_id' => $t->id, 'title' => 'Sign policies', 'assignee' => 'employee', 'due_offset_days' => 3]);
        });

        $this->actingAsMember($owner, $tenant)->post('/t/acme/recruitment/candidates', ['job_opening_id' => $o->id, 'first_name' => 'Ravi', 'last_name' => 'Kumar',
            'email' => 'ravi@example.test', 'source' => 'referral'])->assertSessionHasNoErrors();
        $app = $this->asTenant($tenant, fn () => JobApplication::with('candidate')->firstOrFail());
        $this->get("/t/acme/recruitment/applications/{$app->public_id}")->assertOk()->assertSee('Ravi Kumar');

        $this->post("/t/acme/recruitment/applications/{$app->public_id}/stage", ['stage' => 'hired'])->assertSessionHasErrors('stage');
        $this->post("/t/acme/recruitment/applications/{$app->public_id}/stage", ['stage' => 'screening'])->assertSessionHasNoErrors();
        $this->post("/t/acme/recruitment/applications/{$app->public_id}/notes", ['note' => 'Strong Laravel skills', 'rating' => 4])->assertSessionHasNoErrors();
        $this->assertSame(4, $app->fresh()->rating);

        $this->post("/t/acme/recruitment/applications/{$app->public_id}/interviews", ['title' => 'Technical', 'scheduled_at' => now()->addDays(2)->format('Y-m-d\TH:i'),
            'duration_minutes' => 60, 'mode' => 'video', 'interviewer_ids' => [$panel->id]])->assertSessionHasNoErrors();
        Notification::assertSentTo($panelUser, InterviewScheduledNotification::class);
        $this->assertSame('interview', $app->fresh()->stage);
        $interview = $this->asTenant($tenant, fn () => $app->interviews()->firstOrFail());
        $this->post("/t/acme/recruitment/interviews/{$interview->id}/feedback", ['rating' => 5, 'recommendation' => 'hire', 'feedback' => 'Excellent'])->assertSessionHasNoErrors();
        $this->assertSame('completed', $interview->fresh()->status);

        // Hiring requires an accepted offer.
        $this->post("/t/acme/recruitment/applications/{$app->public_id}/hire")->assertSessionHasErrors('action');

        $this->post("/t/acme/recruitment/applications/{$app->public_id}/offers", ['currency' => 'INR', 'annual_salary' => '1500000', 'joining_date' => today()->addMonth()->toDateString(),
            'expires_on' => today()->addWeek()->toDateString(), 'terms' => 'Standard terms', 'send' => '1'])->assertSessionHasNoErrors();
        $offer = $this->asTenant($tenant, fn () => JobOffer::firstOrFail());
        $this->assertSame('sent', $offer->status);
        $this->assertSame(150000000, $offer->annual_salary_minor);
        $this->assertSame('offer', $app->fresh()->stage);
        $url = null;
        Notification::assertSentTo(new AnonymousNotifiable, OfferLetterNotification::class, function ($n, $channels, $notifiable) use (&$url) {
            $url = $n->url;

            return $notifiable->routes['mail'] === 'ravi@example.test';
        });
        $token = basename(parse_url($url, PHP_URL_PATH));
        $this->assertSame(hash('sha256', $token), $offer->token_hash);

        // Candidate responds without signing in.
        auth()->logout();
        $this->get('/t/acme/offers/'.str_repeat('x', 48))->assertOk()->assertSee(__('careers.offer_invalid'));
        $this->get('/t/acme/offers/'.$token)->assertOk()->assertSee('1,500,000.00', false);
        $this->post('/t/acme/offers/'.$token, ['response' => 'accept'])->assertRedirect('/t/acme/careers');
        $this->assertSame('accepted', $offer->fresh()->status);
        $this->assertNull($offer->fresh()->token_hash);
        $this->post('/t/acme/offers/'.$token, ['response' => 'decline'])->assertNotFound();

        $this->actingAsMember($owner, $tenant)->post("/t/acme/recruitment/applications/{$app->public_id}/hire", ['onboarding' => '1'])->assertRedirect();
        $employee = $this->asTenant($tenant, fn () => Employee::where('first_name', 'Ravi')->firstOrFail());
        $this->assertSame('probation', $employee->status);
        $this->assertSame(today()->addMonth()->toDateString(), $employee->date_of_joining->toDateString());
        $this->assertSame('hired', $app->fresh()->stage);
        $this->assertSame($employee->id, $app->fresh()->employee_id);
        $checklist = $this->asTenant($tenant, fn () => EmployeeChecklist::with('tasks')->where('employee_id', $employee->id)->firstOrFail());
        $this->assertSame('onboarding', $checklist->type);
        $this->assertCount(2, $checklist->tasks);
        $this->post("/t/acme/recruitment/applications/{$app->public_id}/hire")->assertSessionHasErrors('action');
        $this->get("/t/acme/recruitment/applications/{$app->public_id}")->assertOk();
    }

    public function test_expired_and_withdrawn_offers(): void
    {
        [, $tenant, $owner] = $this->setupTenant();
        $o = $this->opening($tenant);
        $this->actingAsMember($owner, $tenant)->post('/t/acme/recruitment/candidates', ['job_opening_id' => $o->id, 'first_name' => 'Zed', 'email' => 'zed@example.test', 'source' => 'agency']);
        $app = $this->asTenant($tenant, fn () => JobApplication::firstOrFail());
        $this->post("/t/acme/recruitment/applications/{$app->public_id}/offers", ['currency' => 'INR', 'annual_salary' => '100', 'joining_date' => today()->toDateString(), 'expires_on' => today()->toDateString(), 'send' => '1']);
        $offer = $this->asTenant($tenant, fn () => JobOffer::firstOrFail());
        $url = null;
        Notification::assertSentOnDemand(OfferLetterNotification::class, function ($n) use (&$url) { $url = $n->url; return true; });
        $token = basename(parse_url($url, PHP_URL_PATH));

        $this->travel(2)->days();
        auth()->logout();
        $this->post('/t/acme/offers/'.$token, ['response' => 'accept'])->assertSessionHasErrors('action');
        $this->assertSame('expired', $offer->fresh()->status);

        // Withdrawn offers can no longer be sent.
        $this->actingAsMember($owner, $tenant)->post("/t/acme/recruitment/applications/{$app->public_id}/offers", ['currency' => 'INR', 'annual_salary' => '100', 'joining_date' => today()->toDateString(), 'expires_on' => today()->addDay()->toDateString()]);
        $second = $this->asTenant($tenant, fn () => JobOffer::where('status', 'draft')->firstOrFail());
        $this->post("/t/acme/recruitment/offers/{$second->public_id}", ['action' => 'withdraw'])->assertSessionHasNoErrors();
        $this->post("/t/acme/recruitment/offers/{$second->public_id}", ['action' => 'send'])->assertSessionHasErrors('action');
    }

    public function test_requisition_approval_flow_and_permissions(): void
    {
        [, $tenant, $owner] = $this->setupTenant();
        $mgrUser = $this->member($tenant, ['reporting_manager']);
        $this->employee($tenant, ['first_name' => 'Mona'], $mgrUser);
        $empUser = $this->member($tenant, ['employee']);
        $this->employee($tenant, ['first_name' => 'Eve'], $empUser);

        $this->actingAsMember($empUser, $tenant)->get('/t/acme/recruitment')->assertForbidden();
        $this->get('/t/acme/recruitment/requisitions')->assertForbidden();

        $this->actingAsMember($mgrUser, $tenant)->get('/t/acme/recruitment/requisitions')->assertOk();
        $this->post('/t/acme/recruitment/requisitions', ['title' => 'Support Agent', 'openings' => 2, 'employment_type' => 'full_time', 'justification' => 'Ticket backlog'])->assertSessionHasNoErrors();
        $r = $this->asTenant($tenant, fn () => JobRequisition::firstOrFail());
        $this->post("/t/acme/recruitment/requisitions/{$r->id}/decision", ['decision' => 'approve'])->assertForbidden();
        $this->post('/t/acme/recruitment/openings', ['title' => 'x', 'employment_type' => 'full_time', 'openings' => 1, 'description' => 'x'])->assertForbidden();

        $this->actingAsMember($owner, $tenant)->get('/t/acme/recruitment')->assertSee(__('recruitment.pending_requisitions', ['count' => 1]));
        $this->post("/t/acme/recruitment/requisitions/{$r->id}/decision", ['decision' => 'approve'])->assertSessionHasNoErrors();
        $this->assertSame('approved', $r->fresh()->status);
        $this->get('/t/acme/recruitment/openings/create?requisition='.$r->id)->assertOk()->assertSee('Support Agent');
    }

    public function test_recruitment_data_is_isolated_between_workspaces(): void
    {
        [, $tenantA, $ownerA] = $this->setupTenant('acme');
        $o = $this->opening($tenantA);
        $this->actingAsMember($ownerA, $tenantA)->post('/t/acme/recruitment/candidates', ['job_opening_id' => $o->id, 'first_name' => 'Iso', 'email' => 'iso@example.test', 'source' => 'referral']);
        $app = $this->asTenant($tenantA, fn () => JobApplication::with('candidate')->firstOrFail());
        auth()->logout();

        $resultB = $this->provision(['slug' => 'beta']);
        app(ModuleManager::class)->enable($resultB->tenant, ['recruitment']);
        $ownerB = $this->owner($resultB);
        $this->actingAsMember($ownerB, $resultB->tenant)->get("/t/beta/recruitment/openings/{$o->public_id}")->assertNotFound();
        $this->get("/t/beta/recruitment/applications/{$app->public_id}")->assertNotFound();
        $this->get("/t/beta/recruitment/candidates/{$app->candidate->public_id}/resume")->assertNotFound();
        $this->post('/t/beta/recruitment/candidates', ['job_opening_id' => $o->id, 'first_name' => 'X', 'email' => 'x@example.test', 'source' => 'referral'])->assertSessionHasErrors('job_opening_id');
        $this->get('/t/beta/careers/backend-engineer')->assertNotFound();
        $this->get('/t/beta/recruitment/candidates')->assertOk()->assertDontSee('iso@example.test');
    }
}
