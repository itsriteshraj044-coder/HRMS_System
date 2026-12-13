<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Document;
use App\Models\ExpenseCategory;
use App\Models\ExpenseClaim;
use App\Models\PushDevice;
use App\Models\Ticket;
use App\Models\TicketCategory;
use App\Models\Timesheet;
use App\Models\User;
use App\Services\Access\RecordScope;
use App\Services\Audit\AuditLogger;
use App\Services\Auth\AuthArea;
use App\Services\Auth\LoginResult;
use App\Services\Auth\LoginService;
use App\Services\Modules\ModuleManager;
use App\Services\Operations\DocumentService;
use App\Services\Operations\HelpdeskService;
use App\Services\Payroll\FinanceService;
use App\Services\Work\TimesheetService;
use App\Support\Money;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * API v1 extensions: token sign-in for apps, push device registration and
 * write endpoints for expenses, timesheets, helpdesk tickets and documents.
 * Same module, permission and record-scope rules as the web app.
 */
class ApiExtensionsController extends Controller
{
    public const MAX_TOKENS = 10;

    public function __construct(private readonly RecordScope $scope, private readonly TenantContext $context, private readonly ModuleManager $modules) {}

    private function module(string $key): void
    {
        abort_unless($this->modules->isUsable($key), 404, __('api.errors.module'));
    }

    private function allow(string $permission): void
    {
        abort_unless(Gate::allows($permission), 403, __('api.errors.forbidden'));
    }

    private function me(Request $request)
    {
        return $this->scope->employeeFor($request->user()) ?? abort(404, __('api.errors.no_employee'));
    }

    // ---- Auth ----

    /** POST auth/token — email + password (+ otp when MFA is on) → bearer token for this workspace. */
    public function issueToken(Request $request, LoginService $login): JsonResponse
    {
        $v = $request->validate([
            'email' => ['required', 'email', 'max:190'], 'password' => ['required', 'string', 'max:200'], 'otp' => ['nullable', 'string', 'max:32'],
            'device_name' => ['required', 'string', 'max:80'], 'access' => ['nullable', Rule::in(['read', 'write'])],
        ]);
        $tenant = $this->context->get();
        [$result, $user] = $login->attemptStateless(AuthArea::tenant($tenant), $v['email'], $v['password'], $v['otp'] ?? null, $request);
        if ($result === LoginResult::MfaRequired) {
            return response()->json(['message' => __('api.errors.mfa_required'), 'mfa_required' => true], 401);
        }
        if ($result === LoginResult::Throttled) {
            return response()->json(['message' => __('auth.throttle_generic')], 429);
        }
        if (! $user instanceof User) {
            return response()->json(['message' => __('api.errors.credentials')], 401);
        }
        if (! Gate::forUser($user)->allows('api.access')) {
            return response()->json(['message' => __('api.errors.no_access')], 403);
        }
        if ($user->tokens()->where('tenant_id', $tenant->id)->count() >= self::MAX_TOKENS) {
            $user->tokens()->where('tenant_id', $tenant->id)->oldest()->first()?->delete(); // rotate the oldest
        }
        $abilities = ($v['access'] ?? 'write') === 'write' ? ['read', 'write'] : ['read'];
        $token = $user->createToken(mb_substr($v['device_name'], 0, 80), $abilities, now()->addDays(90));
        $token->accessToken->forceFill(['tenant_id' => $tenant->id])->save();
        app(AuditLogger::class)->log('api_token.created', null, new: ['name' => $v['device_name'], 'via' => 'api', 'access' => $abilities]);

        return response()->json(['data' => ['token' => $token->plainTextToken, 'token_type' => 'Bearer', 'abilities' => $abilities,
            'expires_at' => $token->accessToken->expires_at?->toIso8601String()]], 201);
    }

    /** DELETE auth/token — revoke the token used for this call. */
    public function revokeToken(Request $request): JsonResponse
    {
        $token = $request->user()->currentAccessToken();
        PushDevice::query()->where('user_id', $request->user()->id)->where('label', 'token:'.$token->id)->delete();
        $token->delete();

        return response()->json(['data' => ['revoked' => true]]);
    }

