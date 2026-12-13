<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\Form;
use App\Models\FormSubmission;
use App\Models\Workflow;
use App\Models\WorkflowInstance;
use App\Services\Access\RecordScope;
use App\Services\Audit\AuditLogger;
use App\Services\Hr\EmployeeImporter;
use App\Services\Workflow\WorkflowService;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Form builder: HR designs forms; employees submit them; an optional workflow approves them. */
class FormController extends Controller
{
    public function __construct(private readonly RecordScope $scope, private readonly TenantContext $context, private readonly WorkflowService $workflows) {}

    public function index(Request $request): View
    {
        $me = $this->scope->employeeFor($request->user());
        $manage = Gate::allows('workflows.manage');

        return view('tenant.forms.index', [
            'published' => Form::query()->where('status', 'published')->orderBy('title')->get(),
            'mine' => $me ? FormSubmission::query()->with('form:id,public_id,title')->where('employee_id', $me->id)->latest()->limit(30)->get() : collect(),
            'all' => $manage ? Form::query()->withCount('submissions')->with('workflow:id,name')->latest()->get() : collect(),
            'manage' => $manage, 'me' => $me,
        ]);
    }

    public function create(): View
    {
        return view('tenant.forms.builder', ['form' => new Form(['fields' => []]), 'workflows' => Workflow::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $form = Form::create($this->validated($request) + ['created_by_user_id' => $request->user()->id]);
        app(AuditLogger::class)->log('form.created', $form, new: ['title' => $form->title]);

        return redirect()->route('tenant.forms.index')->with('status', __('forms.saved'));
    }

    public function edit(Form $form): View
    {
        return view('tenant.forms.builder', ['form' => $form, 'workflows' => Workflow::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all()]);
    }

    public function update(Request $request, Form $form): RedirectResponse
    {
        $v = $this->validated($request);
        if ($form->submissions()->exists()) {
            unset($v['fields']); // keep the structure existing answers refer to
        }
        $form->update($v);

        return redirect()->route('tenant.forms.index')->with('status', __('forms.saved'));
    }

    public function show(Request $request, Form $form): View
    {
        abort_unless($form->status === 'published' || Gate::allows('workflows.manage'), 404);

        return view('tenant.forms.fill', ['form' => $form, 'me' => $this->scope->employeeFor($request->user())]);
    }

    public function submit(Request $request, Form $form): RedirectResponse
    {
        abort_unless($form->status === 'published', 404);
        $me = $this->scope->employeeFor($request->user()) ?? abort(403);
        if (! $form->allow_multiple && FormSubmission::query()->where('form_id', $form->id)->where('employee_id', $me->id)->whereIn('status', ['submitted', 'approved'])->exists()) {
            throw ValidationException::withMessages(['answers' => __('forms.errors.once')]);
        }
        $rules = [];
        foreach ($form->fields as $f) {
            $rules['answers.'.$f['key']] = array_merge([($f['required'] ?? false) && $f['type'] !== 'checkbox' ? 'required' : 'nullable'], match ($f['type']) {
                'number' => ['numeric'], 'date' => ['date'], 'select' => [Rule::in($f['options'] ?? [])], 'checkbox' => ['boolean'],
                'textarea' => ['string', 'max:5000'], default => ['string', 'max:500'],
            });
        }
        $v = $request->validate($rules, [], collect($form->fields)->mapWithKeys(fn ($f) => ['answers.'.$f['key'] => $f['label']])->all());
        $data = [];
        foreach ($form->fields as $f) {
            $raw = $v['answers'][$f['key']] ?? null;
            $data[$f['key']] = $f['type'] === 'checkbox' ? (bool) $raw : ($raw === null || $raw === '' ? null : (string) $raw);
        }
        $submission = DB::transaction(function () use ($form, $me, $data, $request) {
            $s = FormSubmission::create(['form_id' => $form->id, 'employee_id' => $me->id, 'data' => $data, 'status' => $form->workflow_id ? 'submitted' : 'approved']);
            if ($form->workflow_id) {
                $this->workflows->start($form->workflow, $s, $request->user(), $me, $form->title.' — '.$me->display_name);
            }

            return $s;
        });

        return redirect()->route('tenant.forms.submission', $submission)->with('status', __('forms.submitted'));
    }

    public function submission(Request $request, FormSubmission $submission): View
    {
        $submission->load(['form', 'employee']);
        $instance = WorkflowInstance::query()->where('subject_type', 'form_submission')->where('subject_id', $submission->id)->latest('id')->first();
        $isOwner = $submission->employee->user_id === $request->user()->id;
        $approver = $instance && ($this->workflows->canAct($instance, $request->user()) || $instance->actions()->where('user_id', $request->user()->id)->exists());
        abort_unless($isOwner || $approver || Gate::allows('workflows.manage'), 404);

        return view('tenant.forms.submission', ['submission' => $submission, 'instance' => $instance, 'isOwner' => $isOwner]);
    }

    public function submissions(Request $request, Form $form): View|StreamedResponse
    {
        $q = FormSubmission::query()->with('employee:id,public_id,display_name,employee_code')->where('form_id', $form->id)->latest();
        if ($request->query('format') === 'csv') {
            $tenant = $this->context->get();

            return response()->streamDownload(function () use ($q, $form, $tenant) {
                $this->context->runAs($tenant, function () use ($q, $form) {
                    $out = fopen('php://output', 'w');
                    fputcsv($out, array_merge([__('forms.employee'), __('forms.status'), __('forms.submitted_at')], array_column($form->fields, 'label')));
                    foreach ($q->cursor() as $s) {
                        $row = [$s->employee->display_name, __('forms.statuses.'.$s->status), $s->created_at->toDateTimeString()];
                        foreach ($form->fields as $f) {
                            $val = $s->data[$f['key']] ?? null;
                            $row[] = is_bool($val) ? ($val ? __('common.yes') : __('common.no')) : (string) $val;
                        }
                        fputcsv($out, array_map([EmployeeImporter::class, 'csvSafe'], $row));
                    }
                    fclose($out);
                });
            }, Str::slug($form->title).'-submissions.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
        }

        return view('tenant.forms.submissions', ['form' => $form, 'submissions' => $q->paginate(30)]);
    }

    private function validated(Request $request): array
    {
        $v = $request->validate([
            'title' => ['required', 'string', 'max:200'], 'description' => ['nullable', 'string', 'max:3000'],
            'status' => ['required', Rule::in(['draft', 'published', 'closed'])],
            'workflow_id' => ['nullable', Rule::exists('workflows', 'id')->where('tenant_id', $this->context->id())],
            'fields' => ['required', 'array', 'min:1', 'max:40'],
            'fields.*.label' => ['required', 'string', 'max:200'], 'fields.*.type' => ['required', Rule::in(Form::FIELD_TYPES)],
            'fields.*.options' => ['nullable', 'string', 'max:2000'],
        ]);
        $fields = [];
        $keys = [];
        foreach (array_values($v['fields']) as $i => $f) {
            $key = Str::slug(Str::ascii($f['label']), '_') ?: 'field';
            $key = mb_substr(preg_replace('/[^a-z0-9_]/', '', $key) ?: 'field', 0, 40);
            while (in_array($key, $keys, true)) {
                $key .= '_'.$i;
            }
            $keys[] = $key;
            $options = null;
            if ($f['type'] === 'select') {
                $options = array_values(array_unique(array_filter(array_map('trim', preg_split('/\r?\n|,/', (string) ($f['options'] ?? ''))))));
                if (count($options) < 2) {
                    throw ValidationException::withMessages(["fields.$i.options" => __('surveys.errors.options')]);
                }
            }
            $fields[] = ['key' => $key, 'label' => $f['label'], 'type' => $f['type'], 'options' => $options, 'required' => ! empty($request->input("fields.$i.required"))];
        }

        return ['title' => $v['title'], 'description' => $v['description'] ?? null, 'status' => $v['status'], 'workflow_id' => $v['workflow_id'] ?? null,
            'fields' => $fields, 'allow_multiple' => $request->boolean('allow_multiple')];
    }
}
