<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\HrLetter;
use App\Models\LetterTemplate;
use App\Models\Workflow;
use App\Services\Access\RecordScope;
use App\Services\Audit\AuditLogger;
use App\Services\Customisation\LetterService;
use App\Services\Workflow\WorkflowService;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

class LetterController extends Controller
{
    public function __construct(private readonly LetterService $letters, private readonly RecordScope $scope, private readonly TenantContext $context) {}

    public function index(Request $request): View
    {
        $me = $this->scope->employeeFor($request->user());
        $manage = Gate::allows('hr_letters.manage');

        return view('tenant.letters.index', [
            'mine' => $me ? HrLetter::query()->where('employee_id', $me->id)->where(fn ($q) => $q->where('visible_to_employee', true)->orWhere('status', '!=', 'issued'))->latest()->get() : collect(),
            'requestable' => LetterTemplate::query()->where('is_active', true)->where('is_requestable', true)->orderBy('name')->get(),
            'queue' => $manage ? HrLetter::query()->with(['employee:id,public_id,display_name', 'template:id,name'])->where('status', 'requested')->oldest()->get() : collect(),
            'issued' => $manage ? HrLetter::query()->with('employee:id,display_name')->where('status', 'issued')->latest('issued_at')->paginate(20) : null,
            'templates' => $manage ? LetterTemplate::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all() : [],
            'employees' => $manage ? Employee::query()->orderBy('display_name')->pluck('display_name', 'id')->all() : [],
            'manage' => $manage, 'me' => $me,
        ]);
    }

    /** Employee requests a letter (optionally through an approval workflow). */
    public function request(Request $request): RedirectResponse
    {
        $me = $this->scope->employeeFor($request->user()) ?? abort(403);
        abort_unless(Gate::allows('hr_letters.request'), 403);
        $v = $request->validate([
            'letter_template_id' => ['required', Rule::exists('letter_templates', 'id')->where('tenant_id', $this->context->id())->where('is_active', true)->where('is_requestable', true)],
            'purpose' => ['required', 'string', 'max:500'],
        ]);
        $template = LetterTemplate::query()->with('workflow')->findOrFail($v['letter_template_id']);
        DB::transaction(function () use ($template, $me, $v, $request) {
            $letter = HrLetter::create(['letter_template_id' => $template->id, 'employee_id' => $me->id, 'title' => $template->name, 'purpose' => $v['purpose'],
                'status' => $template->workflow && $template->workflow->is_active ? 'pending_approval' : 'requested']);
            if ($letter->status === 'pending_approval') {
                app(WorkflowService::class)->start($template->workflow, $letter, $request->user(), $me, $template->name.' — '.$me->display_name);
            }
        });

        return back()->with('status', __('letters.requested'));
    }

    /** HR: compose (from a request or fresh) with a rendered preview. */
    public function compose(Request $request): View
    {
        $letter = $request->query('letter') ? HrLetter::query()->with(['employee', 'template'])->where('status', 'requested')->where('public_id', $request->query('letter'))->firstOrFail() : null;
        $employee = $letter?->employee ?? ($request->query('employee') ? Employee::query()->findOrFail($request->query('employee')) : null);
        $template = $letter?->template ?? ($request->query('template') ? LetterTemplate::query()->findOrFail($request->query('template')) : null);
        abort_unless($employee && $template, 422);

        return view('tenant.letters.compose', [
            'letter' => $letter, 'employee' => $employee, 'template' => $template,
            'body' => $this->letters->render($template->body, $employee, $request->user()),
        ]);
    }