    // ---- Push devices ----

    public function registerDevice(Request $request): JsonResponse
    {
        $v = $request->validate(['token' => ['required', 'string', 'min:20', 'max:512'], 'platform' => ['required', Rule::in(['android', 'ios', 'web'])]]);
        $hash = hash('sha256', $v['token']);
        $device = PushDevice::query()->firstOrNew(['token_hash' => $hash]);
        $device->fill(['user_id' => $request->user()->id, 'token' => $v['token'], 'platform' => $v['platform'],
            'label' => 'token:'.$request->user()->currentAccessToken()->id, 'last_seen_at' => now()])->save();
        // Keep at most 10 devices per member.
        PushDevice::query()->where('user_id', $request->user()->id)->orderByDesc('last_seen_at')->skip(10)->take(100)->get()->each->delete();

        return response()->json(['data' => ['registered' => true]], 201);
    }

    public function removeDevice(Request $request): JsonResponse
    {
        $v = $request->validate(['token' => ['required', 'string', 'max:512']]);
        PushDevice::query()->where('user_id', $request->user()->id)->where('token_hash', hash('sha256', $v['token']))->delete();

        return response()->json(['data' => ['removed' => true]]);
    }

    // ---- Expenses ----

    private function claimData(ExpenseClaim $c): array
    {
        return ['id' => $c->public_id, 'title' => $c->title, 'currency' => $c->currency, 'total' => Money::toDecimal($c->total_minor, $c->currency),
            'status' => $c->status, 'submitted_at' => $c->submitted_at?->toIso8601String(), 'decision_note' => $c->decision_note,
            'items' => $c->relationLoaded('items') ? $c->items->map(fn ($i) => ['category' => $i->category?->name, 'spent_on' => $i->spent_on?->toDateString(),
                'description' => $i->description, 'amount' => Money::toDecimal($i->amount_minor, $c->currency), 'has_receipt' => (bool) $i->receipt_path])->all() : null];
    }

    public function expenseCategories(): JsonResponse
    {
        $this->module('expenses');

        return response()->json(['data' => ExpenseCategory::query()->where('is_active', true)->orderBy('name')->get()
            ->map(fn ($c) => ['id' => $c->id, 'name' => $c->name, 'code' => $c->code, 'requires_receipt' => (bool) $c->requires_receipt,
                'max_amount_minor' => $c->max_amount_minor])->all()]);
    }

    public function expenses(Request $request): JsonResponse
    {
        $this->module('expenses');
        $me = $this->me($request);

        return response()->json(['data' => ExpenseClaim::query()->where('employee_id', $me->id)->latest()->limit(50)->get()->map(fn ($c) => $this->claimData($c))->all()]);
    }

    public function storeExpense(Request $request, FinanceService $finance): JsonResponse
    {
        $this->module('expenses');
        $this->allow('expenses.submit');
        $me = $this->me($request);
        $tid = $this->context->id();
        $v = $request->validate([
            'title' => ['required', 'string', 'max:200'], 'currency' => ['required', 'string', 'size:3'], 'submit' => ['nullable', 'boolean'],
            'items' => ['required', 'array', 'min:1', 'max:30'],
            'items.*.expense_category_id' => ['required', Rule::exists('expense_categories', 'id')->where('tenant_id', $tid)->where('is_active', true)],
            'items.*.spent_on' => ['required', 'date', 'before_or_equal:today'], 'items.*.description' => ['required', 'string', 'max:255'],
            'items.*.amount' => ['required', 'numeric', 'gt:0', 'max:99999999'], 'items.*.receipt' => ['nullable', 'file', 'max:10240'],
        ]);
        $items = [];
        foreach ($v['items'] as $i => $row) {
            $items[] = $row + ['receipt' => $request->file("items.$i.receipt")];
        }
        $claim = $finance->createClaim($me, $v['title'], $v['currency'], $items, (bool) ($v['submit'] ?? false));

        return response()->json(['data' => $this->claimData($claim->fresh()->load('items.category'))], 201);
    }

