<?php

namespace App\Services\Talent;

use App\Models\ApplicationEvent;
use App\Models\Candidate;
use App\Models\Employee;
use App\Models\Interview;
use App\Models\JobApplication;
use App\Models\JobOffer;
use App\Models\JobOpening;
use App\Models\User;
use App\Notifications\Talent\InterviewScheduledNotification;
use App\Notifications\Talent\OfferLetterNotification;
use App\Services\Audit\AuditLogger;
use App\Services\Billing\Entitlements;
use App\Services\Hr\EmployeeService;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantStorage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Applicant tracking: applications (career page or added by HR), pipeline
 * stages with a timeline, interviews with feedback, offers with a signed
 * candidate response link, and conversion of a hired candidate into an
 * employee (optionally starting the onboarding checklist).
 */
class RecruitmentService
{
    public const RESUME_TYPES = [
        'application/pdf' => 'pdf',
        'application/msword' => 'doc',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx',
    ];

    public function __construct(
        private readonly TenantContext $context,
        private readonly AuditLogger $audit,
    ) {}

    /** @param array{first_name:string,last_name?:?string,email:string,phone?:?string,current_company?:?string,linkedin_url?:?string,cover_letter?:?string,source?:string} $data */
    public function apply(JobOpening $opening, array $data, ?UploadedFile $resume, ?User $actor = null): JobApplication
    {
        if ($actor === null && ! $opening->isAcceptingApplications()) {
            throw ValidationException::withMessages(['email' => __('recruitment.errors.closed')]);
        }
        $email = Str::lower(trim($data['email']));

        return DB::transaction(function () use ($opening, $data, $resume, $actor, $email) {
            $candidate = Candidate::query()->where('email', $email)->first() ?? new Candidate(['email' => $email]);
            $candidate->fill([
                'first_name' => $data['first_name'], 'last_name' => $data['last_name'] ?? null, 'phone' => $data['phone'] ?? $candidate->phone,
                'current_company' => $data['current_company'] ?? $candidate->current_company, 'linkedin_url' => $data['linkedin_url'] ?? $candidate->linkedin_url,
                'source' => $candidate->exists ? $candidate->source : ($data['source'] ?? 'career_page'),
                'consent_at' => $candidate->consent_at ?? now(),
            ]);
            if ($resume) {
                $candidate->resume_path = $this->storeResume($resume);
            }
            $candidate->save();

            if (JobApplication::query()->where('job_opening_id', $opening->id)->where('candidate_id', $candidate->id)->exists()) {
                throw ValidationException::withMessages(['email' => __('recruitment.errors.already_applied')]);
            }
            $app = JobApplication::create(['job_opening_id' => $opening->id, 'candidate_id' => $candidate->id, 'cover_letter' => $data['cover_letter'] ?? null]);
            $this->event($app, 'applied', ['source' => $candidate->source], $actor);

            return $app;
        });
    }

    public function moveStage(JobApplication $app, string $stage, User $user, ?string $reason = null): void
    {
        if (! in_array($stage, JobApplication::STAGES, true) || $stage === 'hired') {
            throw ValidationException::withMessages(['stage' => __('recruitment.errors.stage')]);
        }
        if (in_array($app->stage, ['hired'], true)) {
            throw ValidationException::withMessages(['stage' => __('recruitment.errors.final')]);
        }
        $from = $app->stage;
        $app->forceFill(['stage' => $stage, 'rejection_reason' => $stage === 'rejected' ? $reason : null])->save();
        $this->event($app, 'stage', ['from' => $from, 'to' => $stage, 'reason' => $reason], $user);
    }

    public function note(JobApplication $app, string $note, User $user, ?int $rating = null): void
    {
        if ($rating !== null) {
            $app->forceFill(['rating' => $rating])->save();
        }
        $this->event($app, 'note', ['note' => $note, 'rating' => $rating], $user);
    }

    public function scheduleInterview(JobApplication $app, array $data, User $user): Interview
    {
        $interview = Interview::create(['job_application_id' => $app->id] + $data);
        if (in_array($app->stage, ['applied', 'screening'], true)) {
            $app->forceFill(['stage' => 'interview'])->save();
        }
        $this->event($app, 'interview', ['title' => $interview->title, 'at' => $interview->scheduled_at->toIso8601String()], $user);

        $url = route('tenant.recruitment.applications.show', ['tenant' => $this->context->get()->slug, 'application' => $app->public_id]);
        foreach (Employee::query()->whereIn('id', $interview->interviewer_ids ?? [])->with('user')->get() as $interviewer) {
            $interviewer->user?->notify(new InterviewScheduledNotification($app->candidate->fullName(), $app->opening->title, $interview->scheduled_at, $url));
        }

        return $interview;
    }

    public function feedback(Interview $interview, array $data, User $user): void
    {
        $interview->forceFill($data + ['status' => 'completed'])->save();
        $this->event($interview->application, 'feedback', ['interview' => $interview->title, 'rating' => $data['rating'] ?? null, 'recommendation' => $data['recommendation'] ?? null], $user);
    }

    public function createOffer(JobApplication $app, array $data, User $user): JobOffer
    {
        if (in_array($app->stage, ['hired', 'rejected', 'withdrawn'], true)) {
            throw ValidationException::withMessages(['action' => __('recruitment.errors.final')]);
        }
        $offer = JobOffer::create(['job_application_id' => $app->id] + $data);
        $this->event($app, 'offer', ['status' => 'draft'], $user);

        return $offer;
    }

