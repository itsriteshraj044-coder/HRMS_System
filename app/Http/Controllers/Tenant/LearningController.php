<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\Course;
use App\Models\CourseAssignment;
use App\Models\Department;
use App\Models\Employee;
use App\Services\Access\RecordScope;
use App\Services\Audit\AuditLogger;
use App\Services\Learning\LearningService;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class LearningController extends Controller
{
    public function __construct(
        private readonly LearningService $learning,
        private readonly RecordScope $scope,
        private readonly TenantContext $context,
    ) {}

    /** Catalogue of published courses + my assignments. */
    public function index(Request $request): View
    {
        $me = $this->scope->employeeFor($request->user());
        $mine = $me ? CourseAssignment::query()->with('course')->where('employee_id', $me->id)->whereHas('course', fn ($q) => $q->where('status', '!=', 'archived'))
            ->orderByRaw("case status when 'completed' then 1 else 0 end")->orderBy('due_on')->get() : collect();
        $q = trim((string) $request->query('q'));

        return view('tenant.learning.index', [
            'mine' => $mine,
            'courses' => Course::query()->where('status', 'published')
                ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('title', 'like', '%'.addcslashes($q, '%_\\').'%')->orWhere('category', 'like', '%'.addcslashes($q, '%_\\').'%')))
                ->orderBy('title')->paginate(24)->withQueryString(),
            'assignedIds' => $mine->pluck('course_id')->all(),
            'q' => $q,
        ]);
    }

    public function show(Request $request, Course $course): View
    {
        $me = $this->scope->employeeFor($request->user());
        $assignment = $me ? CourseAssignment::query()->where('course_id', $course->id)->where('employee_id', $me->id)->first() : null;
        abort_unless($course->status === 'published' || $assignment || Gate::allows('learning.manage'), 404);

        return view('tenant.learning.show', ['course' => $course, 'assignment' => $assignment, 'me' => $me,
            'sessions' => $course->sessions()->where('status', 'scheduled')->where('starts_at', '>', now())->orderBy('starts_at')->get()]);
    }

    public function enroll(Request $request, Course $course): RedirectResponse
    {
        $me = $this->scope->employeeFor($request->user()) ?? abort(403);
        $this->learning->enroll($course, $me);

        return back()->with('status', __('learning.enrolled'));
    }

    public function progress(Request $request, Course $course): RedirectResponse
    {
        $me = $this->scope->employeeFor($request->user()) ?? abort(403);
        $a = CourseAssignment::query()->where('course_id', $course->id)->where('employee_id', $me->id)->firstOrFail();
        $v = $request->validate(['progress' => ['required', 'integer', 'between:0,100']]);
        $this->learning->progress($a, (int) $v['progress']);

        return back()->with('status', (int) $v['progress'] >= 100 ? __('learning.completed') : __('learning.progress_saved'));
    }

    // ---- Management (learning.manage) ----

    public function courses(Request $request): View
    {
        return view('tenant.learning.courses', [
            'courses' => Course::query()->withCount(['assignments', 'assignments as completed_count' => fn ($q) => $q->where('status', 'completed')])
                ->orderByRaw("case status when 'published' then 0 when 'draft' then 1 else 2 end")->orderBy('title')->paginate(30),
        ]);
    }

    public function create(): View
    {
        return view('tenant.learning.form', ['course' => new Course(['self_enroll' => true])]);
    }

    public function store(Request $request): RedirectResponse
    {
        $course = Course::create($this->validated($request));
        app(AuditLogger::class)->log('learning.course_created', $course, new: ['title' => $course->title]);

        return redirect()->route('tenant.learning.courses.manage', $course)->with('status', __('learning.saved'));
    }

    public function edit(Course $course): View
    {
        return view('tenant.learning.form', ['course' => $course]);
    }

    public function update(Request $request, Course $course): RedirectResponse
    {
        $course->update($this->validated($request));

        return redirect()->route('tenant.learning.courses.manage', $course)->with('status', __('learning.saved'));
    }

    /** Assignment progress for one course + assign form. */
    public function manage(Request $request, Course $course): View
    {
        $status = in_array($request->query('status'), ['assigned', 'in_progress', 'completed', 'overdue'], true) ? $request->query('status') : null;

        return view('tenant.learning.manage', [
            'course' => $course,
            'assignments' => $course->assignments()->with('employee:id,public_id,first_name,last_name,display_name,photo_path,department_id', 'employee.department:id,name')
                ->when($status === 'overdue', fn ($q) => $q->where('status', '!=', 'completed')->whereDate('due_on', '<', today()))
                ->when($status && $status !== 'overdue', fn ($q) => $q->where('status', $status))
                ->orderBy('status')->orderBy('due_on')->paginate(50)->withQueryString(),
            'status' => $status,
            'employees' => Employee::query()->current()->orderBy('display_name')->pluck('display_name', 'id')->all(),
            'departments' => Department::query()->orderBy('name')->pluck('name', 'id')->all(),
        ]);
    }

    public function assign(Request $request, Course $course): RedirectResponse
    {
        $tid = $this->context->id();
        $v = $request->validate([
            'employee_ids' => ['nullable', 'array', 'max:2000'], 'employee_ids.*' => [Rule::exists('employees', 'id')->where('tenant_id', $tid)],
            'department_id' => ['nullable', Rule::exists('departments', 'id')->where('tenant_id', $tid)],
            'everyone' => ['nullable', 'boolean'],
            'due_on' => ['nullable', 'date', 'after_or_equal:today'],
        ]);
        $ids = array_map('intval', $v['employee_ids'] ?? []);
        if (! empty($v['department_id'])) {
            $ids = array_merge($ids, Employee::query()->current()->whereIn('department_id', Department::query()->findOrFail($v['department_id'])->descendantIdsWithSelf())->pluck('id')->all());
        }
        if ($request->boolean('everyone')) {
            $ids = array_merge($ids, Employee::query()->current()->pluck('id')->all());
        }
        if ($ids === []) {
            return back()->withErrors(['employee_ids' => __('learning.errors.no_one')]);
        }
        $count = $this->learning->assign($course, array_values(array_unique($ids)), $v['due_on'] ?? null, $request->user());

        return back()->with('status', __('learning.assigned', ['count' => $count]));
    }

    public function record(Request $request, int $id): RedirectResponse
    {
        $a = CourseAssignment::query()->findOrFail($id);
        $v = $request->validate(['score' => ['nullable', 'integer', 'between:0,100']]);
        $this->learning->complete($a, isset($v['score']) ? (int) $v['score'] : null);

        return back()->with('status', __('learning.completed'));
    }

    private function validated(Request $request): array
    {
        $v = $request->validate([
            'title' => ['required', 'string', 'max:200'], 'category' => ['nullable', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:3000'], 'content' => ['nullable', 'string', 'max:100000'],
            'content_url' => ['nullable', 'url:https', 'max:255'], 'duration_minutes' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'validity_months' => ['nullable', 'integer', 'min:1', 'max:120'],
            'status' => ['required', Rule::in(Course::STATUSES)],
        ]);
        $v['is_mandatory'] = $request->boolean('is_mandatory');
        $v['self_enroll'] = $request->boolean('self_enroll');

        return $v;
    }
}
