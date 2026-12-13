<?php

namespace App\Services\Operations;

use App\Models\ComplianceItem;
use App\Models\ComplianceLog;
use App\Models\User;
use App\Notifications\InfoNotification;
use App\Services\Audit\AuditLogger;
use App\Support\Files\SecureFiles;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

class ComplianceService
{
    public function __construct(private readonly AuditLogger $audit, private readonly TenantContext $context) {}

    /** Record completion for the current period and roll recurring items forward. */
    public function complete(ComplianceItem $item, string $completedOn, ?string $note, ?UploadedFile $evidence, User $by): ComplianceLog
    {
        $stored = $evidence ? SecureFiles::store($evidence, 'compliance', errorKey: 'evidence') : null;

        return DB::transaction(function () use ($item, $completedOn, $note, $stored, $by) {
            $log = ComplianceLog::create(['compliance_item_id' => $item->id, 'period_due_on' => $item->due_on->toDateString(), 'completed_on' => $completedOn,
                'note' => $note, 'evidence_path' => $stored['path'] ?? null, 'user_id' => $by->id]);
            $next = self::nextDue($item);
            $item->forceFill([
                'last_completed_on' => $completedOn, 'reminded_at' => null,
                'due_on' => $next ?? $item->due_on, 'is_active' => $next !== null,
            ])->save();
            $this->audit->log('compliance.completed', $item, new: ['period' => $log->period_due_on->toDateString()]);

            return $log;
        });
    }

    public static function nextDue(ComplianceItem $item): ?\Illuminate\Support\Carbon
    {
        $d = $item->due_on->copy();

        return match ($item->frequency) {
            'monthly' => $d->addMonthNoOverflow(),
            'quarterly' => $d->addMonthsNoOverflow(3),
            'half_yearly' => $d->addMonthsNoOverflow(6),
            'yearly' => $d->addYearNoOverflow(),
            default => null,
        };
    }

    /** Remind owners once per period when within the reminder window. Returns count. */
    public function sendReminders(): int
    {
        $n = 0;
        foreach (ComplianceItem::query()->where('is_active', true)->whereNull('reminded_at')->whereNotNull('owner_user_id')->with('owner')->get() as $item) {
            if ($item->due_on->copy()->subDays($item->remind_days_before)->lte(today())) {
                $item->owner?->notify(new InfoNotification('compliance_due', ['title' => $item->title, 'date' => $item->due_on->toFormattedDateString()],
                    route('tenant.compliance.show', ['tenant' => $this->context->get()->slug, 'id' => $item->id])));
                $item->forceFill(['reminded_at' => now()])->save();
                $n++;
            }
        }

        return $n;
    }
}
