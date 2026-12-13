<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\Course;
use App\Models\Employee;
use App\Models\TrainingAttendee;
use App\Models\TrainingSession;
use App\Services\Access\RecordScope;
use App\Services\Audit\AuditLogger;
use App\Services\Learning\LearningService;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class TrainingController extends Controller
{
    public function __construct(
        private readonly LearningService $learning,
        private readonly RecordScope $scope,
        private readonly TenantContext $context,
    ) {}

    public function index(Request $request): View
    {
        $me = $this->scope->employeeFor($request->user());
        $past = $request->query('when') === 'past';

        return view('tenant.training.index', [
            'sessions' => TrainingSession::query()->with('course:id,public_id,title')
                ->withCount(['attendees as taken' => fn ($q) => $q->whereIn('status', ['registered', 'attended'])])
                ->when($past, fn ($q) => $q->where('starts_at', '<', now())->latest('starts_at'), fn ($q) => $q->where('starts_at', '>=', now()->subDay())->where('status', '!=', 'cancelled')->orderBy('starts_at'))
                ->paginate(20)->withQueryString(),
            'mine' => $me ? TrainingAttendee::query()->where('employee_id', $me->id)->pluck('status', 'training_session_id')->all() : [],
            'myAttendance' => $me ? TrainingAttendee::query()->where('employee_id', $me->id)->get()->keyBy('training_session_id') : collect(),
            'me' => $me, 'past' => $past,
            'courses' => Gate::allows('training.manage') ? Course::query()->where('status', 'published')->orderBy('title')->pluck('title', 'id')->all() : [],
            'tz' => $this->context->get()->timezone,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $v = $this->validated($request);
        $session = TrainingSession::create($v);
        app(AuditLogger::class)->log('training.session_created', $session, new: ['title' => $session->title]);

        return redirect()->route('tenant.training.show', $session)->with('status', __('learning.session_saved'));
    }

    public function show(Request $request, TrainingSession $session): View
    {
        $session->load(['course:id,public_id,title', 'attendees.employee:id,public_id,first_name,last_name,display_name,photo_path']);
        $manage = Gate::allows('training.manage');
        $me = $this->scope->employeeFor($request->user());

        return view('tenant.training.show', [
            'session' => $session, 'manage' => $manage, 'me' => $me,
            'mine' => $me ? $session->attendees->firstWhere('employee_id', $me->id) : null,
            'employees' => $manage ? Employee::query()->current()->whereNotIn('id', $session->attendees->whereIn('status', ['registered', 'attended', 'absent'])->pluck('employee_id'))->orderBy('display_name')->pluck('display_name', 'id')->all() : [],
            'tz' => $this->context->get()->timezone,
        ]);
    }

    public function register(Request $request, TrainingSession $session): RedirectResponse
    {
        $me = $this->scope->employeeFor($request->user()) ?? abort(403);
        $this->learning->register($session, $me);

        return back()->with('status', __('learning.registered'));
    }

    public function cancel(Request $request, TrainingSession $session): RedirectResponse
    {
        $me = $this->scope->employeeFor($request->user()) ?? abort(403);
        $this->learning->cancelRegistration(TrainingAttendee::query()->where('training_session_id', $session->id)->where('employee_id', $me->id)->firstOrFail());

        return back()->with('status', __('learning.registration_cancelled'));
    }

    public function feedback(Request $request, TrainingSession $session): RedirectResponse
    {
        $me = $this->scope->employeeFor($request->user()) ?? abort(403);
        $v = $request->validate(['rating' => ['required', 'integer', 'between:1,5'], 'feedback' => ['nullable', 'string', 'max:1000']]);
        $this->learning->feedback(TrainingAttendee::query()->where('training_session_id', $session->id)->where('employee_id', $me->id)->firstOrFail(), (int) $v['rating'], $v['feedback'] ?? null);

        return back()->with('status', __('learning.feedback_saved'));
    }

    // ---- training.manage ----

    public function enrol(Request $request, TrainingSession $session): RedirectResponse
    {
        $v = $request->validate(['employee_ids' => ['required', 'array', 'max:500'], 'employee_ids.*' => [Rule::exists('employees', 'id')->where('tenant_id', $this->context->id())]]);
        foreach (Employee::query()->whereIn('id', $v['employee_ids'])->get() as $e) {
            $this->learning->register($session, $e, true);
        }

        return back()->with('status', __('learning.registered'));
    }

    public function attendance(Request $request, TrainingSession $session): RedirectResponse
    {
        $v = $request->validate(['marks' => ['required', 'array'], 'marks.*' => [Rule::in(['attended', 'absent'])]]);
        $this->learning->markAttendance($session, array_map('strval', $v['marks']));

        return back()->with('status', __('learning.attendance_saved'));
    }

    public function status(Request $request, TrainingSession $session): RedirectResponse
    {
        $v = $request->validate(['status' => ['required', Rule::in(['completed', 'cancelled'])]]);
        $session->forceFill(['status' => $v['status']])->save();
        app(AuditLogger::class)->log('training.session_'.$v['status'], $session);

        return back()->with('status', __('learning.session_saved'));
    }

    private function validated(Request $request): array
    {
        $v = $request->validate([
            'title' => ['required', 'string', 'max:200'], 'description' => ['nullable', 'string', 'max:3000'],
            'course_id' => ['nullable', Rule::exists('courses', 'id')->where('tenant_id', $this->context->id())],
            'trainer' => ['nullable', 'string', 'max:150'], 'mode' => ['required', Rule::in(['onsite', 'online'])],
            'location' => ['nullable', 'string', 'max:255'],
            'starts_at' => ['required', 'date', 'after:now'], 'ends_at' => ['required', 'date', 'after:starts_at'],
            'capacity' => ['nullable', 'integer', 'min:1', 'max:10000'],
        ]);
        $tz = $this->context->get()->timezone;
        $v['starts_at'] = Carbon::parse($v['starts_at'], $tz)->setTimezone(config('app.timezone'));
        $v['ends_at'] = Carbon::parse($v['ends_at'], $tz)->setTimezone(config('app.timezone'));
        $v['open_registration'] = $request->boolean('open_registration');

        return $v;
    }
}
