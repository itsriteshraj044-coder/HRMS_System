<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\Ticket;
use App\Models\TicketCategory;
use App\Models\TicketMessage;
use App\Models\User;
use App\Services\Access\RecordScope;
use App\Services\Operations\HelpdeskService;
use App\Support\Files\SecureFiles;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

class HelpdeskController extends Controller
{
    public function __construct(private readonly HelpdeskService $helpdesk, private readonly RecordScope $scope, private readonly TenantContext $context) {}

    private function isAgent(): bool
    {
        return Gate::allows('helpdesk.manage');
    }

    private function canSee(Ticket $ticket, Request $request): bool
    {
        return $this->isAgent() || $ticket->employee->user_id === $request->user()->id;
    }

    /** Requester: my tickets. Agent: the queue with filters. */
    public function index(Request $request): View
    {
        $me = $this->scope->employeeFor($request->user());
        $agent = $this->isAgent();
        $queue = $agent && $request->query('view') !== 'mine';
        $status = in_array($request->query('status'), Ticket::STATUSES, true) ? $request->query('status') : null;

        $tickets = Ticket::query()->with(['employee:id,public_id,display_name', 'category:id,name', 'assignee:id,name'])
            ->when(! $queue, fn ($q) => $q->where('employee_id', $me?->id ?? 0))
            ->when($queue && $request->query('assigned') === 'me', fn ($q) => $q->where('assigned_user_id', $request->user()->id))
            ->when($queue && $request->query('assigned') === 'none', fn ($q) => $q->whereNull('assigned_user_id'))
            ->when($status, fn ($q, $s) => $q->where('status', $s), fn ($q) => $queue ? $q->whereIn('status', ['open', 'in_progress', 'waiting']) : $q)
            ->orderByRaw("case when status in ('open','in_progress','waiting') then 0 else 1 end")->orderBy('due_at')->paginate(30)->withQueryString();

        return view('tenant.helpdesk.index', [
            'tickets' => $tickets, 'queue' => $queue, 'agent' => $agent, 'status' => $status, 'me' => $me,
            'categories' => TicketCategory::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all(),
            'stats' => $agent ? [
                'open' => Ticket::query()->whereIn('status', ['open', 'in_progress', 'waiting'])->count(),
                'overdue' => Ticket::query()->whereIn('status', ['open', 'in_progress', 'waiting'])->where('due_at', '<', now())->count(),
                'unassigned' => Ticket::query()->whereIn('status', ['open', 'in_progress', 'waiting'])->whereNull('assigned_user_id')->count(),
            ] : null,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $me = $this->scope->employeeFor($request->user()) ?? abort(403);
        abort_unless(Gate::allows('helpdesk.submit'), 403);
        $v = $request->validate([
            'ticket_category_id' => ['nullable', Rule::exists('ticket_categories', 'id')->where('tenant_id', $this->context->id())->where('is_active', true)],
            'subject' => ['required', 'string', 'max:200'], 'description' => ['required', 'string', 'max:10000'],
            'priority' => ['required', Rule::in(Ticket::PRIORITIES)], 'attachment' => ['nullable', 'file', 'max:10240'],
        ]);
        $ticket = $this->helpdesk->open($me, isset($v['ticket_category_id']) ? TicketCategory::query()->find($v['ticket_category_id']) : null,
            $v['subject'], $v['description'], $v['priority'], $request->file('attachment'), $request->user());

        return redirect()->route('tenant.helpdesk.show', $ticket)->with('status', __('helpdesk.created', ['number' => $ticket->number]));
    }

    public function show(Request $request, Ticket $ticket): View
    {
        $ticket->load(['employee', 'category', 'assignee:id,name']);
        abort_unless($this->canSee($ticket, $request), 403);
        $agent = $this->isAgent();

        return view('tenant.helpdesk.show', [
            'ticket' => $ticket, 'agent' => $agent,
            'messages' => $ticket->messages()->with('user:id,name')->when(! $agent, fn ($q) => $q->where('is_internal', false))->orderBy('id')->get(),
            'agents' => $agent ? User::query()->whereIn('id', $this->agentIds())->orderBy('name')->pluck('name', 'id')->all() : [],
            'isRequester' => $ticket->employee->user_id === $request->user()->id,
        ]);
    }

    public function reply(Request $request, Ticket $ticket): RedirectResponse
    {
        abort_unless($this->canSee($ticket, $request), 403);
        $v = $request->validate(['body' => ['required', 'string', 'max:10000'], 'attachment' => ['nullable', 'file', 'max:10240']]);
        $isAgent = $this->isAgent() && $ticket->employee->user_id !== $request->user()->id;
        $this->helpdesk->reply($ticket, $request->user(), $v['body'], $request->boolean('internal'), $isAgent, $request->file('attachment'));

        return back()->with('status', __('helpdesk.replied'));
    }

    public function update(Request $request, Ticket $ticket): RedirectResponse
    {
        $v = $request->validate([
            'status' => ['required', Rule::in(Ticket::STATUSES)],
            'assigned_user_id' => ['nullable', Rule::in($this->agentIds())],
        ]);
        $this->helpdesk->setStatus($ticket, $v['status'], isset($v['assigned_user_id']) ? (int) $v['assigned_user_id'] : null);

        return back()->with('status', __('helpdesk.updated'));
    }

    /** Requester closes a resolved ticket with a satisfaction rating. */
    public function rate(Request $request, Ticket $ticket): RedirectResponse
    {
        abort_unless($ticket->employee->user_id === $request->user()->id, 403);
        $v = $request->validate(['satisfaction' => ['required', 'integer', 'between:1,5']]);
        abort_unless($ticket->status === 'resolved', 422);
        $ticket->forceFill(['satisfaction' => $v['satisfaction'], 'status' => 'closed'])->save();

        return back()->with('status', __('helpdesk.rated'));
    }

    public function attachment(Request $request, int $messageId): Response
    {
        $m = TicketMessage::query()->with('ticket.employee')->findOrFail($messageId);
        abort_unless($m->attachment_path && $this->canSee($m->ticket, $request) && (! $m->is_internal || $this->isAgent()), 404);

        return SecureFiles::download($m->attachment_path, $m->attachment_name ?? 'attachment', true);
    }

    // ---- Categories (helpdesk.manage) ----

    public function categories(): View
    {
        return view('tenant.helpdesk.categories', [
            'categories' => TicketCategory::query()->with('defaultAssignee:id,name')->withCount('tickets')->orderBy('name')->get(),
            'agents' => User::query()->whereIn('id', $this->agentIds())->orderBy('name')->pluck('name', 'id')->all(),
        ]);
    }

    public function storeCategory(Request $request): RedirectResponse
    {
        TicketCategory::create($this->validatedCategory($request));

        return back()->with('status', __('helpdesk.category_saved'));
    }

    public function updateCategory(Request $request, int $id): RedirectResponse
    {
        TicketCategory::query()->findOrFail($id)->update($this->validatedCategory($request) + ['is_active' => $request->boolean('is_active')]);

        return back()->with('status', __('helpdesk.category_saved'));
    }

    private function validatedCategory(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:100'], 'sla_hours' => ['required', 'integer', 'min:1', 'max:2000'],
            'default_assignee_user_id' => ['nullable', Rule::in($this->agentIds())],
        ]);
    }

    /** @return list<int> members of this workspace who can work the helpdesk */
    private function agentIds(): array
    {
        $tenant = $this->context->get();

        return User::query()->whereHas('memberships', fn ($q) => $q->where('tenant_id', $tenant->id)->where('status', 'active'))->get()
            ->filter(fn (User $u) => Gate::forUser($u)->allows('helpdesk.manage'))->pluck('id')->map(fn ($i) => (int) $i)->values()->all();
    }
}
