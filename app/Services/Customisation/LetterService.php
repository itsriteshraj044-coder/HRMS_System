<?php

namespace App\Services\Customisation;

use App\Models\Employee;
use App\Models\EmployeeSalary;
use App\Models\HrLetter;
use App\Models\LetterTemplate;
use App\Models\User;
use App\Notifications\InfoNotification;
use App\Services\Audit\AuditLogger;
use App\Services\Modules\ModuleManager;
use App\Services\Support\NumberSequence;
use App\Support\Tenancy\TenantContext;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

/**
 * HR letters from templates with {{placeholders}}. The rendered text is
 * stored as a snapshot when issued (later employee changes do not alter an
 * issued letter). Salary placeholders resolve only when the issuer may see
 * payroll data.
 */
class LetterService
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly CustomFieldService $customFields,
        private readonly AuditLogger $audit,
        private readonly NumberSequence $numbers,
    ) {}

    /** @return array<string, string> placeholder => description */
    public function placeholders(): array
    {
        $list = [];
        foreach (['employee.name', 'employee.first_name', 'employee.last_name', 'employee.code', 'employee.designation', 'employee.department', 'employee.branch',
            'employee.date_of_joining', 'employee.exit_date', 'employee.employment_type', 'employee.work_email', 'company.name', 'today', 'letter.number'] as $k) {
            $list['{{'.$k.'}}'] = __('letters.placeholders.'.str_replace('.', '_', $k));
        }
        $list['{{salary.annual}}'] = __('letters.placeholders.salary_annual');
        foreach ($this->customFields->fields() as $f) {
            $list['{{custom.'.$f->key.'}}'] = $f->label;
        }

        return $list;
    }

    public function render(string $body, Employee $employee, ?User $issuer, ?string $number = null): string
    {
        $tenant = $this->context->get();
        $employee->loadMissing('designation', 'department', 'branch');
        $date = fn ($d) => $d ? $d->format('d F Y') : '';
        $map = [
            'employee.name' => $employee->display_name, 'employee.first_name' => $employee->first_name, 'employee.last_name' => (string) $employee->last_name,
            'employee.code' => (string) $employee->employee_code, 'employee.designation' => (string) $employee->designation?->name,
            'employee.department' => (string) $employee->department?->name, 'employee.branch' => (string) $employee->branch?->name,
            'employee.date_of_joining' => $date($employee->date_of_joining), 'employee.exit_date' => $date($employee->exit_date),
            'employee.employment_type' => __('employees.types.'.$employee->employment_type), 'employee.work_email' => (string) $employee->work_email,
            'company.name' => $tenant->legal_name ?? $tenant->name, 'today' => now($tenant->timezone)->format('d F Y'), 'letter.number' => (string) $number,
            'salary.annual' => $this->salary($employee, $issuer),
        ];
        foreach ($this->customFields->values('employee', $employee->id) as $k => $v) {
            $map['custom.'.$k] = (string) $v;
        }

        return preg_replace_callback('/\{\{\s*([a-z_]+(?:\.[a-z0-9_]+)?)\s*\}\}/i', fn ($m) => $map[strtolower($m[1])] ?? $m[0], $body);
    }

    public function issue(HrLetter $letter, User $issuer, ?string $body = null, ?string $title = null): HrLetter
    {
        DB::transaction(function () use ($letter, $issuer, $body, $title) {
            $number = $letter->number ?? $this->numbers->formatted('LTR', 'hr_letter', $this->context->id());
            $text = $body ?? $this->render($letter->template?->body ?? '', $letter->employee, $issuer, $number);
            $letter->forceFill([
                'number' => $number, 'title' => $title ?? $letter->title, 'body' => str_replace('{{letter.number}}', $number, $text),
                'status' => 'issued', 'issued_by_user_id' => $issuer->id, 'issued_at' => now(),
            ])->save();
        });
        $this->audit->log('hr_letter.issued', $letter, new: ['number' => $letter->number]);
        if ($letter->visible_to_employee) {
            $letter->employee->user?->notify(new InfoNotification('letter_issued', ['title' => $letter->title],
                route('tenant.letters.show', ['tenant' => $this->context->get()->slug, 'letter' => $letter->public_id])));
        }

        return $letter;
    }

    public function pdf(HrLetter $letter): Response
    {
        $tenant = $this->context->get()->loadMissing('branding');
        $logo = \App\Support\Theme\BrandingAssets::dataUri($tenant, $tenant->branding, 'logo');

        return Pdf::loadView('letters.pdf', ['letter' => $letter->loadMissing('employee'), 'tenant' => $tenant, 'logo' => $logo])
            ->setPaper('a4')->download(($letter->number ?? 'letter').'.pdf');
    }

    private function salary(Employee $employee, ?User $issuer): string
    {
        if (! $issuer || ! app(ModuleManager::class)->isUsable('payroll') || ! Gate::forUser($issuer)->allows('payroll.view')) {
            return '';
        }
        $s = EmployeeSalary::query()->where('employee_id', $employee->id)->whereDate('effective_from', '<=', today())->latest('effective_from')->first();

        return $s ? money((int) $s->annual_ctc_minor, $s->currency) : '';
    }
}
