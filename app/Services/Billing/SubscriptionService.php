<?php

namespace App\Services\Billing;

use App\Enums\TenantStatus;
use App\Models\Coupon;
use App\Models\Invoice;
use App\Models\Plan;
use App\Models\PlatformAdmin;
use App\Models\Subscription;
use App\Models\Tenant;
use App\Notifications\Billing\SubscriptionNotice;
use App\Services\Audit\AuditLogger;
use App\Support\Money;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Subscription lifecycle:
 *
 *   trialing ──(trial ends, auto-renew)──▶ active ──(period ends)──▶ renewed (new invoice)
 *       │                                    │
 *       └─(no auto-renew)─▶ expired          ├─(invoice overdue)─▶ past_due ─(grace over)─▶ expired
 *                                            └─(cancel)──────────▶ cancelled
 *
 * Expired / cancelled workspaces keep all data; access is restricted per
 * config('billing.expired_access'). Paying the outstanding invoice restores
 * full access.
 */
class SubscriptionService
{
    public function __construct(
        private readonly Pricing $pricing,
        private readonly InvoiceService $invoices,
        private readonly Entitlements $entitlements,
        private readonly AuditLogger $audit,
        private readonly TenantContext $context,
    ) {}

    /**
     * @param  array{trial?:bool,trial_days?:?int,quantity?:int,module_keys?:list<string>,coupon?:?Coupon,auto_renew?:bool,notes?:?string}  $opts
     */
    public function subscribe(Tenant $tenant, Plan $plan, array $opts = []): Subscription
    {
        if (! $plan->is_active) {
            throw ValidationException::withMessages(['plan' => __('billing.plan_inactive')]);
        }
        $modules = $this->validModules($plan, $opts['module_keys'] ?? []);
        $trialDays = ($opts['trial'] ?? false) ? (int) ($opts['trial_days'] ?? $plan->trial_days) : 0;
        $now = now();

        $sub = DB::transaction(fn () => $this->context->bypass(function () use ($tenant, $plan, $opts, $modules, $trialDays, $now) {
            Subscription::withoutTenancy()->where('tenant_id', $tenant->id)->whereNull('ended_at')
                ->update(['status' => Subscription::REPLACED, 'ended_at' => $now, 'updated_at' => $now]);

            $sub = new Subscription([
                'plan_id' => $plan->id,
                'billing_interval' => $plan->billing_interval,
                'currency' => $plan->currency,
                'price_minor' => $plan->price_minor,
                'per_employee_minor' => $plan->per_employee_minor,
                'included_employees' => $plan->included_employees,
                'quantity' => max(0, (int) ($opts['quantity'] ?? $this->entitlements->usage($tenant, 'max_employees'))),
                'module_keys' => $modules,
                'coupon_id' => ($opts['coupon'] ?? null)?->id,
                'auto_renew' => $opts['auto_renew'] ?? ! $plan->isLifetime(),
                'notes' => $opts['notes'] ?? null,
                'current_period_start' => $now,
            ]);
            $sub->tenant_id = $tenant->id;

            if ($trialDays > 0) {
                $sub->fill(['status' => Subscription::TRIALING, 'trial_ends_at' => $now->copy()->addDays($trialDays), 'current_period_end' => $now->copy()->addDays($trialDays)]);
            } else {
                $sub->fill(['status' => Subscription::ACTIVE, 'current_period_end' => $this->pricing->periodEnd($plan, $now)]);
            }
            $sub->save();
            $sub->setRelation('plan', $plan);

            return $sub;
        }));

        if ($sub->status === Subscription::ACTIVE) {
            $this->invoiceFirstPeriod($tenant, $sub, $opts['coupon'] ?? null);
        }

        $this->entitlements->syncModules($tenant, $sub);
        $this->syncTenantStatus($tenant, $sub);
        $this->audit->log('subscription.started', $sub, tenant: $tenant, new: ['plan' => $plan->key, 'status' => $sub->status, 'trial_days' => $trialDays]);

        return $sub;
    }

