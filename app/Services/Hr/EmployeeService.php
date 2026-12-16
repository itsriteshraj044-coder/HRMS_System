<?php

namespace App\Services\Hr;

use App\Models\Employee;
use App\Models\EmployeeHistory;
use App\Models\PlatformAdmin;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\TenantSetting;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Billing\Entitlements;
use App\Services\Support\NumberSequence;
use App\Services\Tenancy\MembershipService;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantStorage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Employee lifecycle: hire, update (with history), transfer/promote,
 * confirm probation, notice, exit, rehire, portal access, photo.
 */
class EmployeeService
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly Entitlements $entitlements,
        private readonly NumberSequence $sequence,
        private readonly AuditLogger $audit,
    ) {}

    /** @param array<string,mixed> $data validated attributes */
    public function create(array $data, ?string $code = null): Employee
    {
        $tenant = $this->context->get();
        $status = $data['status'] ?? 'active';
        if (in_array($status, Employee::CURRENT, true)) {
            $this->entitlements->assertCanAdd($tenant, 'max_employees');
        }

        return DB::transaction(function () use ($data, $code, $tenant) {
            $employee = new Employee($data);
            $employee->employee_code = $code !== null && $code !== '' ? $code : $this->nextCode($tenant);
            if (Employee::query()->where('employee_code', $employee->employee_code)->exists()) {
                throw ValidationException::withMessages(['employee_code' => __('employees.errors.code_taken')]);
            }
            $this->assertManagerValid($employee, $data['reporting_manager_id'] ?? null);
            $employee->save();

            $this->history($employee, 'joined', $employee->date_of_joining, null, $employee->only(Employee::TRACKED));
            $this->audit->log('employee.created', $employee, new: ['code' => $employee->employee_code, 'name' => $employee->display_name]);

            return $employee;
        });
    }

    /**
     * Update; changes to tracked job fields are recorded as history with an
     * effective date (defaults to today).
     *
     * @param  array<string,mixed>  $data
     */
    public function update(Employee $employee, array $data, ?string $effectiveDate = null, ?string $remarks = null): Employee
    {
        return DB::transaction(function () use ($employee, $data, $effectiveDate, $remarks) {
            if (array_key_exists('reporting_manager_id', $data)) {
                $this->assertManagerValid($employee, $data['reporting_manager_id']);
            }
            $wasCurrent = $employee->isCurrent();
            $employee->fill($data);
            if (! $wasCurrent && $employee->isCurrent()) {
                $this->entitlements->assertCanAdd($this->context->get(), 'max_employees');
            }

            $dirtyTracked = array_intersect(array_keys($employee->getDirty()), Employee::TRACKED);
            $old = collect($dirtyTracked)->mapWithKeys(fn ($k) => [$k => $employee->getOriginal($k)])->all();
            $new = $employee->only($dirtyTracked);
            $changedFields = array_keys($employee->getDirty());
            $employee->save();

            if ($dirtyTracked !== []) {
                $this->history($employee, $this->eventFor($dirtyTracked), $effectiveDate ? Carbon::parse($effectiveDate) : now(), $old, $new, $remarks);
            }
            if ($changedFields !== []) {
                // Never put sensitive values in the audit log: record which fields changed only.
                $this->audit->log('employee.updated', $employee, new: ['fields' => array_values($changedFields)]);
            }

            return $employee;
        });
    }

    public function confirm(Employee $employee, string $date): void
    {
        if ($employee->status !== 'probation') {
            throw ValidationException::withMessages(['action' => __('employees.errors.not_on_probation')]);
        }
        $this->update($employee, ['status' => 'active', 'confirmation_date' => $date], $date, __('employees.history.confirmed'));
    }

    public function startNotice(Employee $employee, string $noticeDate, string $exitDate, ?string $reason): void
    {
        if (! in_array($employee->status, ['probation', 'active'], true)) {
            throw ValidationException::withMessages(['action' => __('employees.errors.invalid_transition')]);
        }
        $this->update($employee, ['status' => 'notice', 'notice_start_date' => $noticeDate, 'exit_date' => $exitDate, 'exit_reason' => $reason], $noticeDate, $reason);
    }

    /** Final exit. Portal access is suspended; the record is kept. */
    public function exit(Employee $employee, string $status, string $exitDate, ?string $reason, ?User $actor = null): void
    {
        if (! in_array($status, Employee::EXITED, true) || ! $employee->isCurrent()) {
            throw ValidationException::withMessages(['action' => __('employees.errors.invalid_transition')]);
        }
        $this->update($employee, ['status' => $status, 'exit_date' => $exitDate, 'exit_reason' => $reason], $exitDate, $reason);

        if ($employee->user_id) {
            $membership = $employee->user?->membershipFor($this->context->get());
            if ($membership && $membership->status === 'active' && ! $membership->is_owner) {
                if ($actor !== null && $actor->id !== $membership->user_id) {
                    app(MembershipService::class)->suspend($this->context->get(), $membership, $actor);
                } else {
                    // System-initiated exit (no other actor): suspend directly.
                    $membership->forceFill(['status' => 'suspended'])->save();
                    app(\App\Services\Auth\SessionManager::class)->revokeAll($employee->user);
                    app(\App\Services\Access\TenantAccess::class)->flush();
                    $this->audit->log('membership.suspended', $membership, new: ['status' => 'suspended', 'reason' => 'employee_exit']);
                }
            }
        }
    }

    public function rehire(Employee $employee, string $joiningDate): void
    {
        if ($employee->isCurrent()) {
            throw ValidationException::withMessages(['action' => __('employees.errors.invalid_transition')]);
        }
        $this->update($employee, ['status' => 'active', 'date_of_joining' => $joiningDate, 'exit_date' => null, 'exit_reason' => null, 'notice_start_date' => null], $joiningDate, __('employees.history.rehired'));
    }

    /**
     * Give the employee sign-in access (Employee role) and link the account.
     * A new account gets the administrator-chosen temporary password.
     */
    public function invite(Employee $employee, ?User $invitedBy = null, ?array $roleIds = null, #[\SensitiveParameter] ?string $password = null): void
    {
        if ($employee->user_id) {
            throw ValidationException::withMessages(['action' => __('employees.errors.already_linked')]);
        }
        if (! $employee->work_email) {
            throw ValidationException::withMessages(['work_email' => __('employees.errors.email_required')]);
        }
        $tenant = $this->context->get();
        $existing = User::query()->where('email', Str::lower($employee->work_email))->first();
        if ($existing && $existing->membershipFor($tenant)) {
            // Already a member (e.g. an administrator) — just link.
            $this->link($employee, $existing);

            return;
        }

        $roleIds ??= Role::query()->where('key', 'employee')->pluck('id')->all();
        $membership = app(MembershipService::class)->add($tenant, $employee->display_name, $employee->work_email, $roleIds, $password, $invitedBy);
        $this->link($employee, $membership->user);
    }

    public function link(Employee $employee, User $user): void
    {
        if (Employee::query()->where('user_id', $user->id)->whereKeyNot($employee->id)->exists()) {
            throw ValidationException::withMessages(['action' => __('employees.errors.user_linked_elsewhere')]);
        }
        $employee->forceFill(['user_id' => $user->id])->save();
        $this->audit->log('employee.account_linked', $employee, new: ['user' => $user->email]);
    }

    public function setPhoto(Employee $employee, UploadedFile $file): void
    {
        $tenant = $this->context->get();
        $this->entitlements->assertStorageFor($tenant, (int) $file->getSize());
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($file->getRealPath());
        $ext = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp'][$mime] ?? null;
        if ($ext === null) {
            throw ValidationException::withMessages(['photo' => __('employees.errors.photo_type')]);
        }
        $path = TenantStorage::directory($tenant, 'employees/photos').'/'.Str::random(40).'.'.$ext;
        TenantStorage::disk()->put($path, file_get_contents($file->getRealPath()));
        $old = $employee->photo_path;
        $employee->forceFill(['photo_path' => $path])->save();
        if ($old && TenantStorage::owns($tenant, $old)) {
            TenantStorage::disk()->delete($old);
        }
    }

    public function delete(Employee $employee): void
    {
        if (Employee::query()->where('reporting_manager_id', $employee->id)->exists()) {
            throw ValidationException::withMessages(['action' => __('employees.errors.has_reports')]);
        }
        $this->audit->log('employee.deleted', $employee, old: ['code' => $employee->employee_code, 'name' => $employee->display_name]);
        if ($employee->photo_path && TenantStorage::owns($this->context->get(), $employee->photo_path)) {
            TenantStorage::disk()->delete($employee->photo_path);
        }
        $employee->delete();
    }

    public function nextCode(Tenant $tenant): string
    {
        $prefix = TenantSetting::query()->where('group', 'employees')->where('key', 'code_prefix')->value('value') ?? 'EMP';
        $n = $this->sequence->next('employee_code', $tenant->id);

        return $prefix.'-'.str_pad((string) $n, 4, '0', STR_PAD_LEFT);
    }

    private function assertManagerValid(Employee $employee, mixed $managerId): void
    {
        if ($managerId === null || $managerId === '') {
            return;
        }
        $managerId = (int) $managerId;
        if ($employee->exists && $managerId === $employee->id) {
            throw ValidationException::withMessages(['reporting_manager_id' => __('employees.errors.self_manager')]);
        }
        $manager = Employee::query()->find($managerId);
        if ($manager === null) {
            throw ValidationException::withMessages(['reporting_manager_id' => __('validation.exists', ['attribute' => 'manager'])]);
        }
        // Walk up the chain: the employee must not appear above their new manager.
        if ($employee->exists) {
            $seen = [];
            $cursor = $manager;
            while ($cursor !== null && ! isset($seen[$cursor->id])) {
                if ($cursor->id === $employee->id) {
                    throw ValidationException::withMessages(['reporting_manager_id' => __('employees.errors.manager_cycle')]);
                }
                $seen[$cursor->id] = true;
                $cursor = $cursor->reporting_manager_id ? Employee::query()->find($cursor->reporting_manager_id) : null;
            }
        }
    }

    private function eventFor(array $fields): string
    {
        return match (true) {
            in_array('status', $fields, true) => 'status_changed',
            in_array('designation_id', $fields, true) || in_array('grade_id', $fields, true) => 'promotion',
            in_array('branch_id', $fields, true) || in_array('department_id', $fields, true) => 'transfer',
            in_array('reporting_manager_id', $fields, true) => 'manager_changed',
            default => 'job_changed',
        };
    }

    private function history(Employee $employee, string $event, $date, ?array $old, ?array $new, ?string $remarks = null): void
    {
        $actor = auth('web')->user() ?? auth('platform')->user();
        $h = new EmployeeHistory([
            'employee_id' => $employee->id,
            'event' => $event,
            'effective_date' => $date ?? now(),
            'old_values' => $old,
            'new_values' => $new,
            'remarks' => $remarks ? mb_substr($remarks, 0, 500) : null,
            'actor_type' => $actor instanceof PlatformAdmin ? 'platform_admin' : ($actor ? 'user' : null),
            'actor_id' => $actor?->getKey(),
        ]);
        $h->tenant_id = $employee->tenant_id;
        $h->save();
    }
}
