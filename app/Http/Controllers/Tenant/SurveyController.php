<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\Survey;
use App\Models\SurveyAnswer;
use App\Models\SurveyQuestion;
use App\Models\SurveyResponse;
use App\Notifications\InfoNotification;
use App\Services\Access\RecordScope;
use App\Services\Audit\AuditLogger;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Surveys with rating, eNPS, single/multiple choice and free-text
 * questions. One response per person is enforced with an HMAC of
 * (survey, employee); anonymous surveys never store the employee id, and
 * results are only shown in aggregate (text answers without names).
 */
class SurveyController extends Controller
{
    /** Results for groups smaller than this are hidden on anonymous surveys. */
    public const MIN_RESPONSES = 3;

    public function __construct(private readonly RecordScope $scope, private readonly TenantContext $context) {}

    private function hash(Survey $survey, int $employeeId): string
    {
        return hash_hmac('sha256', 'survey:'.$survey->id.':employee:'.$employeeId, (string) config('app.key'));
    }

    public function index(Request $request): View
    {
        $me = $this->scope->employeeFor($request->user());
        $answered = $me ? SurveyResponse::query()->whereIn('respondent_hash', Survey::query()->pluck('id')->map(fn ($id) => hash_hmac('sha256', 'survey:'.$id.':employee:'.$me->id, (string) config('app.key'))))->pluck('survey_id')->all() : [];
        $manage = Gate::allows('surveys.manage');

        return view('tenant.surveys.index', [
            'open' => Survey::query()->where('status', 'open')->where(fn ($q) => $q->whereNull('closes_on')->orWhereDate('closes_on', '>=', today()))->orderBy('closes_on')->get(),
            'answered' => $answered,
            'all' => $manage ? Survey::query()->withCount('responses')->latest()->get() : collect(),
            'manage' => $manage, 'me' => $me,
        ]);
    }

    public function show(Request $request, Survey $survey): View
    {
        $me = $this->scope->employeeFor($request->user());
        $manage = Gate::allows('surveys.manage');
        abort_unless($survey->status !== 'draft' || $manage, 404);

        return view('tenant.surveys.show', [
            'survey' => $survey->load(['questions' => fn ($q) => $q->orderBy('sort_order')->orderBy('id')]),
            'answered' => $me && SurveyResponse::query()->where('survey_id', $survey->id)->where('respondent_hash', $this->hash($survey, $me->id))->exists(),
            'me' => $me, 'manage' => $manage,
        ]);
    }