    /**
     * Upgrades (higher period price) and interval changes apply immediately
     * with a prorated invoice; downgrades are scheduled for the period end.
     */
    public function changePlan(Subscription $sub, Plan $plan, array $opts = []): Subscription
    {
        if (! $plan->is_active) {
            throw ValidationException::withMessages(['plan' => __('billing.plan_inactive')]);
        }
        if ($plan->currency !== $sub->currency) {
            throw ValidationException::withMessages(['plan' => __('billing.plan_currency_mismatch')]);
        }
        $tenant = $this->tenantOf($sub);
        $modules = $this->validModules($plan, $opts['module_keys'] ?? array_values(array_intersect($sub->module_keys ?? [], array_keys($plan->module_prices ?? []))));
        $quantity = (int) ($opts['quantity'] ?? $sub->quantity);
        $old = $sub->plan;

        if ($sub->status === Subscription::TRIALING) {
            $this->applyPlan($sub, $plan, $quantity, $modules);
            $this->entitlements->syncModules($tenant, $sub);
            $this->audit->log('subscription.plan_changed', $sub, tenant: $tenant, old: ['plan' => $old->key], new: ['plan' => $plan->key, 'trial' => true]);

            return $sub;
        }

        $oldAmount = $this->pricing->subscriptionPeriodAmount($sub);
        $newAmount = $this->pricing->periodAmount($plan, $quantity, $modules);
        $sameInterval = $old->billing_interval === $plan->billing_interval;

        if ($sameInterval && $newAmount < $oldAmount && ! $plan->isLifetime()) {
            $this->context->bypass(fn () => $sub->forceFill(['scheduled_plan_id' => $plan->id])->save());
            $this->audit->log('subscription.downgrade_scheduled', $sub, tenant: $tenant, old: ['plan' => $old->key], new: ['plan' => $plan->key, 'effective' => $sub->current_period_end?->toDateString()]);

            return $sub;
        }

        $now = now();
        [$remaining, $total] = $this->pricing->remainingFraction($sub, $now);
        $credit = Money::ratio($oldAmount, $remaining, $total);
        $items = [];
        if ($credit > 0) {
            $items[] = $this->pricing->item('proration_credit', __('billing.items.proration_credit', ['plan' => $old->name]), 1, -$credit);
        }

        DB::transaction(function () use ($sub, $plan, $quantity, $modules, $sameInterval, $now, $remaining, $total, &$items) {
            if ($sameInterval) {
                $charge = Money::ratio($this->pricing->periodAmount($plan, $quantity, $modules), $remaining, $total);
                $items[] = $this->pricing->item('proration_charge', __('billing.items.proration_charge', ['plan' => $plan->name]), 1, $charge);
                $this->applyPlan($sub, $plan, $quantity, $modules);
            } else {
                $this->applyPlan($sub, $plan, $quantity, $modules, [
                    'current_period_start' => $now,
                    'current_period_end' => $this->pricing->periodEnd($plan, $now),
                ]);
                foreach ($this->pricing->periodItems($plan, $quantity, $modules) as $item) {
                    $items[] = $item;
                }
            }
        });

        if (array_filter(array_column($items, 'amount_minor')) !== []) {
            $this->invoices->create($tenant, $items, [
                'kind' => 'proration', 'subscription' => $sub,
                'period_start' => $now->toDateString(), 'period_end' => $sub->current_period_end?->toDateString(),
            ]);
        }

        $this->entitlements->syncModules($tenant, $sub);
        $this->audit->log('subscription.plan_changed', $sub, tenant: $tenant, old: ['plan' => $old->key, 'amount' => $oldAmount], new: ['plan' => $plan->key, 'amount' => $newAmount]);

        return $sub;
    }

    public function cancel(Subscription $sub, bool $immediately = false): void
    {
        $tenant = $this->tenantOf($sub);
        $this->context->bypass(function () use ($sub, $immediately) {
            $immediately
                ? $sub->forceFill(['status' => Subscription::CANCELLED, 'cancelled_at' => now(), 'auto_renew' => false])->save()
                : $sub->forceFill(['cancel_at_period_end' => true, 'cancelled_at' => now()])->save();
        });
        if ($immediately) {
            $this->syncTenantStatus($tenant, $sub);
        }
        $this->audit->log('subscription.cancelled', $sub, tenant: $tenant, new: ['immediately' => $immediately]);
    }

    public function resume(Subscription $sub): void
    {
        if (! $sub->cancel_at_period_end || $sub->status === Subscription::CANCELLED) {
            throw ValidationException::withMessages(['subscription' => __('billing.subscription.not_resumable')]);
        }
        $this->context->bypass(fn () => $sub->forceFill(['cancel_at_period_end' => false, 'cancelled_at' => null])->save());
        $this->audit->log('subscription.resumed', $sub, tenant: $this->tenantOf($sub));
    }

