<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\EmployeeEducation;
use App\Models\EmployeeExperience;
use App\Services\Access\RecordScope;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** Education and previous experience on an employee profile (HR in scope, or the employee themself). */
class EmployeeBackgroundController extends Controller
{
    public function __construct(private readonly RecordScope $scope) {}

    private function authorize(Request $request, Employee $employee): void
    {
        $self = $employee->user_id === $request->user()->id && Gate::allows('ess.update_profile');
        $hr = Gate::allows('employees.update') && $this->scope->canSeeEmployee($request->user(), 'employees.update', $employee);
        abort_unless($self || $hr, 403);
    }

    public function storeEducation(Request $request, Employee $employee): RedirectResponse
    {
        $this->authorize($request, $employee);
        $v = $request->validate([
            'qualification' => ['required', 'string', 'max:150'], 'institution' => ['required', 'string', 'max:190'],
            'field_of_study' => ['nullable', 'string', 'max:150'], 'start_year' => ['nullable', 'integer', 'between:1950,2100'],
            'end_year' => ['nullable', 'integer', 'between:1950,2100', 'gte:start_year'], 'grade' => ['nullable', 'string', 'max:50'],
        ]);
        EmployeeEducation::create($v + ['employee_id' => $employee->id]);

        return back()->with('status', __('employees.background.saved'));
    }

    public function destroyEducation(Request $request, Employee $employee, int $id): RedirectResponse
    {
        $this->authorize($request, $employee);
        EmployeeEducation::query()->where('employee_id', $employee->id)->findOrFail($id)->delete();

        return back()->with('status', __('employees.background.removed'));
    }

    public function storeExperience(Request $request, Employee $employee): RedirectResponse
    {
        $this->authorize($request, $employee);
        $v = $request->validate([
            'company' => ['required', 'string', 'max:190'], 'title' => ['required', 'string', 'max:150'],
            'start_date' => ['nullable', 'date'], 'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'description' => ['nullable', 'string', 'max:1000'],
        ]);
        EmployeeExperience::create($v + ['employee_id' => $employee->id]);

        return back()->with('status', __('employees.background.saved'));
    }

    public function destroyExperience(Request $request, Employee $employee, int $id): RedirectResponse
    {
        $this->authorize($request, $employee);
        EmployeeExperience::query()->where('employee_id', $employee->id)->findOrFail($id)->delete();

        return back()->with('status', __('employees.background.removed'));
    }
}
