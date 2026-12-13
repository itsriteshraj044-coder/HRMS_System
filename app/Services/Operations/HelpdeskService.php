<?php

namespace App\Services\Operations;

use App\Models\Employee;
use App\Models\Ticket;
use App\Models\TicketCategory;
use App\Models\TicketMessage;
use App\Models\User;
use App\Notifications\Hr\RequestSubmittedNotification;
use App\Notifications\InfoNotification;
use App\Services\Audit\AuditLogger;
use App\Services\Support\NumberSequence;
use App\Support\Files\SecureFiles;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Tickets: numbered per workspace (HD-2026-000001), SLA due time from the
 * category, first-response tracking, internal notes hidden from the
 * requester, and an hourly SLA-breach check that notifies the assignee.
 */
class HelpdeskService
{
    public const PRIORITY_FACTOR = ['low' => 2.0, 'normal' => 1.0, 'high' => 0.5, 'urgent' => 0.25];

    public function __construct(
        private readonly NumberSequence $numbers,
        private readonly AuditLogger $audit,
        private readonly TenantContext $context,
    ) {}

    public function open(Employee $employee, ?TicketCategory $category, string $subject, string $description, string $priority, ?UploadedFile $file, User $by): Ticket
    {
        $stored = $file ? SecureFiles::store($file, 'helpdesk', errorKey: 'attachment') : null;
        $ticket = DB::transaction(function () use ($employee, $category, $subject, $description, $priority, $stored, $by, $file) {
            $tid = $this->context->id();
            $hours = ($category?->sla_hours ?? 48) * (self::PRIORITY_FACTOR[$priority] ?? 1.0);
            $ticket = Ticket::create([
                'number' => $this->numbers->formatted('HD', 'ticket', $tid), 'employee_id' => $employee->id, 'ticket_category_id' => $category?->id,
                'subject' => $subject, 'description' => $description, 'priority' => $priority,
                'assigned_user_id' => $category?->default_assignee_user_id, 'due_at' => now()->addMinutes((int) round($hours * 60)),
            ]);
            if ($stored) {
                TicketMessage::create(['ticket_id' => $ticket->id, 'user_id' => $by->id, 'body' => '—', 'attachment_path' => $stored['path'], 'attachment_name' => mb_substr($file->getClientOriginalName(), 0, 200)]);
            }

            return $ticket;
        });
        $ticket->loadMissing('assignee');
        $ticket->assignee?->notify(new RequestSubmittedNotification('ticket', $employee->display_name, $ticket->number.' · '.$subject,
            route('tenant.helpdesk.show', ['tenant' => $this->context->get()->slug, 'ticket' => $ticket->public_id])));

        return $ticket;
    }

    public function reply(Ticket $ticket, User $user, string $body, bool $internal, bool $isAgent, ?UploadedFile $file): TicketMessage
    {
        if ($ticket->status === 'closed') {
            throw ValidationException::withMessages(['body' => __('helpdesk.errors.closed')]);
        }
        $stored = $file ? SecureFiles::store($file, 'helpdesk', errorKey: 'attachment') : null;

        return DB::transaction(function () use ($ticket, $user, $body, $internal, $isAgent, $stored, $file) {
            $m = TicketMessage::create(['ticket_id' => $ticket->id, 'user_id' => $user->id, 'body' => $body, 'is_internal' => $isAgent && $internal,
                'attachment_path' => $stored['path'] ?? null, 'attachment_name' => $file ? mb_substr($file->getClientOriginalName(), 0, 200) : null]);
            $updates = [];
            if ($isAgent && ! $internal) {
                $updates['first_response_at'] = $ticket->first_response_at ?? now();
                if ($ticket->status === 'open') {
                    $updates['status'] = 'in_progress';
                }
                $ticket->loadMissing('employee.user');
                $ticket->employee->user?->notify(new InfoNotification('ticket_reply', ['number' => $ticket->number, 'subject' => $ticket->subject],
                    route('tenant.helpdesk.show', ['tenant' => $this->context->get()->slug, 'ticket' => $ticket->public_id])));
            } elseif (! $isAgent && in_array($ticket->status, ['waiting', 'resolved'], true)) {
                $updates['status'] = 'open'; // requester replied: back to the queue
                $updates['resolved_at'] = null;
            }
            if ($updates) {
                $ticket->forceFill($updates)->save();
            }

            return $m;
        });
    }

    public function setStatus(Ticket $ticket, string $status, ?int $assignee): void
    {
        $ticket->forceFill([
            'status' => $status, 'assigned_user_id' => $assignee,
            'resolved_at' => in_array($status, ['resolved', 'closed'], true) ? ($ticket->resolved_at ?? now()) : null,
        ])->save();
        $this->audit->log('ticket.'.$status, $ticket);
    }

    /** Notify once per ticket when the SLA due time passes while still open. Returns count. */
    public function flagBreaches(): int
    {
        $n = 0;
        foreach (Ticket::query()->whereIn('status', ['open', 'in_progress', 'waiting'])->whereNull('sla_breached_at')->where('due_at', '<', now())->with('assignee')->get() as $t) {
            $t->forceFill(['sla_breached_at' => now()])->save();
            $t->assignee?->notify(new InfoNotification('ticket_breach', ['number' => $t->number, 'subject' => $t->subject],
                route('tenant.helpdesk.show', ['tenant' => $this->context->get()->slug, 'ticket' => $t->public_id])));
            $n++;
        }

        return $n;
    }
}