    /** Email the offer with a single-use response link (SHA-256 of the token is stored). */
    public function sendOffer(JobOffer $offer, User $user): string
    {
        if (! in_array($offer->status, ['draft', 'sent'], true)) {
            throw ValidationException::withMessages(['action' => __('recruitment.errors.offer_state')]);
        }
        $raw = Str::random(48);
        $offer->forceFill(['status' => 'sent', 'token_hash' => hash('sha256', $raw), 'sent_at' => now()])->save();
        $app = $offer->application;
        if (! in_array($app->stage, ['offer', 'hired'], true)) {
            $app->forceFill(['stage' => 'offer'])->save();
        }
        $this->event($app, 'offer', ['status' => 'sent'], $user);
        $tenant = $this->context->get();
        Notification::route('mail', $app->candidate->email)->notify(new OfferLetterNotification(
            $tenant->name, $app->opening->title, route('tenant.careers.offer', ['tenant' => $tenant->slug, 'token' => $raw]), $offer->expires_on,
        ));

        return $raw;
    }

    public function respond(JobOffer $offer, bool $accept): void
    {
        if ($offer->status !== 'sent') {
            throw ValidationException::withMessages(['action' => __('recruitment.errors.offer_state')]);
        }
        if ($offer->expires_on->copy()->endOfDay()->isPast()) {
            $offer->forceFill(['status' => 'expired'])->save();
            throw ValidationException::withMessages(['action' => __('recruitment.errors.offer_expired')]);
        }
        $offer->forceFill(['status' => $accept ? 'accepted' : 'declined', 'responded_at' => now(), 'token_hash' => null])->save();
        $this->event($offer->application, 'offer', ['status' => $offer->status]);
        $this->audit->log('recruitment.offer_'.$offer->status, $offer);
        if ($accept) {
            app(PrejoinService::class)->invite($offer);
        }
    }

    public function withdrawOffer(JobOffer $offer, User $user): void
    {
        if (! in_array($offer->status, ['draft', 'sent'], true)) {
            throw ValidationException::withMessages(['action' => __('recruitment.errors.offer_state')]);
        }
        $offer->forceFill(['status' => 'withdrawn', 'token_hash' => null])->save();
        $this->event($offer->application, 'offer', ['status' => 'withdrawn'], $user);
    }

    /** Convert the candidate into an employee (accepted offer required). */
    public function hire(JobApplication $app, User $user, bool $startOnboarding = true): Employee
    {
        $offer = $app->offers()->where('status', 'accepted')->latest('id')->first();
        if ($offer === null) {
            throw ValidationException::withMessages(['action' => __('recruitment.errors.no_accepted_offer')]);
        }
        if ($app->employee_id) {
            throw ValidationException::withMessages(['action' => __('recruitment.errors.already_hired')]);
        }
        $employee = DB::transaction(function () use ($app, $offer, $user) {
            $c = $app->candidate;
            $opening = $app->opening;
            $employee = app(EmployeeService::class)->create(app(PrejoinService::class)->employeeFields($offer) + [
                'first_name' => $c->first_name, 'last_name' => $c->last_name, 'personal_email' => $c->email, 'phone' => $c->phone,
                'date_of_joining' => $offer->joining_date->toDateString(), 'status' => 'probation', 'employment_type' => $opening->employment_type,
                'department_id' => $opening->department_id, 'designation_id' => $offer->designation_id ?? $opening->designation_id, 'branch_id' => $opening->branch_id,
            ]);
            $app->forceFill(['stage' => 'hired', 'employee_id' => $employee->id])->save();
            $this->event($app, 'hired', ['employee' => $employee->employee_code], $user);
            $this->audit->log('recruitment.hired', $app, new: ['employee' => $employee->employee_code]);

            return $employee;
        });
        app(PrejoinService::class)->transferToEmployee($offer, $employee, $user);
        if ($startOnboarding) {
            app(ChecklistService::class)->startDefault($employee, 'onboarding');
        }

        return $employee;
    }

    public function storeResume(UploadedFile $file): string
    {
        $tenant = $this->context->get();
        app(Entitlements::class)->assertStorageFor($tenant, (int) $file->getSize());
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($file->getRealPath());
        $ext = self::RESUME_TYPES[$mime] ?? (in_array($mime, ['application/zip', 'application/octet-stream'], true) && strtolower($file->getClientOriginalExtension()) === 'docx' && $this->looksLikeDocx($file) ? 'docx' : null);
        if ($ext === null) {
            throw ValidationException::withMessages(['resume' => __('recruitment.errors.resume_type')]);
        }
        $path = TenantStorage::directory($tenant, 'recruitment/resumes').'/'.Str::random(40).'.'.$ext;
        TenantStorage::disk()->put($path, file_get_contents($file->getRealPath()));

        return $path;
    }

    private function looksLikeDocx(UploadedFile $file): bool
    {
        if (! class_exists(\ZipArchive::class)) {
            return false;
        }
        $zip = new \ZipArchive;
        if ($zip->open($file->getRealPath()) !== true) {
            return false;
        }
        $ok = $zip->locateName('word/document.xml') !== false;
        $zip->close();

        return $ok;
    }

    private function event(JobApplication $app, string $type, array $data = [], ?User $user = null): void
    {
        ApplicationEvent::create(['job_application_id' => $app->id, 'type' => $type, 'data' => $data, 'user_id' => $user?->id]);
    }
}