    public function issue(Request $request): RedirectResponse
    {
        $tid = $this->context->id();
        $v = $request->validate([
            'letter' => ['nullable', 'string'],
            'employee_id' => ['required', Rule::exists('employees', 'id')->where('tenant_id', $tid)],
            'letter_template_id' => ['nullable', Rule::exists('letter_templates', 'id')->where('tenant_id', $tid)],
            'title' => ['required', 'string', 'max:200'], 'body' => ['required', 'string', 'max:50000'],
        ]);
        $letter = ! empty($v['letter'])
            ? HrLetter::query()->where('status', 'requested')->where('public_id', $v['letter'])->where('employee_id', $v['employee_id'])->firstOrFail()
            : HrLetter::create(['employee_id' => $v['employee_id'], 'letter_template_id' => $v['letter_template_id'] ?? null, 'title' => $v['title'], 'status' => 'requested']);
        $letter->visible_to_employee = $request->boolean('visible_to_employee');
        $letter->save();
        $this->letters->issue($letter->load('employee.user', 'template'), $request->user(), $v['body'], $v['title']);

        return redirect()->route('tenant.letters.show', $letter)->with('status', __('letters.issued'));
    }

    public function reject(Request $request, HrLetter $letter): RedirectResponse
    {
        abort_unless($letter->status === 'requested', 422);
        $v = $request->validate(['decision_note' => ['required', 'string', 'max:500']]);
        $letter->forceFill(['status' => 'rejected', 'decision_note' => $v['decision_note']])->save();

        return back()->with('status', __('letters.rejected'));
    }

    public function show(Request $request, HrLetter $letter): View
    {
        $this->authorizeView($request, $letter);

        return view('tenant.letters.show', ['letter' => $letter->load(['employee', 'issuedBy:id,name', 'template:id,name']), 'manage' => Gate::allows('hr_letters.manage')]);
    }

    public function pdf(Request $request, HrLetter $letter): Response
    {
        $this->authorizeView($request, $letter);
        abort_unless($letter->status === 'issued', 404);

        return $this->letters->pdf($letter);
    }

    // ---- Templates ----

    public function templates(): View
    {
        return view('tenant.letters.templates', [
            'templates' => LetterTemplate::query()->with('workflow:id,name')->withCount('letters')->orderBy('name')->get(),
            'placeholders' => $this->letters->placeholders(),
            'workflows' => Workflow::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all(),
        ]);
    }

    public function storeTemplate(Request $request): RedirectResponse
    {
        $t = LetterTemplate::create($this->validatedTemplate($request));
        app(AuditLogger::class)->log('letter_template.created', $t, new: ['name' => $t->name]);

        return back()->with('status', __('letters.template_saved'));
    }

    public function updateTemplate(Request $request, int $id): RedirectResponse
    {
        LetterTemplate::query()->findOrFail($id)->update($this->validatedTemplate($request) + ['is_active' => $request->boolean('is_active')]);

        return back()->with('status', __('letters.template_saved'));
    }

    private function validatedTemplate(Request $request): array
    {
        $v = $request->validate([
            'name' => ['required', 'string', 'max:150'], 'category' => ['required', Rule::in(LetterTemplate::CATEGORIES)], 'body' => ['required', 'string', 'max:50000'],
            'workflow_id' => ['nullable', Rule::exists('workflows', 'id')->where('tenant_id', $this->context->id())],
        ]);
        if (preg_match_all('/\{\{\s*([^}]+?)\s*\}\}/', $v['body'], $m)) {
            $known = array_map(fn ($p) => trim($p, '{}'), array_keys($this->letters->placeholders()));
            $unknown = array_diff(array_map('strtolower', $m[1]), $known);
            if ($unknown) {
                throw ValidationException::withMessages(['body' => __('letters.errors.placeholders', ['list' => implode(', ', $unknown)])]);
            }
        }

        return $v + ['is_requestable' => $request->boolean('is_requestable')];
    }

    private function authorizeView(Request $request, HrLetter $letter): void
    {
        $isOwner = $letter->employee->user_id === $request->user()->id;
        abort_unless(Gate::allows('hr_letters.manage') || ($isOwner && ($letter->status !== 'issued' || $letter->visible_to_employee)), 404);
    }
}
