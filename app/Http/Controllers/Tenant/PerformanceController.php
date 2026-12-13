<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\Goal;
use App\Models\PerformanceReview;
use App\Models\ReviewCycle;
use App\Notifications\InfoNotification;
use App\Services\Access\RecordScope;
use App\Services\Audit\AuditLogger;
use App\Services\Performance\GoalService;
use App\Services\Performance\PerformanceService;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class PerformanceController extends Controller
{
    public function __construct(
        private readonly PerformanceService $performance,
        private readonly RecordScope $scope,
        private readonly TenantContext $context,
    ) {}

    /** My reviews + reviews waiting for me as a reviewer. */
    public function index(Request $request): View
    {
        $user = $request->user();
        $me = $this->scope->employeeFor($user);
        $toReview = PerformanceReview::query()->with(['employee:id,public_id,first_name,last_name,display_name,photo_path', 'cycle:id,name,due_on,status'])
            ->where('status', 'manager_pending')->whereHas('cycle', fn ($q) => $q->where('status', 'active'))
            ->where(function ($q) use ($me, $user) {
                $q->where('reviewer_employee_id', $me?->id ?? 0);
                if (Gate::allows('performance.review')) {
                    $ids = $this->scope->visibleEmployeeIds($user, 'performance.review');
                    $ids === null ? $q->orWhereRaw('1 = 1') : $q->orWhereIn('employee_id', $ids ?: [0]);
                }
            })
            ->when($me, fn ($q) => $q->where('employee_id', '!=', $me->id))->orderBy('id')->get();

        return view('tenant.performance.index', [
            'mine' => $me ? PerformanceReview::query()->with('cycle')->where('employee_id', $me->id)->whereHas('cycle', fn ($q) => $q->where('status', '!=', 'draft'))->latest('id')->get() : collect(),
            'toReview' => $toReview,
            'feedbackRequests' => $me ? \App\Models\ReviewFeedback::query()->with('review.employee:id,display_name', 'review.cycle:id,name,status')
                ->where('reviewer_employee_id', $me->id)->where('status', 'pending')->whereHas('review.cycle', fn ($q) => $q->where('status', 'active'))->get() : collect(),
        ]);
    }

    public function show(Request $request, int $id): View
    {
        $review = PerformanceReview::query()->with(['cycle', 'employee.designation', 'reviewer', 'reviewedBy:id,name'])->findOrFail($id);
        abort_unless($this->performance->canView($review, $request->user()), 403);
        $isSubject = $this->performance->isSubject($review, $request->user());

        return view('tenant.performance.review', [
            'review' => $review,
            'isSubject' => $isSubject,
            'canManagerReview' => $this->performance->canManagerReview($review, $request->user()),
            'feedback' => app(\App\Services\Performance\FeedbackService::class)->visibleTo($review, $request->user()),
            'canRequestFeedback' => $canRequest = app(\App\Services\Performance\FeedbackService::class)->canRequest($review, $request->user()),
            'colleagues' => $canRequest ? \App\Models\Employee::query()->current()->whereKeyNot($review->employee_id)->orderBy('display_name')->pluck('display_name', 'id')->all() : [],
            // The subject only sees the manager's assessment once it is complete.
            'showManager' => ! $isSubject || $review->status === 'completed',
            'goals' => Goal::query()->where('employee_id', $review->employee_id)
                ->where(fn ($q) => $q->where('review_cycle_id', $review->review_cycle_id)->orWhereNull('review_cycle_id'))->get(),
        ]);
    }

    public function submitSelf(Request $request, int $id): RedirectResponse
    {
        $review = PerformanceReview::query()->with('cycle', 'employee')->findOrFail($id);
        $max = count($review->cycle->scale());
        $v = $request->validate(['self_rating' => ['required', 'integer', 'between:1,'.$max], 'self_comments' => ['required', 'string', 'max:5000']]);
        $this->performance->submitSelf($review, $request->user(), (int) $v['self_rating'], $v['self_comments']);

        return back()->with('status', __('performance.self_submitted'));
    }

    public function submitManager(Request $request, int $id): RedirectResponse
    {
        $max = count(PerformanceReview::query()->with('cycle')->findOrFail($id)->cycle->scale());
        $v = $request->validate([
            'manager_rating' => ['required', 'integer', 'between:1,'.$max], 'manager_comments' => ['required', 'string', 'max:5000'],
            'strengths' => ['nullable', 'string', 'max:3000'], 'improvements' => ['nullable', 'string', 'max:3000'],
        ]);
        $this->performance->submitManager(PerformanceReview::query()->with('cycle', 'employee.user')->findOrFail($id), $request->user(), $v);

        return back()->with('status', __('performance.manager_submitted'));
    }

    public function acknowledge(Request $request, int $id): RedirectResponse
    {
        $this->performance->acknowledge(PerformanceReview::query()->with('employee')->findOrFail($id), $request->user());

        return back()->with('status', __('performance.acknowledged'));
    }

    // ---- Cycles (performance.manage) ----

    public function cycles(): View
    {
        return view('tenant.performance.cycles', [
            'cycles' => ReviewCycle::query()->withCount(['reviews', 'reviews as completed_count' => fn ($q) => $q->where('status', 'completed')])->latest('period_end')->get(),
            'departments' => Department::query()->orderBy('name')->pluck('name', 'id')->all(),
        ]);
    }

    public function storeCycle(Request $request): RedirectResponse
    {
        $v = $request->validate([
            'name' => ['required', 'string', 'max:120'], 'period_start' => ['required', 'date'], 'period_end' => ['required', 'date', 'after_or_equal:period_start'],
            'due_on' => ['nullable', 'date'], 'rating_scale' => ['nullable', 'string', 'max:1000'],
        ]);
        $scale = array_values(array_filter(array_map(fn ($l) => mb_substr(trim($l), 0, 60), preg_split('/\r?\n/', (string) ($v['rating_scale'] ?? '')))));
        if ($scale !== [] && (count($scale) < 2 || count($scale) > 10)) {
            throw \Illuminate\Validation\ValidationException::withMessages(['rating_scale' => __('performance.errors.scale')]);
        }
        unset($v['rating_scale']);
        $cycle = ReviewCycle::create($v + ['self_review' => $request->boolean('self_review'), 'rating_scale' => $scale ?: null,
            'feedback_enabled' => $request->boolean('feedback_enabled'), 'feedback_anonymous' => $request->boolean('feedback_anonymous')]);
        app(AuditLogger::class)->log('performance.cycle_created', $cycle, new: ['name' => $cycle->name]);

        return redirect()->route('tenant.performance.cycles.show', $cycle->id)->with('status', __('performance.cycle_saved'));
    }

    public function showCycle(Request $request, int $id): View
    {
        $cycle = ReviewCycle::query()->findOrFail($id);
        $status = in_array($request->query('status'), ['self_pending', 'manager_pending', 'completed'], true) ? $request->query('status') : null;
        $reviews = $cycle->reviews()->with(['employee:id,public_id,first_name,last_name,display_name,photo_path,department_id', 'employee.department:id,name', 'reviewer:id,display_name'])
            ->when($status, fn ($q, $s) => $q->where('status', $s))->orderBy('id')->paginate(50)->withQueryString();
        $ratings = $cycle->reviews()->whereNotNull('manager_rating')->selectRaw('manager_rating, count(*) as c')->groupBy('manager_rating')->pluck('c', 'manager_rating');

        return view('tenant.performance.cycle', [
            'cycle' => $cycle, 'reviews' => $reviews, 'status' => $status, 'ratings' => $ratings,
            'counts' => $cycle->reviews()->selectRaw('status, count(*) as c')->groupBy('status')->pluck('c', 'status'),
            'departments' => Department::query()->orderBy('name')->pluck('name', 'id')->all(),
        ]);
    }

    public function launch(Request $request, int $id): RedirectResponse
    {
        $cycle = ReviewCycle::query()->findOrFail($id);
        $v = $request->validate(['department_id' => ['nullable', Rule::exists('departments', 'id')->where('tenant_id', $this->context->id())]]);
        $count = $this->performance->launch($cycle, isset($v['department_id']) ? (int) $v['department_id'] : null);
        if ($cycle->self_review) {
            foreach (PerformanceReview::query()->where('review_cycle_id', $cycle->id)->with('employee.user')->get() as $r) {
                $r->employee->user?->notify(new InfoNotification('review_open', ['cycle' => $cycle->name, 'due' => $cycle->due_on?->toFormattedDateString() ?? '—'],
                    route('tenant.performance.reviews.show', ['id' => $r->id])));
            }
        }

        return back()->with('status', __('performance.launched', ['count' => $count]));
    }

    public function close(int $id): RedirectResponse
    {
        $this->performance->close(ReviewCycle::query()->findOrFail($id));

        return back()->with('status', __('performance.closed'));
    }
}
