<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\Candidate;
use App\Models\Department;
use App\Models\Designation;
use App\Models\Employee;
use App\Models\Interview;
use App\Models\JobApplication;
use App\Models\JobOffer;
use App\Models\JobOpening;
use App\Models\JobRequisition;
use App\Services\Audit\AuditLogger;
use App\Services\Talent\RecruitmentService;
use App\Support\Money;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantStorage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

class RecruitmentController extends Controller
{
    public function __construct(
        private readonly RecruitmentService $recruitment,
        private readonly TenantContext $context,
        private readonly AuditLogger $audit,
    ) {}

    // ---- Openings ----

    public function index(Request $request): View
    {
        $status = in_array($request->query('status'), ['draft', 'open', 'closed'], true) ? $request->query('status') : null;

        return view('tenant.recruitment.index', [
            'openings' => JobOpening::query()->with(['department:id,name', 'branch:id,name'])
                ->withCount(['applications', 'applications as active_count' => fn ($q) => $q->whereNotIn('stage', ['rejected', 'withdrawn', 'hired'])])
                ->when($status, fn ($q, $s) => $q->where('status', $s))->latest()->paginate(20)->withQueryString(),
            'status' => $status,
            'pendingRequisitions' => Gate::allows('recruitment.approve') ? JobRequisition::query()->where('status', 'pending')->count() : 0,
        ]);
    }

    public function create(Request $request): View
    {
        $req = $request->query('requisition') ? JobRequisition::query()->where('status', 'approved')->find($request->query('requisition')) : null;

        return view('tenant.recruitment.form', $this->formData(new JobOpening($req ? $req->only(['title', 'department_id', 'designation_id', 'branch_id', 'openings', 'employment_type']) + ['job_requisition_id' => $req->id] : ['currency' => $this->context->get()->currency])));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validatedOpening($request);
        $data['slug'] = $this->uniqueSlug($data['title']);
        $opening = JobOpening::create($data);
        $this->audit->log('recruitment.opening_created', $opening, new: ['title' => $opening->title]);

        return redirect()->route('tenant.recruitment.openings.show', $opening)->with('status', __('recruitment.saved'));
    }

    public function edit(JobOpening $opening): View
    {
        return view('tenant.recruitment.form', $this->formData($opening));
    }

    public function update(Request $request, JobOpening $opening): RedirectResponse
    {
        $opening->update($this->validatedOpening($request));

        return redirect()->route('tenant.recruitment.openings.show', $opening)->with('status', __('recruitment.saved'));
    }

    public function status(Request $request, JobOpening $opening): RedirectResponse
    {
        $v = $request->validate(['status' => ['required', Rule::in(['open', 'closed', 'draft'])]]);
        $opening->forceFill(['status' => $v['status'], 'published_at' => $v['status'] === 'open' ? ($opening->published_at ?? now()) : $opening->published_at])->save();
        $this->audit->log('recruitment.opening_'.$v['status'], $opening);

        return back()->with('status', __('recruitment.status_changed'));
    }

    /** Pipeline board for one opening. */
    public function show(JobOpening $opening): View
    {
        $apps = $opening->applications()->with('candidate')->latest()->get()->groupBy('stage');

        return view('tenant.recruitment.show', ['opening' => $opening->load('department', 'branch'), 'byStage' => $apps]);
    }

    // ---- Candidates & applications ----