    public function extendTrial(Subscription $sub, int $days): void
    {
        if ($sub->status !== Subscription::TRIALING) {
            throw ValidationException::withMessages(['days' => __('billing.subscription.not_trialing')]);
        }
        $this->context->bypass(fn () => $sub->forceFill([
            'trial_ends_at' => $sub->trial_ends_at->copy()->addDays($days),
            'current_period_end' => $sub->trial_ends_at->copy()->addDays($days),
            'reminders_sent' => null,
        ])->save());
        $this->syncTenantStatus($this->tenantOf($sub), $sub);
        $this->audit->log('subscription.trial_extended', $sub, tenant: $this->tenantOf($sub), new: ['days' => $days, 'until' => $sub->trial_ends_at->toDateString()]);
    }

    public function convertTrial(Subscription $sub): void
    {
        $now = now();
        $this->context->bypass(fn () => $sub->forceFill([
            'status' => Subscription::ACTIVE,
            'current_period_start' => $now,
            'current_period_end' => $this->pricing->periodEnd($sub->plan, $now),
            'reminders_sent' => null,
        ])->save());
        $tenant = $this->tenantOf($sub);
        $this->invoiceFirstPeriod($tenant, $sub, $sub->coupon);
        $this->syncTenantStatus($tenant, $sub);
        $this->audit->log('subscription.trial_converted', $sub, tenant: $tenant);
    }

    /** Start the next billing period (applies scheduled downgrades, refreshes seats). */
    public function renew(Subscription $sub, ?CarbonInterface $from = null): void
    {
        $tenant = $this->tenantOf($sub);
        $start = $from ? Carbon::instance($from) : ($sub->current_period_end ?? now());

        DB::transaction(function () use ($sub, $tenant, $start) {
            if ($sub->scheduled_plan_id) {
                $plan = Plan::findOrFail($sub->scheduled_plan_id);
                $this->applyPlan($sub, $plan, $sub->quantity, array_values(array_intersect($sub->module_keys ?? [], array_keys($plan->module_prices ?? []))), ['scheduled_plan_id' => null]);
            }
            $quantity = $sub->plan->billing_model === 'per_employee' ? max($sub->quantity, $this->entitlements->usage($tenant, 'max_employees')) : $sub->quantity;

            $this->context->bypass(fn () => $sub->forceFill([
                'quantity' => $quantity,
                'current_period_start' => $start,
                'current_period_end' => $this->pricing->periodEnd($sub->plan, $start),
                'reminders_sent' => null,
            ])->save());

            $items = $this->pricing->periodItems($sub->plan, $sub->quantity, $sub->module_keys ?? [], $sub->only(['price_minor', 'per_employee_minor', 'included_employees']));
            if ($items !== []) {
                $this->invoices->create($tenant, $items, [
                    'kind' => 'renewal', 'subscription' => $sub,
                    'period_start' => $sub->current_period_start->toDateString(),
                    'period_end' => $sub->current_period_end?->toDateString(),
                ]);
            }
        });

        $this->entitlements->syncModules($tenant, $sub);
        $this->audit->log('subscription.renewed', $sub, tenant: $tenant, new: ['period_end' => $sub->current_period_end?->toDateString()]);
    }

    /** Called when an invoice becomes fully paid. */
    public function invoiceSettled(Invoice $invoice): void
    {
        if ($invoice->subscription_id === null) {
            return;
        }
        $sub = $this->context->bypass(fn () => Subscription::withoutTenancy()->with('plan')->find($invoice->subscription_id));
        if ($sub === null || $sub->ended_at !== null || ! in_array($sub->status, [Subscription::PAST_DUE, Subscription::GRACE, Subscription::EXPIRED], true)) {
            return;
        }
        if ($this->hasOverdueInvoices($sub)) {
            return;
        }

        $tenant = $this->tenantOf($sub);
        $this->context->bypass(fn () => $sub->forceFill(['status' => Subscription::ACTIVE, 'grace_ends_at' => null, 'expired_at' => null])->save());
        if ($sub->current_period_end !== null && $sub->current_period_end->isPast() && $sub->auto_renew) {
            $this->renew($sub, now());
        }
        $this->syncTenantStatus($tenant, $sub);
        $this->audit->log('subscription.reinstated', $sub, tenant: $tenant);
    }