    // ---- Timesheets ----

    public function timesheet(Request $request, TimesheetService $timesheets): JsonResponse
    {
        $this->module('timesheets');
        $me = $this->me($request);
        $week = TimesheetService::weekStart($request->query('week'));
        $sheet = $timesheets->sheet($me, $week);

        return response()->json(['data' => [
            'week_start' => $week->toDateString(), 'status' => $sheet->exists ? $sheet->status : 'draft', 'total_minutes' => (int) $sheet->total_minutes,
            'entries' => $sheet->exists ? $sheet->entries()->get()->map(fn ($e) => ['project_id' => $e->project_id, 'task_id' => $e->task_id,
                'work_date' => $e->work_date->toDateString(), 'minutes' => $e->minutes, 'description' => $e->description])->all() : [],
            'projects' => $timesheets->projectsFor($me)->map(fn ($p) => ['id' => $p->id, 'name' => $p->name])->values()->all(),
        ]]);
    }

    public function saveTimesheet(Request $request, TimesheetService $timesheets): JsonResponse
    {
        $this->module('timesheets');
        $this->allow('timesheets.submit');
        $me = $this->me($request);
        $request->validate([
            'week' => ['required', 'date'], 'submit' => ['nullable', 'boolean'], 'rows' => ['nullable', 'array', 'max:40'],
            'rows.*.project_id' => ['nullable', 'integer'], 'rows.*.task_id' => ['nullable', 'integer'], 'rows.*.description' => ['nullable', 'string', 'max:500'],
            'rows.*.hours' => ['required', 'array', 'size:7'], 'rows.*.hours.*' => ['nullable', 'string', 'max:6'],
        ]);
        $week = TimesheetService::weekStart($request->input('week'));
        $rows = [];
        foreach ((array) $request->input('rows', []) as $row) {
            $minutes = array_map(fn ($h) => TimesheetService::parseMinutes($h === null ? null : (string) $h), array_values((array) $row['hours']));
            if (array_filter($minutes) !== []) {
                $rows[] = ['project_id' => $row['project_id'] ?? null, 'task_id' => $row['task_id'] ?? null, 'description' => $row['description'] ?? null, 'minutes' => $minutes];
            }
        }
        $sheet = $timesheets->save($me, $week, $rows, $request->boolean('submit'));

        return response()->json(['data' => ['week_start' => $week->toDateString(), 'status' => $sheet->status, 'total_minutes' => (int) $sheet->total_minutes]]);
    }

    // ---- Helpdesk ----

    private function ticketData(Ticket $t, bool $withMessages = false): array
    {
        return ['id' => $t->public_id, 'number' => $t->number, 'subject' => $t->subject, 'status' => $t->status, 'priority' => $t->priority,
            'category' => $t->category?->name, 'created_at' => $t->created_at?->toIso8601String(), 'due_at' => $t->due_at?->toIso8601String(),
            'messages' => $withMessages ? $t->messages->where('is_internal', false)->values()->map(fn ($m) => ['from' => $m->user?->name, 'body' => $m->body,
                'at' => $m->created_at?->toIso8601String()])->all() : null];
    }

    public function tickets(Request $request): JsonResponse
    {
        $this->module('helpdesk');
        $me = $this->me($request);

        return response()->json(['data' => Ticket::query()->with('category')->where('employee_id', $me->id)->latest()->limit(50)->get()->map(fn ($t) => $this->ticketData($t))->all()]);
    }

    public function storeTicket(Request $request, HelpdeskService $helpdesk): JsonResponse
    {
        $this->module('helpdesk');
        $this->allow('helpdesk.submit');
        $me = $this->me($request);
        $v = $request->validate([
            'ticket_category_id' => ['nullable', Rule::exists('ticket_categories', 'id')->where('tenant_id', $this->context->id())->where('is_active', true)],
            'subject' => ['required', 'string', 'max:200'], 'description' => ['required', 'string', 'max:10000'],
            'priority' => ['nullable', Rule::in(Ticket::PRIORITIES)], 'attachment' => ['nullable', 'file', 'max:10240'],
        ]);
        $ticket = $helpdesk->open($me, isset($v['ticket_category_id']) ? TicketCategory::query()->find($v['ticket_category_id']) : null,
            $v['subject'], $v['description'], $v['priority'] ?? 'normal', $request->file('attachment'), $request->user());

        return response()->json(['data' => $this->ticketData($ticket->load('category', 'messages.user'), true)], 201);
    }