    public function respond(Request $request, Survey $survey): RedirectResponse
    {
        $me = $this->scope->employeeFor($request->user()) ?? abort(403);
        if (! $survey->isOpen()) {
            throw ValidationException::withMessages(['answers' => __('surveys.errors.closed')]);
        }
        $questions = $survey->questions()->get();
        $answers = (array) $request->input('answers', []);
        $clean = [];
        foreach ($questions as $q) {
            $raw = $answers[$q->id] ?? null;
            $value = match ($q->type) {
                'rating' => filter_var($raw, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 5]]) ?: null,
                'nps' => is_numeric($raw) && (int) $raw >= 0 && (int) $raw <= 10 ? (int) $raw : null,
                'single' => is_string($raw) && in_array($raw, $q->options ?? [], true) ? $raw : null,
                'multiple' => is_array($raw) ? array_values(array_intersect($q->options ?? [], $raw)) ?: null : null,
                default => is_string($raw) && trim($raw) !== '' ? mb_substr(trim($raw), 0, 3000) : null,
            };
            if ($value === null && $q->is_required) {
                throw ValidationException::withMessages(["answers.{$q->id}" => __('surveys.errors.required', ['question' => $q->label])]);
            }
            if ($value !== null) {
                $clean[$q->id] = $value;
            }
        }
        try {
            DB::transaction(function () use ($survey, $me, $clean) {
                $r = SurveyResponse::create(['survey_id' => $survey->id, 'employee_id' => $survey->is_anonymous ? null : $me->id, 'respondent_hash' => $this->hash($survey, $me->id)]);
                foreach ($clean as $qid => $value) {
                    SurveyAnswer::create(['survey_response_id' => $r->id, 'survey_question_id' => $qid, 'value' => ['v' => $value]]);
                }
            });
        } catch (QueryException) {
            throw ValidationException::withMessages(['answers' => __('surveys.errors.already')]);
        }

        return redirect()->route('tenant.surveys.index')->with('status', __('surveys.thanks'));
    }

    // ---- Management ----

    public function store(Request $request): RedirectResponse
    {
        $v = $request->validate(['title' => ['required', 'string', 'max:200'], 'description' => ['nullable', 'string', 'max:3000'], 'closes_on' => ['nullable', 'date', 'after_or_equal:today']]);
        $survey = Survey::create($v + ['is_anonymous' => $request->boolean('is_anonymous'), 'created_by_user_id' => $request->user()->id]);

        return redirect()->route('tenant.surveys.edit', $survey)->with('status', __('surveys.saved'));
    }

    public function edit(Survey $survey): View
    {
        return view('tenant.surveys.edit', ['survey' => $survey->load(['questions' => fn ($q) => $q->orderBy('sort_order')->orderBy('id')])]);
    }

    public function addQuestion(Request $request, Survey $survey): RedirectResponse
    {
        abort_unless($survey->status === 'draft', 422, __('surveys.errors.locked'));
        $v = $request->validate([
            'type' => ['required', Rule::in(SurveyQuestion::TYPES)], 'label' => ['required', 'string', 'max:500'],
            'options' => ['nullable', 'required_if:type,single,multiple', 'string', 'max:2000'],
        ]);
        $options = in_array($v['type'], ['single', 'multiple'], true)
            ? array_values(array_unique(array_filter(array_map(fn ($o) => mb_substr(trim($o), 0, 200), preg_split('/\r?\n/', (string) $v['options']))))) : null;
        if ($options !== null && count($options) < 2) {
            throw ValidationException::withMessages(['options' => __('surveys.errors.options')]);
        }
        SurveyQuestion::create(['survey_id' => $survey->id, 'type' => $v['type'], 'label' => $v['label'], 'options' => $options,
            'is_required' => $request->boolean('is_required'), 'sort_order' => $survey->questions()->count()]);

        return back()->with('status', __('surveys.question_added'));
    }

    public function removeQuestion(Survey $survey, int $questionId): RedirectResponse
    {
        abort_unless($survey->status === 'draft', 422, __('surveys.errors.locked'));
        $survey->questions()->whereKey($questionId)->delete();

        return back()->with('status', __('surveys.saved'));
    }

    public function status(Request $request, Survey $survey): RedirectResponse
    {
        $v = $request->validate(['status' => ['required', Rule::in(['open', 'closed'])]]);
        if ($v['status'] === 'open' && $survey->questions()->count() === 0) {
            throw ValidationException::withMessages(['action' => __('surveys.errors.no_questions')]);
        }
        $wasDraft = $survey->status === 'draft';
        $survey->forceFill(['status' => $v['status']])->save();
        app(AuditLogger::class)->log('survey.'.$v['status'], $survey);
        if ($v['status'] === 'open' && $wasDraft && $request->boolean('notify')) {
            $users = \App\Models\User::query()->whereIn('id', Employee::query()->current()->whereNotNull('user_id')->pluck('user_id'))->get();
            Notification::send($users, new InfoNotification('survey_open', ['title' => $survey->title], route('tenant.surveys.show', $survey)));
        }

        return back()->with('status', __('surveys.status_changed'));
    }

    public function results(Survey $survey): View
    {
        $survey->load(['questions' => fn ($q) => $q->orderBy('sort_order')->orderBy('id')]);
        $total = $survey->responses()->count();
        $hidden = $survey->is_anonymous && $total < self::MIN_RESPONSES;
        $results = [];
        if (! $hidden) {
            foreach ($survey->questions as $q) {
                $values = SurveyAnswer::query()->where('survey_question_id', $q->id)->pluck('value')->map(fn ($v) => $v['v'] ?? null)->filter(fn ($v) => $v !== null);
                $results[$q->id] = match ($q->type) {
                    'rating' => ['avg' => $values->avg(), 'dist' => collect(range(1, 5))->mapWithKeys(fn ($i) => [$i => $values->filter(fn ($v) => (int) $v === $i)->count()])->all(), 'n' => $values->count()],
                    'nps' => (function () use ($values) {
                        $n = $values->count();
                        $promoters = $values->filter(fn ($v) => $v >= 9)->count();
                        $detractors = $values->filter(fn ($v) => $v <= 6)->count();

                        return ['n' => $n, 'promoters' => $promoters, 'passives' => $n - $promoters - $detractors, 'detractors' => $detractors, 'score' => $n ? (int) round(($promoters - $detractors) * 100 / $n) : null];
                    })(),
                    'single', 'multiple' => ['n' => $values->count(), 'counts' => collect($q->options ?? [])->mapWithKeys(fn ($o) => [$o => $values->filter(fn ($v) => is_array($v) ? in_array($o, $v, true) : $v === $o)->count()])->all()],
                    default => ['n' => $values->count(), 'texts' => $values->shuffle()->take(200)->values()->all()],
                };
            }
        }

        return view('tenant.surveys.results', ['survey' => $survey, 'total' => $total, 'hidden' => $hidden, 'results' => $results, 'min' => self::MIN_RESPONSES]);
    }
}