    /**
     * Daily lifecycle run (scheduler). Idempotent: safe to run more than once a day.
     *
     * @return array<string,int>
     */
    public function runLifecycle(?CarbonInterface $now = null): array
    {
        $now = $now ? Carbon::instance($now) : now();
        $stats = ['converted' => 0, 'renewed' => 0, 'past_due' => 0, 'expired' => 0, 'cancelled' => 0, 'reminders' => 0];

        $subs = fn (array $statuses) => $this->context->bypass(fn () => Subscription::withoutTenancy()->with('plan')
            ->whereNull('ended_at')->whereIn('status', $statuses)->get());

        foreach ($subs([Subscription::TRIALING]) as $sub) {
            if ($sub->trial_ends_at !== null && $sub->trial_ends_at->lessThanOrEqualTo($now)) {
                if ($sub->auto_renew && ! $sub->cancel_at_period_end) {
                    $this->convertTrial($sub);
                    $stats['converted']++;
                } else {
                    $this->expire($sub);
                    $stats['expired']++;
                }
            }
        }

        foreach ($subs([Subscription::ACTIVE, Subscription::PAST_DUE, Subscription::GRACE]) as $sub) {
            if ($sub->current_period_end === null || $sub->current_period_end->greaterThan($now)) {
                continue;
            }
            if ($sub->cancel_at_period_end) {
                $this->context->bypass(fn () => $sub->forceFill(['status' => Subscription::CANCELLED])->save());
                $this->syncTenantStatus($this->tenantOf($sub), $sub);
                $this->audit->log('subscription.ended', $sub, tenant: $this->tenantOf($sub));
                $stats['cancelled']++;
            } elseif (! $sub->auto_renew) {
                $this->expire($sub);
                $stats['expired']++;
            } elseif ($sub->status === Subscription::ACTIVE) {
                $this->renew($sub);
                $stats['renewed']++;
            }
        }

        foreach ($subs([Subscription::ACTIVE, Subscription::PAST_DUE]) as $sub) {
            $oldestDue = $this->oldestOverdueDueDate($sub, $now);
            if ($oldestDue === null) {
                continue;
            }
            $graceEnds = $oldestDue->copy()->endOfDay()->addDays($sub->plan->grace_days);
            if ($graceEnds->lessThanOrEqualTo($now)) {
                $this->expire($sub);
                $stats['expired']++;
            } elseif ($sub->status === Subscription::ACTIVE) {
                $this->context->bypass(fn () => $sub->forceFill(['status' => Subscription::PAST_DUE, 'grace_ends_at' => $graceEnds])->save());
                $this->notify($this->tenantOf($sub), $sub, 'past_due');
                $this->audit->log('subscription.past_due', $sub, tenant: $this->tenantOf($sub), new: ['grace_ends_at' => $graceEnds->toDateString()]);
                $stats['past_due']++;
            }
        }

        $stats['reminders'] = $this->sendReminders($now);

        return $stats;
    }

    public function expire(Subscription $sub): void
    {
        $this->context->bypass(fn () => $sub->forceFill(['status' => Subscription::EXPIRED, 'expired_at' => now()])->save());
        $tenant = $this->tenantOf($sub);
        $this->syncTenantStatus($tenant, $sub);
        $this->notify($tenant, $sub, 'expired');
        $this->audit->log('subscription.expired', $sub, tenant: $tenant);
    }

    /** Mirror subscription state onto the workspace (never overrides suspension/archival). */
    public function syncTenantStatus(Tenant $tenant, Subscription $sub): void
    {
        if (in_array($tenant->status, [TenantStatus::Suspended, TenantStatus::Archived], true)) {
            return;
        }
        $status = match ($sub->status) {
            Subscription::TRIALING => TenantStatus::Trial,
            Subscription::ACTIVE, Subscription::PAST_DUE, Subscription::GRACE => TenantStatus::Active,
            default => TenantStatus::Expired,
        };
        $tenant->forceFill([
            'status' => $status,
            'trial_ends_at' => $sub->status === Subscription::TRIALING ? $sub->trial_ends_at : $tenant->trial_ends_at,
            'activated_at' => $status === TenantStatus::Active ? ($tenant->activated_at ?? now()) : $tenant->activated_at,
        ])->save();
    }