    public function replyTicket(Request $request, string $id, HelpdeskService $helpdesk): JsonResponse
    {
        $this->module('helpdesk');
        $ticket = Ticket::query()->with('employee')->where('public_id', $id)->firstOrFail();
        // Through the API only the requester replies (agents use the web console).
        abort_unless($ticket->employee->user_id === $request->user()->id, 404);
        $v = $request->validate(['body' => ['required', 'string', 'max:10000'], 'attachment' => ['nullable', 'file', 'max:10240']]);
        $helpdesk->reply($ticket, $request->user(), $v['body'], false, false, $request->file('attachment'));

        return response()->json(['data' => $this->ticketData($ticket->fresh()->load('category', 'messages.user'), true)], 201);
    }

    // ---- Documents ----

    private function documentData(Document $d): array
    {
        return ['id' => $d->public_id, 'title' => $d->title, 'category' => $d->category, 'version' => $d->version, 'size' => $d->size,
            'expires_on' => $d->expires_on?->toDateString(), 'requires_acknowledgement' => $d->requires_acknowledgement, 'updated_at' => $d->updated_at?->toIso8601String()];
    }

    public function documents(Request $request): JsonResponse
    {
        $this->module('documents');
        $me = $this->me($request);
        $docs = Document::query()->where(fn ($q) => $q->where(fn ($q) => $q->where('employee_id', $me->id)->where('visible_to_employee', true))
            ->orWhere(fn ($q) => $q->whereNull('employee_id')->when(! Gate::allows('documents.view'), fn ($q) => $q->whereRaw('1 = 0'))))
            ->latest()->limit(100)->get();

        return response()->json(['data' => $docs->map(fn ($d) => $this->documentData($d))->all()]);
    }

    public function storeDocument(Request $request, DocumentService $documents): JsonResponse
    {
        $this->module('documents');
        $this->allow('documents.manage');
        $tid = $this->context->id();
        $v = $request->validate([
            'employee_id' => ['nullable', 'string', Rule::exists('employees', 'public_id')->where('tenant_id', $tid)],
            'title' => ['required', 'string', 'max:200'], 'category' => ['required', Rule::in(Document::CATEGORIES)],
            'description' => ['nullable', 'string', 'max:2000'], 'expires_on' => ['nullable', 'date'], 'file' => ['required', 'file', 'max:10240'],
            'visible_to_employee' => ['nullable', 'boolean'], 'requires_acknowledgement' => ['nullable', 'boolean'],
        ]);
        $employeeId = isset($v['employee_id']) ? \App\Models\Employee::query()->where('public_id', $v['employee_id'])->value('id') : null;
        abort_unless($documents->canManage($employeeId, $request->user()), 403, __('api.errors.forbidden'));
        $doc = $documents->upload([
            'employee_id' => $employeeId, 'title' => $v['title'], 'category' => $v['category'], 'description' => $v['description'] ?? null,
            'expires_on' => $v['expires_on'] ?? null, 'requires_acknowledgement' => $request->boolean('requires_acknowledgement'),
            'visible_to_employee' => $employeeId === null ? true : $request->boolean('visible_to_employee'),
        ], $request->file('file'), $request->user());

        return response()->json(['data' => $this->documentData($doc)], 201);
    }

    public function acknowledgeDocument(Request $request, string $id, DocumentService $documents): JsonResponse
    {
        $this->module('documents');
        $doc = Document::query()->where('public_id', $id)->firstOrFail();
        abort_unless($documents->canView($doc, $request->user()), 404);
        $documents->acknowledge($doc, $this->me($request));

        return response()->json(['data' => ['acknowledged' => true]]);
    }
}
