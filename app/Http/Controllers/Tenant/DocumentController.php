<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\Document;
use App\Models\DocumentAcknowledgement;
use App\Models\Employee;
use App\Notifications\InfoNotification;
use App\Services\Access\RecordScope;
use App\Services\Operations\DocumentService;
use App\Support\Files\SecureFiles;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

class DocumentController extends Controller
{
    public function __construct(private readonly DocumentService $documents, private readonly RecordScope $scope, private readonly TenantContext $context) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        $me = $this->scope->employeeFor($user);
        $category = in_array($request->query('category'), Document::CATEGORIES, true) ? $request->query('category') : null;
        $company = Document::query()->whereNull('employee_id')->when($category, fn ($q, $c) => $q->where('category', $c))->orderByDesc('requires_acknowledgement')->orderBy('title')->get();
        $acked = $me ? DocumentAcknowledgement::query()->where('employee_id', $me->id)->get()->map(fn ($a) => $a->document_id.':'.$a->version)->all() : [];

        return view('tenant.documents.index', [
            'company' => $company, 'category' => $category, 'acked' => $acked, 'me' => $me,
            'mine' => $me ? Document::query()->where('employee_id', $me->id)->where('visible_to_employee', true)->orderBy('title')->get() : collect(),
            'canManageCompany' => $this->documents->canManage(null, $user),
            'expiring' => Gate::allows('documents.manage') ? $this->scope->applyByEmployee(Document::query()->whereNotNull('employee_id'), $user, 'documents.manage')
                ->with('employee:id,public_id,display_name')->whereNotNull('expires_on')->whereDate('expires_on', '<=', today()->addDays(30))->orderBy('expires_on')->limit(20)->get() : collect(),
        ]);
    }

    /** Employee's documents (HR view). */
    public function employee(Request $request, Employee $employee): View
    {
        abort_unless($this->documents->canManage($employee->id, $request->user()) || (Gate::allows('documents.view') && $this->scope->canSeeEmployee($request->user(), 'documents.view', $employee) && $employee->user_id !== $request->user()->id), 403);

        return view('tenant.documents.employee', [
            'employee' => $employee,
            'documents' => Document::query()->where('employee_id', $employee->id)->orderBy('category')->orderBy('title')->get(),
            'canManage' => $this->documents->canManage($employee->id, $request->user()),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $tid = $this->context->id();
        $v = $request->validate([
            'employee_id' => ['nullable', Rule::exists('employees', 'id')->where('tenant_id', $tid)],
            'title' => ['required', 'string', 'max:200'], 'category' => ['required', Rule::in(Document::CATEGORIES)],
            'description' => ['nullable', 'string', 'max:2000'], 'expires_on' => ['nullable', 'date'],
            'file' => ['required', 'file', 'max:10240'],
        ]);
        $employeeId = isset($v['employee_id']) ? (int) $v['employee_id'] : null;
        abort_unless($this->documents->canManage($employeeId, $request->user()), 403);
        $doc = $this->documents->upload([
            'employee_id' => $employeeId, 'title' => $v['title'], 'category' => $v['category'], 'description' => $v['description'] ?? null,
            'expires_on' => $v['expires_on'] ?? null, 'requires_acknowledgement' => $request->boolean('requires_acknowledgement'),
            'visible_to_employee' => $employeeId === null ? true : $request->boolean('visible_to_employee'),
        ], $request->file('file'), $request->user());
        if ($employeeId && $doc->visible_to_employee) {
            Employee::query()->with('user')->find($employeeId)?->user?->notify(new InfoNotification('document_shared', ['title' => $doc->title], route('tenant.documents.index')));
        }

        return back()->with('status', __('documents.uploaded'));
    }

    public function show(Request $request, Document $document): View
    {
        abort_unless($this->documents->canView($document, $request->user()), 403);
        $canManage = $this->documents->canManage($document->employee_id, $request->user());
        $me = $this->scope->employeeFor($request->user());

        return view('tenant.documents.show', [
            'document' => $document->load(['versions' => fn ($q) => $q->latest('version'), 'employee:id,public_id,display_name', 'uploadedBy:id,name']),
            'canManage' => $canManage, 'me' => $me,
            'acknowledged' => $this->documents->hasAcknowledged($document, $me),
            'ackCount' => $canManage && $document->requires_acknowledgement ? DocumentAcknowledgement::query()->where('document_id', $document->id)->where('version', $document->version)->count() : null,
            'audience' => $canManage && $document->requires_acknowledgement && $document->employee_id === null ? Employee::query()->current()->count() : null,
            'pending' => $canManage && $document->requires_acknowledgement && $document->employee_id === null
                ? Employee::query()->current()->whereNotIn('id', DocumentAcknowledgement::query()->where('document_id', $document->id)->where('version', $document->version)->select('employee_id'))->orderBy('display_name')->limit(100)->pluck('display_name')
                : collect(),
        ]);
    }

    public function download(Request $request, Document $document, ?int $version = null): Response
    {
        abort_unless($this->documents->canView($document, $request->user()), 403);
        $path = $document->path;
        if ($version !== null) {
            abort_unless($this->documents->canManage($document->employee_id, $request->user()), 403);
            $path = $document->versions()->where('version', $version)->value('path') ?? abort(404);
        }

        return SecureFiles::download($path, $document->title, $request->boolean('inline'));
    }

    public function version(Request $request, Document $document): RedirectResponse
    {
        abort_unless($this->documents->canManage($document->employee_id, $request->user()), 403);
        $request->validate(['file' => ['required', 'file', 'max:10240']]);
        $this->documents->newVersion($document, $request->file('file'), $request->user());

        return back()->with('status', __('documents.versioned'));
    }

    public function acknowledge(Request $request, Document $document): RedirectResponse
    {
        abort_unless($this->documents->canView($document, $request->user()), 403);
        $me = $this->scope->employeeFor($request->user()) ?? abort(403);
        $this->documents->acknowledge($document, $me);

        return back()->with('status', __('documents.acknowledged'));
    }

    public function destroy(Request $request, Document $document): RedirectResponse
    {
        abort_unless($this->documents->canManage($document->employee_id, $request->user()), 403);
        $employee = $document->employee;
        $this->documents->delete($document);

        return $employee ? redirect()->route('tenant.documents.employee', $employee)->with('status', __('documents.deleted'))
            : redirect()->route('tenant.documents.index')->with('status', __('documents.deleted'));
    }
}