    private function sendReminders(Carbon $now): int
    {
        $sent = 0;
        // Ascending: the nearest offset that applies wins; larger ones are marked as covered.
        $days = collect(config('billing.reminder_days', [7, 3, 1]))->map(fn ($d) => (int) $d)->sort()->values()->all();
        $subs = $this->context->bypass(fn () => Subscription::withoutTenancy()->with('plan')->whereNull('ended_at')
            ->whereIn('status', [Subscription::TRIALING, Subscription::ACTIVE])->get());

        foreach ($subs as $sub) {
            $trial = $sub->status === Subscription::TRIALING;
            $end = $trial ? $sub->trial_ends_at : $sub->current_period_end;
            if ($end === null || $end->lessThanOrEqualTo($now) || (! $trial && (! $sub->auto_renew || $sub->cancel_at_period_end))) {
                continue;
            }
            $left = (int) ceil($now->diffInSeconds($end) / 86400);
            $sentKeys = $sub->reminders_sent ?? [];
            foreach ($days as $d) {
                $key = ($trial ? 'trial' : 'renewal').':'.$d;
                if ($left <= $d && ! in_array($key, $sentKeys, true)) {
                    $this->notify($this->tenantOf($sub), $sub, $trial ? 'trial_ending' : 'renewal_reminder', $left);
                    // Mark this and every larger offset so a late run doesn't send a burst.
                    foreach ($days as $other) {
                        if ($other >= $d) {
                            $sentKeys[] = ($trial ? 'trial' : 'renewal').':'.$other;
                        }
                    }
                    $this->context->bypass(fn () => $sub->forceFill(['reminders_sent' => array_values(array_unique($sentKeys))])->save());
                    $sent++;
                    break;
                }
            }
        }

        return $sent;
    }

    private function invoiceFirstPeriod(Tenant $tenant, Subscription $sub, ?Coupon $coupon): void
    {
        $items = [];
        if ($sub->plan->setup_fee_minor > 0) {
            $items[] = $this->pricing->item('setup', __('billing.items.setup', ['plan' => $sub->plan->name]), 1, $sub->plan->setup_fee_minor);
        }
        foreach ($this->pricing->periodItems($sub->plan, $sub->quantity, $sub->module_keys ?? [], $sub->only(['price_minor', 'per_employee_minor', 'included_employees'])) as $item) {
            $items[] = $item;
        }
        if ($items === []) {
            return;
        }
        $this->invoices->create($tenant, $items, [
            'kind' => 'subscription', 'subscription' => $sub, 'coupon' => $coupon,
            'period_start' => $sub->current_period_start?->toDateString(),
            'period_end' => $sub->current_period_end?->toDateString(),
        ]);
    }

    private function applyPlan(Subscription $sub, Plan $plan, int $quantity, array $modules, array $extra = []): void
    {
        $this->context->bypass(fn () => $sub->forceFill(array_merge([
            'plan_id' => $plan->id,
            'billing_interval' => $plan->billing_interval,
            'price_minor' => $plan->price_minor,
            'per_employee_minor' => $plan->per_employee_minor,
            'included_employees' => $plan->included_employees,
            'quantity' => $quantity,
            'module_keys' => $modules,
            'scheduled_plan_id' => null,
        ], $extra))->save());
        $sub->setRelation('plan', $plan);
    }

    /** @return list<string> */
    private function validModules(Plan $plan, array $keys): array
    {
        if ($plan->billing_model !== 'module_based') {
            return [];
        }
        $allowed = array_keys($plan->module_prices ?? []);
        $invalid = array_diff($keys, $allowed);
        if ($invalid !== []) {
            throw ValidationException::withMessages(['module_keys' => __('billing.invalid_modules', ['modules' => implode(', ', $invalid)])]);
        }

        return array_values(array_unique($keys));
    }

    private function hasOverdueInvoices(Subscription $sub): bool
    {
        return $this->oldestOverdueDueDate($sub, now()) !== null;
    }

    private function oldestOverdueDueDate(Subscription $sub, Carbon $now): ?Carbon
    {
        $due = $this->context->bypass(fn () => Invoice::withoutTenancy()->where('subscription_id', $sub->id)
            ->whereIn('status', Invoice::OPEN)->whereDate('due_date', '<', $now->toDateString())->min('due_date'));

        return $due ? Carbon::parse($due) : null;
    }

    private function tenantOf(Subscription $sub): Tenant
    {
        return Tenant::findOrFail($sub->tenant_id);
    }

    private function notify(Tenant $tenant, Subscription $sub, string $type, ?int $days = null): void
    {
        $owner = $this->context->bypass(fn () => $tenant->memberships()->where('is_owner', true)->with('user')->first()?->user);
        $owner?->notify(new SubscriptionNotice($tenant, $sub, $type, $days));
    }
}