    public function candidates(Request $request): View
    {
        $q = trim((string) $request->query('q'));

        return view('tenant.recruitment.candidates', [
            'candidates' => Candidate::query()->withCount('applications')->with(['applications' => fn ($a) => $a->with('opening:id,public_id,title')->latest()])
                ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('first_name', 'like', '%'.str_replace(['%', '_'], ['\%', '\_'], $q).'%')->orWhere('last_name', 'like', '%'.str_replace(['%', '_'], ['\%', '\_'], $q).'%')->orWhere('email', 'like', '%'.str_replace(['%', '_'], ['\%', '\_'], $q).'%')))
                ->latest()->paginate(25)->withQueryString(),
            'q' => $q,
            'openings' => JobOpening::query()->whereIn('status', ['open', 'draft'])->orderBy('title')->pluck('title', 'id'),
        ]);
    }

    public function addCandidate(Request $request): RedirectResponse
    {
        $v = $request->validate([
            'job_opening_id' => ['required', Rule::exists('job_openings', 'id')->where('tenant_id', $this->context->id())],
            'first_name' => ['required', 'string', 'max:100'], 'last_name' => ['nullable', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:190'], 'phone' => ['nullable', 'string', 'max:32'],
            'source' => ['required', Rule::in(['referral', 'agency', 'linkedin', 'job_board', 'walk_in', 'other'])],
            'resume' => ['nullable', 'file', 'max:5120'],
        ]);
        $app = $this->recruitment->apply(JobOpening::query()->findOrFail($v['job_opening_id']), $v, $request->file('resume'), $request->user());

        return redirect()->route('tenant.recruitment.applications.show', $app)->with('status', __('recruitment.candidate_added'));
    }

    public function application(JobApplication $application): View
    {
        $application->load(['candidate', 'opening', 'events.user:id,name', 'interviews', 'offers.designation', 'offers.prejoinDocuments']);

        return view('tenant.recruitment.application', [
            'app' => $application,
            'interviewers' => Employee::query()->current()->orderBy('display_name')->pluck('display_name', 'id'),
            'designations' => Designation::query()->orderBy('name')->pluck('name', 'id'),
            'currency' => $this->context->get()->currency,
            'employeesById' => Employee::query()->whereIn('id', $application->interviews->flatMap(fn ($i) => $i->interviewer_ids ?? [])->unique())->pluck('display_name', 'id'),
        ]);
    }

    public function stage(Request $request, JobApplication $application): RedirectResponse
    {
        $v = $request->validate(['stage' => ['required', Rule::in(['applied', 'screening', 'interview', 'offer', 'rejected', 'withdrawn'])], 'reason' => ['nullable', 'string', 'max:500']]);
        $this->recruitment->moveStage($application, $v['stage'], $request->user(), $v['reason'] ?? null);

        return back()->with('status', __('recruitment.stage_moved'));
    }

    public function note(Request $request, JobApplication $application): RedirectResponse
    {
        $v = $request->validate(['note' => ['required', 'string', 'max:2000'], 'rating' => ['nullable', 'integer', 'between:1,5']]);
        $this->recruitment->note($application, $v['note'], $request->user(), $v['rating'] ?? null);

        return back()->with('status', __('recruitment.note_added'));
    }

    public function interview(Request $request, JobApplication $application): RedirectResponse
    {
        $tid = $this->context->id();
        $v = $request->validate([
            'title' => ['required', 'string', 'max:120'], 'scheduled_at' => ['required', 'date', 'after:now'],
            'duration_minutes' => ['required', 'integer', 'min:15', 'max:480'], 'mode' => ['required', Rule::in(['onsite', 'phone', 'video'])],
            'location' => ['nullable', 'string', 'max:255'],
            'interviewer_ids' => ['nullable', 'array'], 'interviewer_ids.*' => [Rule::exists('employees', 'id')->where('tenant_id', $tid)],
        ]);
        $v['scheduled_at'] = Carbon::parse($v['scheduled_at'], $this->context->get()->timezone)->setTimezone(config('app.timezone'));
        $v['interviewer_ids'] = array_map('intval', $v['interviewer_ids'] ?? []);
        $this->recruitment->scheduleInterview($application, $v, $request->user());

        return back()->with('status', __('recruitment.interview_scheduled'));
    }

    public function feedback(Request $request, int $interviewId): RedirectResponse
    {
        $interview = Interview::query()->findOrFail($interviewId);
        $v = $request->validate(['rating' => ['required', 'integer', 'between:1,5'], 'recommendation' => ['required', Rule::in(['hire', 'no_hire', 'maybe'])], 'feedback' => ['required', 'string', 'max:5000']]);
        $this->recruitment->feedback($interview, $v, $request->user());

        return back()->with('status', __('recruitment.feedback_saved'));
    }

    public function offer(Request $request, JobApplication $application): RedirectResponse
    {
        $v = $request->validate([
            'designation_id' => ['nullable', Rule::exists('designations', 'id')->where('tenant_id', $this->context->id())],
            'currency' => ['required', 'string', 'size:3', 'alpha'], 'annual_salary' => ['required', 'regex:/^\d{1,12}(\.\d{1,3})?$/'],
            'joining_date' => ['required', 'date', 'after_or_equal:today'], 'expires_on' => ['required', 'date', 'after_or_equal:today'],
            'terms' => ['nullable', 'string', 'max:5000'],
        ]);
        $cur = strtoupper($v['currency']);
        $offer = $this->recruitment->createOffer($application, [
            'designation_id' => $v['designation_id'] ?? null, 'currency' => $cur, 'annual_salary_minor' => Money::toMinor($v['annual_salary'], $cur),
            'joining_date' => $v['joining_date'], 'expires_on' => $v['expires_on'], 'terms' => $v['terms'] ?? null,
        ], $request->user());
        if ($request->boolean('send')) {
            $link = $this->recruitment->sendOffer($offer, $request->user());

            return back()->with('status', __('recruitment.offer_send'))->with('share_link', $link);
        }

        return back()->with('status', __('recruitment.offer_saved'));
    }

    public function offerAction(Request $request, JobOffer $offer): RedirectResponse
    {
        $v = $request->validate(['action' => ['required', Rule::in(['send', 'withdraw'])]]);
        if ($v['action'] === 'send') {
            $link = $this->recruitment->sendOffer($offer, $request->user());

            return back()->with('status', __('recruitment.offer_send'))->with('share_link', $link);
        }
        $this->recruitment->withdrawOffer($offer, $request->user());

        return back()->with('status', __('recruitment.offer_withdraw'));
    }

    public function hire(Request $request, JobApplication $application): RedirectResponse
    {
        $employee = $this->recruitment->hire($application, $request->user(), $request->boolean('onboarding', true));

        return redirect()->route('tenant.employees.show', $employee)->with('status', __('recruitment.hired'));
    }

    public function resume(Candidate $candidate): Response
    {
        abort_unless($candidate->resume_path && TenantStorage::owns($this->context->get(), $candidate->resume_path) && TenantStorage::disk()->exists($candidate->resume_path), 404);
        $this->audit->log('recruitment.resume_viewed', $candidate);

        return response(TenantStorage::disk()->get($candidate->resume_path), 200, [
            'Content-Type' => TenantStorage::disk()->mimeType($candidate->resume_path) ?: 'application/octet-stream',
            'Content-Disposition' => 'attachment; filename="resume-'.Str::slug($candidate->fullName()).'.'.pathinfo($candidate->resume_path, PATHINFO_EXTENSION).'"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    // ---- Requisitions ----

    public function requisitions(): View
    {
        return view('tenant.recruitment.requisitions', [
            'requisitions' => JobRequisition::query()->with(['department:id,name', 'requestedBy:id,name'])->latest()->paginate(25),
            'departments' => Department::query()->orderBy('name')->pluck('name', 'id'),
            'designations' => Designation::query()->orderBy('name')->pluck('name', 'id'),
            'branches' => Branch::query()->orderBy('name')->pluck('name', 'id'),
        ]);
    }

    public function storeRequisition(Request $request): RedirectResponse
    {
        $tid = $this->context->id();
        $v = $request->validate([
            'title' => ['required', 'string', 'max:150'], 'openings' => ['required', 'integer', 'min:1', 'max:500'],
            'department_id' => ['nullable', Rule::exists('departments', 'id')->where('tenant_id', $tid)],
            'designation_id' => ['nullable', Rule::exists('designations', 'id')->where('tenant_id', $tid)],
            'branch_id' => ['nullable', Rule::exists('branches', 'id')->where('tenant_id', $tid)],
            'employment_type' => ['required', Rule::in(Employee::EMPLOYMENT_TYPES)],
            'justification' => ['required', 'string', 'max:2000'],
        ]);
        $r = JobRequisition::create($v + ['requested_by_user_id' => $request->user()->id]);
        $this->audit->log('recruitment.requisition_created', $r, new: ['title' => $r->title]);

        return back()->with('status', __('recruitment.requisition_saved'));
    }

    public function decideRequisition(Request $request, int $id): RedirectResponse
    {
        $r = JobRequisition::query()->where('status', 'pending')->findOrFail($id);
        if ($r->requested_by_user_id === $request->user()->id) {
            throw ValidationException::withMessages(['action' => __('recruitment.errors.own_requisition')]);
        }
        $v = $request->validate(['decision' => ['required', Rule::in(['approve', 'reject'])]]);
        $r->forceFill(['status' => $v['decision'] === 'approve' ? 'approved' : 'rejected', 'decided_by_user_id' => $request->user()->id, 'decided_at' => now()])->save();
        $this->audit->log('recruitment.requisition_'.$r->status, $r);

        return back()->with('status', __('recruitment.requisition_decided'));
    }

    private function formData(JobOpening $opening): array
    {
        return [
            'opening' => $opening,
            'departments' => Department::query()->orderBy('name')->pluck('name', 'id')->all(),
            'designations' => Designation::query()->orderBy('name')->pluck('name', 'id')->all(),
            'branches' => Branch::query()->orderBy('name')->pluck('name', 'id')->all(),
        ];
    }

    private function validatedOpening(Request $request): array
    {
        $tid = $this->context->id();
        $money = ['nullable', 'regex:/^\d{1,12}(\.\d{1,3})?$/'];
        $v = $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'job_requisition_id' => ['nullable', Rule::exists('job_requisitions', 'id')->where('tenant_id', $tid)->where('status', 'approved')],
            'department_id' => ['nullable', Rule::exists('departments', 'id')->where('tenant_id', $tid)],
            'designation_id' => ['nullable', Rule::exists('designations', 'id')->where('tenant_id', $tid)],
            'branch_id' => ['nullable', Rule::exists('branches', 'id')->where('tenant_id', $tid)],
            'location' => ['nullable', 'string', 'max:150'],
            'employment_type' => ['required', Rule::in(Employee::EMPLOYMENT_TYPES)],
            'openings' => ['required', 'integer', 'min:1', 'max:500'],
            'description' => ['required', 'string', 'max:20000'],
            'requirements' => ['nullable', 'string', 'max:20000'],
            'currency' => ['nullable', 'required_with:salary_min,salary_max', 'string', 'size:3', 'alpha'],
            'salary_min' => $money, 'salary_max' => $money,
            'closes_on' => ['nullable', 'date'],
        ]);
        $cur = isset($v['currency']) ? strtoupper($v['currency']) : null;
        $data = collect($v)->except(['salary_min', 'salary_max'])->all();
        $data['currency'] = $cur;
        $data['salary_min_minor'] = $cur && ($v['salary_min'] ?? '') !== '' ? Money::toMinor($v['salary_min'], $cur) : null;
        $data['salary_max_minor'] = $cur && ($v['salary_max'] ?? '') !== '' ? Money::toMinor($v['salary_max'], $cur) : null;
        $data['show_salary'] = $request->boolean('show_salary');
        $data['is_public'] = $request->boolean('is_public');

        return $data;
    }

    private function uniqueSlug(string $title): string
    {
        $base = Str::limit(Str::slug($title) ?: 'job', 100, '');
        $slug = $base;
        for ($i = 2; JobOpening::query()->where('slug', $slug)->exists(); $i++) {
            $slug = $base.'-'.$i;
        }

        return $slug;
    }
}
