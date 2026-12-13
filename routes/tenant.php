<?php

use App\Http\Controllers\Account\MfaController;
use App\Http\Controllers\Account\SecurityController;
use App\Http\Controllers\Account\SessionController;
use App\Http\Controllers\Auth\InvitationController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\MfaChallengeController;
use App\Http\Controllers\Auth\NewPasswordController;
use App\Http\Controllers\Auth\PasswordResetLinkController;
use App\Http\Controllers\CareersController;
use App\Http\Controllers\Tenant\AttendanceController;
use App\Http\Controllers\Tenant\AuditLogController;
use App\Http\Controllers\Tenant\BillingController;
use App\Http\Controllers\Tenant\BrandingController;
use App\Http\Controllers\Tenant\DashboardController;
use App\Http\Controllers\Tenant\EmployeeController;
use App\Http\Controllers\Tenant\ExpenseController;
use App\Http\Controllers\Tenant\HolidayController;
use App\Http\Controllers\Tenant\LeaveController;
use App\Http\Controllers\Tenant\LifecycleController;
use App\Http\Controllers\Tenant\IntegrationsController;
use App\Http\Controllers\Tenant\ReviewFeedbackController;
use App\Http\Controllers\Tenant\ImprovementPlanController;
use App\Http\Controllers\PrejoinController;
use App\Http\Controllers\Tenant\RulePackController;
use App\Http\Controllers\Tenant\AttendancePolicyController;
use App\Http\Controllers\Tenant\EmployeeBackgroundController;
use App\Http\Controllers\Tenant\ApiTokenController;
use App\Http\Controllers\Tenant\NotificationController;
use App\Http\Controllers\Tenant\PortalController;
use App\Http\Controllers\Tenant\LanguageController;
use App\Http\Controllers\ManifestController;
use App\Http\Controllers\Tenant\CustomFieldController;
use App\Http\Controllers\Tenant\DashboardPreferenceController;
use App\Http\Controllers\Tenant\FormController;
use App\Http\Controllers\Tenant\LetterController;
use App\Http\Controllers\Tenant\ReportController;
use App\Http\Controllers\Tenant\WorkflowController;
use App\Http\Controllers\Tenant\AnnouncementController;
use App\Http\Controllers\Tenant\AssetController;
use App\Http\Controllers\Tenant\ComplianceController;
use App\Http\Controllers\Tenant\DisciplinaryController;
use App\Http\Controllers\Tenant\DocumentController;
use App\Http\Controllers\Tenant\EngagementController;
use App\Http\Controllers\Tenant\GrievanceController;
use App\Http\Controllers\Tenant\HelpdeskController;
use App\Http\Controllers\Tenant\PlanningController;
use App\Http\Controllers\Tenant\SurveyController;
use App\Http\Controllers\Tenant\TravelController;
use App\Http\Controllers\Tenant\VisitorController;
use App\Http\Controllers\Tenant\GoalController;
use App\Http\Controllers\Tenant\LearningController;
use App\Http\Controllers\Tenant\PerformanceController;
use App\Http\Controllers\Tenant\ProjectController;
use App\Http\Controllers\Tenant\TaskController;
use App\Http\Controllers\Tenant\TimesheetController;
use App\Http\Controllers\Tenant\TrainingController;
use App\Http\Controllers\Tenant\LoanBenefitController;
use App\Http\Controllers\Tenant\OrganizationController;
use App\Http\Controllers\Tenant\MemberController;
use App\Http\Controllers\Tenant\OwnershipController;
use App\Http\Controllers\Tenant\PayrollController;
use App\Http\Controllers\Tenant\RecruitmentController;
use App\Http\Controllers\Tenant\RoleController;
use App\Http\Controllers\Tenant\SecuritySettingsController;
use App\Http\Controllers\Tenant\ShiftController;
use App\Http\Controllers\Tenant\SupportAccessDecisionController;
use App\Http\Controllers\Tenant\WorkspaceHomeController;
use Illuminate\Support\Facades\Route;

/*
| Tenant routes: /t/{tenant}/...
|
| The same routes serve subdomains and custom domains: MapTenantDomain
| rewrites "/x" on a mapped host to "/t/{slug}/x" before routing.
| The "tenant" middleware resolves the tenant and activates TenantContext
| before authentication and route-model binding happen.
*/

Route::prefix(config('hrms.tenant_path_prefix').'/{tenant}')
    ->middleware('tenant')
    ->name('tenant.')
    ->group(function () {
        Route::get('/', WorkspaceHomeController::class)->name('home');
        Route::get('manifest.webmanifest', ManifestController::class)->name('manifest');

        // Guest-only authentication screens (branded per tenant).
        Route::middleware('area.guest')->group(function () {
            Route::get('login', [LoginController::class, 'create'])->name('login');
            Route::post('login', [LoginController::class, 'store'])->middleware('throttle:auth')->name('login.store');
            Route::get('mfa', [MfaChallengeController::class, 'create'])->name('mfa.challenge');
            Route::post('mfa', [MfaChallengeController::class, 'store'])->middleware('throttle:auth')->name('mfa.verify');
            Route::get('forgot-password', [PasswordResetLinkController::class, 'create'])->name('password.request');
            Route::post('forgot-password', [PasswordResetLinkController::class, 'store'])->middleware('throttle:auth-email')->name('password.email');
            Route::get('reset-password/{token}', [NewPasswordController::class, 'create'])->name('password.reset');
            Route::post('reset-password', [NewPasswordController::class, 'store'])->middleware('throttle:auth-email')->name('password.update');
        });

        // Public career page and candidate offer response (no sign-in; recruitment module only).
        Route::get('careers', [CareersController::class, 'index'])->name('careers.index');
        Route::get('careers/{slug}', [CareersController::class, 'show'])->where('slug', '[a-z0-9-]+')->name('careers.show');
        Route::post('careers/{slug}/apply', [CareersController::class, 'apply'])->where('slug', '[a-z0-9-]+')->middleware('throttle:10,10')->name('careers.apply');
        Route::get('offers/{token}', [CareersController::class, 'offer'])->middleware('throttle:30,1')->name('careers.offer');
        Route::post('offers/{token}', [CareersController::class, 'respond'])->middleware('throttle:10,1')->name('careers.respond');
        Route::get('joining/{token}', [PrejoinController::class, 'show'])->middleware('throttle:60,1')->name('prejoin.show');
        Route::post('joining/{token}', [PrejoinController::class, 'save'])->middleware('throttle:20,1')->name('prejoin.save');
        Route::post('joining/{token}/documents', [PrejoinController::class, 'upload'])->middleware('throttle:30,1')->name('prejoin.upload');
        Route::delete('joining/{token}/documents/{id}', [PrejoinController::class, 'removeDocument'])->whereNumber('id')->middleware('throttle:30,1')->name('prejoin.remove');

        // Invitation acceptance works whether or not someone is signed in.
        Route::get('invitation/{token}', [InvitationController::class, 'show'])->name('invitation.show');
        Route::post('invitation/{token}', [InvitationController::class, 'store'])->middleware('throttle:auth')->name('invitation.accept');

        Route::middleware(['auth:web', 'tenant.member', 'subscription'])->group(function () {
            Route::post('logout', [LoginController::class, 'destroy'])->name('logout');
            Route::get('dashboard', DashboardController::class)->name('dashboard');

            // My account
            Route::get('account/security', [SecurityController::class, 'show'])->name('account.security');
            Route::put('account/password', [SecurityController::class, 'updatePassword'])->middleware('throttle:auth')->name('account.password');
            Route::get('account/mfa', [MfaController::class, 'create'])->name('account.mfa.create');
            Route::post('account/mfa', [MfaController::class, 'store'])->middleware('throttle:auth')->name('account.mfa.store');
            Route::delete('account/mfa', [MfaController::class, 'destroy'])->middleware('throttle:auth')->name('account.mfa.destroy');
            Route::post('account/mfa/recovery-codes', [MfaController::class, 'regenerate'])->middleware('throttle:auth')->name('account.mfa.recovery');
            Route::delete('account/sessions/others', [SessionController::class, 'destroyOthers'])->middleware('throttle:auth')->name('account.sessions.others');
            Route::delete('account/sessions/{session}', [SessionController::class, 'destroy'])->name('account.sessions.destroy');

            // Administration: members
            Route::get('members', [MemberController::class, 'index'])->middleware('can:users.view')->name('members.index');
            Route::get('members/invite', [MemberController::class, 'create'])->middleware('can:users.invite')->name('members.create');
            Route::post('members', [MemberController::class, 'store'])->middleware('can:users.invite')->name('members.store');
            Route::get('members/{membership}/edit', [MemberController::class, 'edit'])->middleware('can:users.manage')->name('members.edit');
            Route::put('members/{membership}/roles', [MemberController::class, 'updateRoles'])->middleware('can:users.manage')->name('members.roles');
            Route::post('members/{membership}/suspend', [MemberController::class, 'suspend'])->middleware('can:users.manage')->name('members.suspend');
            Route::post('members/{membership}/reactivate', [MemberController::class, 'reactivate'])->middleware('can:users.manage')->name('members.reactivate');
            Route::post('members/{membership}/resend-invitation', [MemberController::class, 'resendInvitation'])->middleware('can:users.invite')->name('members.resend');
            Route::delete('members/{membership}/sessions', [MemberController::class, 'revokeSessions'])->middleware('can:sessions.manage')->name('members.sessions');

            // Administration: roles & permission matrix
            Route::get('roles', [RoleController::class, 'index'])->middleware('can:roles.view')->name('roles.index');
            Route::get('roles/create', [RoleController::class, 'create'])->middleware('can:roles.manage')->name('roles.create');
            Route::post('roles', [RoleController::class, 'store'])->middleware('can:roles.manage')->name('roles.store');
            Route::get('roles/{role}', [RoleController::class, 'show'])->middleware('can:roles.view')->name('roles.show');
            Route::get('roles/{role}/edit', [RoleController::class, 'edit'])->middleware('can:roles.manage')->name('roles.edit');
            Route::put('roles/{role}', [RoleController::class, 'update'])->middleware('can:roles.manage')->name('roles.update');
            Route::delete('roles/{role}', [RoleController::class, 'destroy'])->middleware('can:roles.manage')->name('roles.destroy');

            // Administration: company security policy + support access approvals
            Route::get('settings/security', [SecuritySettingsController::class, 'edit'])->middleware('can:company.settings.manage')->name('settings.security');
            Route::put('settings/security', [SecuritySettingsController::class, 'update'])->middleware('can:company.settings.manage')->name('settings.security.update');
            Route::middleware('can:company.settings.manage')->group(function () {
                Route::get('settings/integrations', [IntegrationsController::class, 'index'])->name('settings.integrations');
                Route::put('settings/integrations/channels/{channel}', [IntegrationsController::class, 'saveChannel'])->whereIn('channel', ['sms', 'whatsapp', 'push'])->name('settings.integrations.channel');
                Route::post('settings/integrations/channels/{channel}/test', [IntegrationsController::class, 'testChannel'])->whereIn('channel', ['sms', 'whatsapp', 'push'])->middleware('throttle:10,1')->name('settings.integrations.test');
                Route::put('settings/integrations/limit', [IntegrationsController::class, 'saveLimit'])->name('settings.integrations.limit');
                Route::post('settings/webhooks', [IntegrationsController::class, 'storeWebhook'])->name('settings.webhooks.store');
                Route::put('settings/webhooks/{id}', [IntegrationsController::class, 'updateWebhook'])->whereNumber('id')->name('settings.webhooks.update');
                Route::delete('settings/webhooks/{id}', [IntegrationsController::class, 'destroyWebhook'])->whereNumber('id')->name('settings.webhooks.destroy');
                Route::post('settings/webhooks/{id}/test', [IntegrationsController::class, 'testWebhook'])->whereNumber('id')->middleware('throttle:10,1')->name('settings.webhooks.test');
            });
            Route::post('settings/support-access/{grant}/approve', [SupportAccessDecisionController::class, 'approve'])->middleware('can:company.settings.manage')->name('support.approve');
            Route::post('settings/support-access/{grant}/deny', [SupportAccessDecisionController::class, 'deny'])->middleware('can:company.settings.manage')->name('support.deny');
            Route::post('settings/support-access/{grant}/revoke', [SupportAccessDecisionController::class, 'revoke'])->middleware('can:company.settings.manage')->name('support.revoke');

            // Administration: branding (only fields delegated by the platform)
            Route::get('settings/branding', [BrandingController::class, 'edit'])->middleware('can:company.branding.manage')->name('settings.branding');
            Route::put('settings/branding', [BrandingController::class, 'update'])->middleware('can:company.branding.manage')->name('settings.branding.update');

            // Administration: ownership transfer (current owner only)
            Route::get('settings/ownership', [OwnershipController::class, 'edit'])->middleware('can:company.ownership.transfer')->name('settings.ownership');
            Route::post('settings/ownership', [OwnershipController::class, 'update'])->middleware(['can:company.ownership.transfer', 'throttle:auth'])->name('settings.ownership.update');

            // Organisation structure (core module)
            Route::middleware('module:organization')->group(function () {
                Route::post('organization/apply-policy', [OrganizationController::class, 'applyPolicy'])->middleware('can:organization.manage')->name('organization.policy');
                Route::get('organization/{type?}', [OrganizationController::class, 'index'])->whereIn('type', array_keys(OrganizationController::TYPES))->middleware('can:organization.view')->name('organization.index');
                Route::get('organization/{type}/create', [OrganizationController::class, 'create'])->whereIn('type', array_keys(OrganizationController::TYPES))->middleware('can:organization.manage')->name('organization.create');
                Route::post('organization/{type}', [OrganizationController::class, 'store'])->whereIn('type', array_keys(OrganizationController::TYPES))->middleware('can:organization.manage')->name('organization.store');
                Route::get('organization/{type}/{id}/edit', [OrganizationController::class, 'edit'])->whereIn('type', array_keys(OrganizationController::TYPES))->whereNumber('id')->middleware('can:organization.manage')->name('organization.edit');
                Route::put('organization/{type}/{id}', [OrganizationController::class, 'update'])->whereIn('type', array_keys(OrganizationController::TYPES))->whereNumber('id')->middleware('can:organization.manage')->name('organization.update');
                Route::delete('organization/{type}/{id}', [OrganizationController::class, 'destroy'])->whereIn('type', array_keys(OrganizationController::TYPES))->whereNumber('id')->middleware('can:organization.manage')->name('organization.destroy');
            });

            // Employees (core module)
            Route::middleware('module:employees')->group(function () {
                Route::get('my-profile', function (\Illuminate\Http\Request $request) {
                    $me = app(\App\Services\Access\RecordScope::class)->employeeFor($request->user());
                    abort_if($me === null, 404);

                    return redirect()->route('tenant.employees.show', $me);
                })->name('profile');
                Route::get('employees', [EmployeeController::class, 'index'])->middleware('can:employees.view')->name('employees.index');
                Route::get('employees/org-chart', [EmployeeController::class, 'chart'])->middleware('can:employees.view')->name('employees.chart');
                Route::get('employees/export', [EmployeeController::class, 'export'])->middleware('can:employees.export')->name('employees.export');
                Route::get('employees/import', [EmployeeController::class, 'importForm'])->middleware('can:employees.import')->name('employees.import');
                Route::post('employees/import', [EmployeeController::class, 'import'])->middleware(['can:employees.import', 'throttle:10,1'])->name('employees.import.store');
                Route::get('employees/create', [EmployeeController::class, 'create'])->middleware('can:employees.create')->name('employees.create');
                Route::post('employees', [EmployeeController::class, 'store'])->middleware('can:employees.create')->name('employees.store');
                Route::get('employees/{employee}', [EmployeeController::class, 'show'])->middleware('can:employees.view')->name('employees.show');
                Route::get('employees/{employee}/photo', [EmployeeController::class, 'photo'])->middleware('can:employees.view')->name('employees.photo');
                Route::get('employees/{employee}/edit', [EmployeeController::class, 'edit'])->middleware('can:employees.update')->name('employees.edit');
                Route::put('employees/{employee}', [EmployeeController::class, 'update'])->middleware('can:employees.update')->name('employees.update');
                Route::post('employees/{employee}/lifecycle', [EmployeeController::class, 'lifecycle'])->middleware('can:employees.update')->name('employees.lifecycle');
                Route::post('employees/{employee}/educations', [EmployeeBackgroundController::class, 'storeEducation'])->name('employees.educations.store');
                Route::delete('employees/{employee}/educations/{id}', [EmployeeBackgroundController::class, 'destroyEducation'])->whereNumber('id')->name('employees.educations.destroy');
                Route::post('employees/{employee}/experiences', [EmployeeBackgroundController::class, 'storeExperience'])->name('employees.experiences.store');
                Route::delete('employees/{employee}/experiences/{id}', [EmployeeBackgroundController::class, 'destroyExperience'])->whereNumber('id')->name('employees.experiences.destroy');
                Route::post('employees/{employee}/invite', [EmployeeController::class, 'invite'])->middleware(['can:employees.update', 'can:users.invite'])->name('employees.invite');
                Route::delete('employees/{employee}', [EmployeeController::class, 'destroy'])->middleware('can:employees.delete')->name('employees.destroy');
            });

            // Attendance
            Route::middleware('module:attendance')->group(function () {
                Route::get('attendance/my', [AttendanceController::class, 'my'])->middleware('can:attendance.punch')->name('attendance.my');
                Route::post('attendance/punch', [AttendanceController::class, 'punch'])->middleware(['can:attendance.punch', 'throttle:20,1'])->name('attendance.punch');
                Route::post('attendance/regularizations', [AttendanceController::class, 'regularize'])->middleware('can:attendance.punch')->name('attendance.regularize');
                Route::post('attendance/regularizations/{id}/cancel', [AttendanceController::class, 'cancelRegularization'])->whereNumber('id')->middleware('can:attendance.punch')->name('attendance.regularize.cancel');
                Route::get('attendance/team', [AttendanceController::class, 'team'])->middleware('can:attendance.view')->name('attendance.team');
                Route::get('attendance/export', [AttendanceController::class, 'export'])->middleware('can:attendance.view')->name('attendance.export');
                Route::post('attendance/employees/{employee}', [AttendanceController::class, 'manual'])->middleware('can:attendance.manage')->name('attendance.manual');
                Route::get('attendance/approvals', [AttendanceController::class, 'approvals'])->middleware('can:attendance.approve')->name('attendance.approvals');
                Route::post('attendance/approvals/{id}', [AttendanceController::class, 'decide'])->whereNumber('id')->middleware('can:attendance.approve')->name('attendance.decide');
                Route::get('attendance/policy', [AttendancePolicyController::class, 'index'])->middleware('can:attendance.policy')->name('attendance.policy');
                Route::put('attendance/policy', [AttendancePolicyController::class, 'save'])->middleware('can:attendance.policy')->name('attendance.policy.save');
                Route::post('attendance/sites', [AttendancePolicyController::class, 'storeSite'])->middleware('can:attendance.policy')->name('attendance.sites.store');
                Route::put('attendance/sites/{id}', [AttendancePolicyController::class, 'updateSite'])->whereNumber('id')->middleware('can:attendance.policy')->name('attendance.sites.update');
                Route::post('attendance/import', [AttendancePolicyController::class, 'import'])->middleware(['can:attendance.policy', 'throttle:10,1'])->name('attendance.import');
                Route::get('attendance/kiosk/{id}', [AttendancePolicyController::class, 'kiosk'])->whereNumber('id')->middleware('can:attendance.kiosk')->name('attendance.kiosk');
                Route::get('attendance/qr', [AttendancePolicyController::class, 'scan'])->middleware('can:attendance.punch')->name('attendance.qr');
                Route::post('attendance/qr', [AttendancePolicyController::class, 'scanPunch'])->middleware(['can:attendance.punch', 'throttle:20,1'])->name('attendance.qr.punch');
            });

            // Shifts
            Route::middleware('module:shifts')->group(function () {
                Route::get('shifts', [ShiftController::class, 'index'])->middleware('can:shifts.view')->name('shifts.index');
                Route::get('shifts/create', [ShiftController::class, 'create'])->middleware('can:shifts.manage')->name('shifts.create');
                Route::post('shifts', [ShiftController::class, 'store'])->middleware('can:shifts.manage')->name('shifts.store');
                Route::post('shifts/assign', [ShiftController::class, 'assign'])->middleware('can:shifts.manage')->name('shifts.assign');
                Route::get('shifts/{id}/edit', [ShiftController::class, 'edit'])->whereNumber('id')->middleware('can:shifts.manage')->name('shifts.edit');
                Route::put('shifts/{id}', [ShiftController::class, 'update'])->whereNumber('id')->middleware('can:shifts.manage')->name('shifts.update');
                Route::delete('shifts/{id}', [ShiftController::class, 'destroy'])->whereNumber('id')->middleware('can:shifts.manage')->name('shifts.destroy');
            });

            // Holidays
            Route::middleware('module:holidays')->group(function () {
                Route::get('holidays', [HolidayController::class, 'index'])->middleware('can:holidays.view')->name('holidays.index');
                Route::post('holidays/calendars', [HolidayController::class, 'storeCalendar'])->middleware('can:holidays.manage')->name('holidays.calendars.store');
                Route::delete('holidays/calendars/{id}', [HolidayController::class, 'destroyCalendar'])->whereNumber('id')->middleware('can:holidays.manage')->name('holidays.calendars.destroy');
                Route::post('holidays/calendars/{calendarId}/holidays', [HolidayController::class, 'store'])->whereNumber('calendarId')->middleware('can:holidays.manage')->name('holidays.store');
                Route::delete('holidays/calendars/{calendarId}/holidays/{id}', [HolidayController::class, 'destroy'])->whereNumber(['calendarId', 'id'])->middleware('can:holidays.manage')->name('holidays.destroy');
            });

            // Leave
            Route::middleware('module:leave')->group(function () {
                Route::get('leave/my', [LeaveController::class, 'my'])->middleware('can:leave.apply')->name('leave.my');
                Route::post('leave/requests', [LeaveController::class, 'apply'])->middleware('can:leave.apply')->name('leave.apply');
                Route::post('leave/requests/{leaveRequest}/cancel', [LeaveController::class, 'cancel'])->name('leave.cancel');
                Route::get('leave/requests', [LeaveController::class, 'index'])->middleware('can:leave.view')->name('leave.index');
                Route::get('leave/approvals', [LeaveController::class, 'approvals'])->middleware('can:leave.approve')->name('leave.approvals');
                Route::post('leave/requests/{leaveRequest}/decision', [LeaveController::class, 'decide'])->middleware('can:leave.approve')->name('leave.decide');
                Route::get('leave/types', [LeaveController::class, 'types'])->middleware('can:leave.manage')->name('leave.types');
                Route::post('leave/types', [LeaveController::class, 'storeType'])->middleware('can:leave.manage')->name('leave.types.store');
                Route::put('leave/types/{id}', [LeaveController::class, 'updateType'])->whereNumber('id')->middleware('can:leave.manage')->name('leave.types.update');
                Route::get('leave/balances', [LeaveController::class, 'balances'])->middleware('can:leave.manage')->name('leave.balances');
                Route::post('leave/balances/adjust', [LeaveController::class, 'adjust'])->middleware('can:leave.manage')->name('leave.adjust');
            });

            // Payroll
            Route::middleware('module:payroll')->group(function () {
                Route::get('payroll/components', [PayrollController::class, 'components'])->middleware('can:payroll.manage')->name('payroll.components');
                Route::post('payroll/components', [PayrollController::class, 'storeComponent'])->middleware('can:payroll.manage')->name('payroll.components.store');
                Route::put('payroll/components/{id}', [PayrollController::class, 'updateComponent'])->whereNumber('id')->middleware('can:payroll.manage')->name('payroll.components.update');
                Route::get('payroll/salaries', [PayrollController::class, 'salaries'])->middleware('can:payroll.view')->name('payroll.salaries');
                Route::get('payroll/salaries/{employee}', [PayrollController::class, 'salary'])->middleware('can:payroll.view')->name('payroll.salary');
                Route::post('payroll/salaries/{employee}', [PayrollController::class, 'reviseSalary'])->middleware('can:payroll.manage')->name('payroll.salary.revise');
                Route::get('payroll/runs', [PayrollController::class, 'runs'])->middleware('can:payroll.view')->name('payroll.runs');
                Route::post('payroll/runs', [PayrollController::class, 'storeRun'])->middleware('can:payroll.manage')->name('payroll.runs.store');
                Route::get('payroll/runs/{run}', [PayrollController::class, 'showRun'])->middleware('can:payroll.view')->name('payroll.runs.show');
                Route::post('payroll/runs/{run}/action', [PayrollController::class, 'runAction'])->middleware('can:payroll.manage')->name('payroll.runs.action');
                Route::get('payroll/runs/{run}/bank-file', [PayrollController::class, 'bankFile'])->middleware('can:payroll.manage')->name('payroll.runs.bank');
                Route::get('payroll/runs/{run}/journal', [RulePackController::class, 'journal'])->middleware('can:payroll.manage')->name('payroll.runs.journal');
                Route::get('payroll/rule-packs', [RulePackController::class, 'index'])->middleware('can:payroll.manage')->name('payroll.rule-packs');
                Route::post('payroll/rule-packs', [RulePackController::class, 'store'])->middleware('can:payroll.manage')->name('payroll.rule-packs.store');
                Route::get('payroll/rule-packs/{id}', [RulePackController::class, 'edit'])->whereNumber('id')->middleware('can:payroll.manage')->name('payroll.rule-packs.edit');
                Route::put('payroll/rule-packs/{id}', [RulePackController::class, 'update'])->whereNumber('id')->middleware('can:payroll.manage')->name('payroll.rule-packs.update');
                Route::post('payroll/rule-packs/{id}/preview', [RulePackController::class, 'preview'])->whereNumber('id')->middleware('can:payroll.manage')->name('payroll.rule-packs.preview');
                Route::put('payroll/gl-accounts', [RulePackController::class, 'saveAccounts'])->middleware('can:payroll.manage')->name('payroll.gl-accounts');
                Route::post('payroll/runs/{run}/adjustments', [PayrollController::class, 'storeAdjustment'])->middleware('can:payroll.manage')->name('payroll.adjustments.store');
                Route::delete('payroll/runs/{run}/adjustments/{id}', [PayrollController::class, 'destroyAdjustment'])->whereNumber('id')->middleware('can:payroll.manage')->name('payroll.adjustments.destroy');
                Route::get('payslips', [PayrollController::class, 'myPayslips'])->middleware('can:payroll.payslips')->name('payslips.my');
                Route::get('payslips/{payslip}', [PayrollController::class, 'showPayslip'])->name('payslips.show');
                Route::get('payslips/{payslip}/pdf', [PayrollController::class, 'payslipPdf'])->name('payslips.pdf');
            });

            // Expenses and reimbursements
            Route::middleware('module:expenses')->group(function () {
                Route::get('expenses/my', [ExpenseController::class, 'my'])->middleware('can:expenses.submit')->name('expenses.my');
                Route::post('expenses', [ExpenseController::class, 'store'])->middleware('can:expenses.submit')->name('expenses.store');
                Route::post('expenses/{claim}/submit', [ExpenseController::class, 'submit'])->middleware('can:expenses.submit')->name('expenses.submit');
                Route::post('expenses/{claim}/cancel', [ExpenseController::class, 'cancel'])->middleware('can:expenses.submit')->name('expenses.cancel');
                Route::get('expenses/approvals', [ExpenseController::class, 'approvals'])->middleware('can:expenses.approve')->name('expenses.approvals');
                Route::post('expenses/{claim}/decision', [ExpenseController::class, 'decide'])->middleware('can:expenses.approve')->name('expenses.decide');
                Route::get('expenses', [ExpenseController::class, 'index'])->middleware('can:expenses.view')->name('expenses.index');
                Route::get('expenses/receipts/{itemId}', [ExpenseController::class, 'receipt'])->whereNumber('itemId')->name('expenses.receipt');
                Route::get('expenses/categories', [ExpenseController::class, 'categories'])->middleware('can:expenses.manage')->name('expenses.categories');
                Route::post('expenses/categories', [ExpenseController::class, 'storeCategory'])->middleware('can:expenses.manage')->name('expenses.categories.store');
                Route::post('expenses/categories/{id}/toggle', [ExpenseController::class, 'toggleCategory'])->whereNumber('id')->middleware('can:expenses.manage')->name('expenses.categories.toggle');
            });
            Route::middleware('module:reimbursements')->group(function () {
                Route::get('reimbursements', [ExpenseController::class, 'reimbursements'])->middleware('can:reimbursements.manage')->name('reimbursements.index');
                Route::post('reimbursements/{id}/pay', [ExpenseController::class, 'payReimbursement'])->whereNumber('id')->middleware('can:reimbursements.manage')->name('reimbursements.pay');
            });

            // Loans and advances
            Route::middleware('module:loans')->group(function () {
                Route::get('loans/my', [LoanBenefitController::class, 'myLoans'])->middleware('can:loans.request')->name('loans.my');
                Route::post('loans', [LoanBenefitController::class, 'requestLoan'])->middleware('can:loans.request')->name('loans.request');
                Route::get('loans', [LoanBenefitController::class, 'loans'])->middleware('can:loans.manage')->name('loans.index');
                Route::post('loans/{loan}/decision', [LoanBenefitController::class, 'decideLoan'])->middleware('can:loans.manage')->name('loans.decide');
                Route::post('loans/{loan}/repayments', [LoanBenefitController::class, 'repay'])->middleware('can:loans.manage')->name('loans.repay');
            });

            // Benefits
            Route::middleware('module:benefits')->group(function () {
                Route::get('benefits', [LoanBenefitController::class, 'benefits'])->middleware('can:benefits.view')->name('benefits.index');
                Route::post('benefits/plans', [LoanBenefitController::class, 'storePlan'])->middleware('can:benefits.manage')->name('benefits.plans.store');
                Route::post('benefits/plans/{id}/toggle', [LoanBenefitController::class, 'togglePlan'])->whereNumber('id')->middleware('can:benefits.manage')->name('benefits.plans.toggle');
                Route::post('benefits/plans/{planId}/enroll', [LoanBenefitController::class, 'enroll'])->whereNumber('planId')->name('benefits.enroll');
                Route::post('benefits/enrollments', [LoanBenefitController::class, 'enrollEmployee'])->middleware('can:benefits.manage')->name('benefits.enroll-employee');
                Route::post('benefits/enrollments/{id}/end', [LoanBenefitController::class, 'endEnrollment'])->whereNumber('id')->name('benefits.end');
            });

            // Recruitment (ATS)
            Route::middleware('module:recruitment')->group(function () {
                Route::get('recruitment', [RecruitmentController::class, 'index'])->middleware('can:recruitment.view')->name('recruitment.index');
                Route::get('recruitment/openings/create', [RecruitmentController::class, 'create'])->middleware('can:recruitment.manage')->name('recruitment.openings.create');
                Route::post('recruitment/openings', [RecruitmentController::class, 'store'])->middleware('can:recruitment.manage')->name('recruitment.openings.store');
                Route::get('recruitment/openings/{opening}', [RecruitmentController::class, 'show'])->middleware('can:recruitment.view')->name('recruitment.openings.show');
                Route::get('recruitment/openings/{opening}/edit', [RecruitmentController::class, 'edit'])->middleware('can:recruitment.manage')->name('recruitment.openings.edit');
                Route::put('recruitment/openings/{opening}', [RecruitmentController::class, 'update'])->middleware('can:recruitment.manage')->name('recruitment.openings.update');
                Route::post('recruitment/openings/{opening}/status', [RecruitmentController::class, 'status'])->middleware('can:recruitment.manage')->name('recruitment.openings.status');
                Route::get('recruitment/candidates', [RecruitmentController::class, 'candidates'])->middleware('can:recruitment.view')->name('recruitment.candidates');
                Route::post('recruitment/candidates', [RecruitmentController::class, 'addCandidate'])->middleware('can:recruitment.manage')->name('recruitment.candidates.store');
                Route::get('recruitment/candidates/{candidate}/resume', [RecruitmentController::class, 'resume'])->middleware('can:recruitment.view')->name('recruitment.resume');
                Route::get('recruitment/applications/{application}', [RecruitmentController::class, 'application'])->middleware('can:recruitment.view')->name('recruitment.applications.show');
                Route::post('recruitment/applications/{application}/stage', [RecruitmentController::class, 'stage'])->middleware('can:recruitment.manage')->name('recruitment.applications.stage');
                Route::post('recruitment/applications/{application}/notes', [RecruitmentController::class, 'note'])->middleware('can:recruitment.view')->name('recruitment.applications.note');
                Route::post('recruitment/applications/{application}/interviews', [RecruitmentController::class, 'interview'])->middleware('can:recruitment.manage')->name('recruitment.applications.interview');
                Route::post('recruitment/interviews/{interviewId}/feedback', [RecruitmentController::class, 'feedback'])->whereNumber('interviewId')->middleware('can:recruitment.view')->name('recruitment.interviews.feedback');
                Route::post('recruitment/applications/{application}/offers', [RecruitmentController::class, 'offer'])->middleware('can:recruitment.manage')->name('recruitment.applications.offer');
                Route::post('recruitment/offers/{offer}', [RecruitmentController::class, 'offerAction'])->middleware('can:recruitment.manage')->name('recruitment.offers.action');
                Route::post('recruitment/applications/{application}/hire', [RecruitmentController::class, 'hire'])->middleware(['can:recruitment.manage', 'can:employees.create'])->name('recruitment.applications.hire');
                Route::get('recruitment/requisitions', [RecruitmentController::class, 'requisitions'])->middleware('can:recruitment.requisition')->name('recruitment.requisitions');
                Route::post('recruitment/requisitions', [RecruitmentController::class, 'storeRequisition'])->middleware('can:recruitment.requisition')->name('recruitment.requisitions.store');
                Route::post('recruitment/requisitions/{id}/decision', [RecruitmentController::class, 'decideRequisition'])->whereNumber('id')->middleware('can:recruitment.approve')->name('recruitment.requisitions.decide');
                Route::get('recruitment/settings', [PrejoinController::class, 'settings'])->middleware('can:recruitment.manage')->name('recruitment.settings');
                Route::put('recruitment/settings', [PrejoinController::class, 'saveSettings'])->middleware('can:recruitment.manage')->name('recruitment.settings.save');
                Route::post('recruitment/offers/{offer}/prejoin', [PrejoinController::class, 'resend'])->middleware('can:recruitment.manage')->name('recruitment.prejoin.resend');
                Route::get('recruitment/prejoin-documents/{id}', [PrejoinController::class, 'download'])->whereNumber('id')->middleware('can:recruitment.view')->name('recruitment.prejoin.document');
                Route::post('recruitment/candidates/{candidate}/erase', [PrejoinController::class, 'erase'])->middleware('can:recruitment.manage')->name('recruitment.candidates.erase');
            });

            // Onboarding & offboarding
            Route::get('my-lifecycle', [LifecycleController::class, 'my'])->name('lifecycle.my');
            Route::post('lifecycle/tasks/{id}/toggle', [LifecycleController::class, 'toggleTask'])->whereNumber('id')->name('lifecycle.tasks.toggle');
            Route::middleware('module:offboarding')->group(function () {
                Route::post('lifecycle/resign', [LifecycleController::class, 'resign'])->middleware('can:offboarding.resign')->name('lifecycle.resign');
                Route::post('lifecycle/resignations/{id}/withdraw', [LifecycleController::class, 'withdrawResignation'])->whereNumber('id')->middleware('can:offboarding.resign')->name('lifecycle.resign.withdraw');
                Route::get('lifecycle/resignations', [LifecycleController::class, 'resignations'])->middleware('can:offboarding.view')->name('lifecycle.resignations');
                Route::post('lifecycle/resignations/{id}/decision', [LifecycleController::class, 'decideResignation'])->whereNumber('id')->middleware('can:offboarding.manage')->name('lifecycle.resignations.decide');
                Route::get('lifecycle/exit/{employee}', [LifecycleController::class, 'exit'])->middleware('can:offboarding.view')->name('lifecycle.exit');
                Route::post('lifecycle/exit/{employee}/interview', [LifecycleController::class, 'saveInterview'])->middleware('can:offboarding.manage')->name('lifecycle.exit.interview');
                Route::post('lifecycle/exit/{employee}/settlement', [LifecycleController::class, 'saveSettlement'])->middleware('can:offboarding.manage')->name('lifecycle.exit.settlement');
                Route::post('lifecycle/settlements/{id}', [LifecycleController::class, 'settlementAction'])->whereNumber('id')->middleware('can:offboarding.manage')->name('lifecycle.settlements.action');
            });
            foreach (['onboarding', 'offboarding'] as $lc) {
                Route::middleware('module:'.$lc)->group(function () use ($lc) {
                    Route::get('lifecycle/'.$lc, [LifecycleController::class, 'checklists'])->defaults('type', $lc)->middleware('can:'.$lc.'.view')->name('lifecycle.'.$lc);
                    Route::post('lifecycle/'.$lc, [LifecycleController::class, 'startChecklist'])->defaults('type', $lc)->middleware('can:'.$lc.'.manage')->name('lifecycle.'.$lc.'.start');
                    Route::get('lifecycle/'.$lc.'/templates', [LifecycleController::class, 'templates'])->defaults('type', $lc)->middleware('can:'.$lc.'.manage')->name('lifecycle.'.$lc.'.templates');
                    Route::post('lifecycle/'.$lc.'/templates', [LifecycleController::class, 'storeTemplate'])->defaults('type', $lc)->middleware('can:'.$lc.'.manage')->name('lifecycle.'.$lc.'.templates.store');
                });
            }
            Route::get('lifecycle/checklists/{id}', [LifecycleController::class, 'showChecklist'])->whereNumber('id')->name('lifecycle.checklist');
            Route::post('lifecycle/checklists/{id}/tasks', [LifecycleController::class, 'addTask'])->whereNumber('id')->name('lifecycle.checklist.task');
            Route::post('lifecycle/templates/{templateId}/items', [LifecycleController::class, 'storeTemplateItem'])->whereNumber('templateId')->name('lifecycle.templates.items.store');
            Route::delete('lifecycle/templates/{templateId}/items/{id}', [LifecycleController::class, 'destroyTemplateItem'])->whereNumber(['templateId', 'id'])->name('lifecycle.templates.items.destroy');

            // Performance reviews
            Route::middleware('module:performance')->group(function () {
                Route::get('performance', [PerformanceController::class, 'index'])->name('performance.index');
                Route::get('performance/reviews/{id}', [PerformanceController::class, 'show'])->whereNumber('id')->name('performance.reviews.show');
                Route::post('performance/reviews/{id}/self', [PerformanceController::class, 'submitSelf'])->whereNumber('id')->middleware('can:performance.self')->name('performance.reviews.self');
                Route::post('performance/reviews/{id}/manager', [PerformanceController::class, 'submitManager'])->whereNumber('id')->name('performance.reviews.manager');
                Route::post('performance/reviews/{id}/acknowledge', [PerformanceController::class, 'acknowledge'])->whereNumber('id')->middleware('can:performance.self')->name('performance.reviews.acknowledge');
                Route::get('performance/cycles', [PerformanceController::class, 'cycles'])->middleware('can:performance.manage')->name('performance.cycles');
                Route::post('performance/cycles', [PerformanceController::class, 'storeCycle'])->middleware('can:performance.manage')->name('performance.cycles.store');
                Route::get('performance/cycles/{id}', [PerformanceController::class, 'showCycle'])->whereNumber('id')->middleware('can:performance.manage')->name('performance.cycles.show');
                Route::post('performance/cycles/{id}/launch', [PerformanceController::class, 'launch'])->whereNumber('id')->middleware('can:performance.manage')->name('performance.cycles.launch');
                Route::post('performance/cycles/{id}/close', [PerformanceController::class, 'close'])->whereNumber('id')->middleware('can:performance.manage')->name('performance.cycles.close');
                Route::post('performance/reviews/{id}/feedback', [ReviewFeedbackController::class, 'request'])->whereNumber('id')->name('performance.feedback.request');
                Route::get('performance/feedback/{id}', [ReviewFeedbackController::class, 'show'])->whereNumber('id')->name('performance.feedback.show');
                Route::post('performance/feedback/{id}', [ReviewFeedbackController::class, 'submit'])->whereNumber('id')->name('performance.feedback.submit');
                Route::get('performance/pips', [ImprovementPlanController::class, 'index'])->name('performance.pips');
                Route::post('performance/pips', [ImprovementPlanController::class, 'store'])->name('performance.pips.store');
                Route::get('performance/pips/{id}', [ImprovementPlanController::class, 'show'])->whereNumber('id')->name('performance.pips.show');
                Route::put('performance/pips/{id}', [ImprovementPlanController::class, 'update'])->whereNumber('id')->name('performance.pips.update');
                Route::post('performance/pips/{id}/objectives', [ImprovementPlanController::class, 'addObjective'])->whereNumber('id')->name('performance.pips.objectives.store');
                Route::put('performance/pips/{id}/objectives/{objectiveId}', [ImprovementPlanController::class, 'updateObjective'])->whereNumber(['id', 'objectiveId'])->name('performance.pips.objectives.update');
                Route::post('performance/pips/{id}/checkins', [ImprovementPlanController::class, 'checkin'])->whereNumber('id')->name('performance.pips.checkins.store');
                Route::post('performance/pips/{id}/acknowledge', [ImprovementPlanController::class, 'acknowledge'])->whereNumber('id')->name('performance.pips.acknowledge');
            });

            // Goals
            Route::middleware('module:goals')->group(function () {
                Route::get('goals', [GoalController::class, 'index'])->name('goals.index');
                Route::post('goals', [GoalController::class, 'store'])->name('goals.store');
                Route::put('goals/{id}', [GoalController::class, 'update'])->whereNumber('id')->name('goals.update');
                Route::post('goals/{id}/check-in', [GoalController::class, 'checkIn'])->whereNumber('id')->name('goals.check-in');
                Route::delete('goals/{id}', [GoalController::class, 'destroy'])->whereNumber('id')->name('goals.destroy');
            });

            // Tasks & projects
            Route::middleware('module:tasks')->group(function () {
                Route::get('tasks', [TaskController::class, 'index'])->middleware('can:tasks.view')->name('tasks.index');
                Route::post('tasks', [TaskController::class, 'store'])->middleware('can:tasks.view')->name('tasks.store');
                Route::get('tasks/{task}', [TaskController::class, 'show'])->name('tasks.show');
                Route::put('tasks/{task}', [TaskController::class, 'update'])->name('tasks.update');
                Route::post('tasks/{task}/status', [TaskController::class, 'status'])->name('tasks.status');
                Route::post('tasks/{task}/comments', [TaskController::class, 'comment'])->name('tasks.comment');
                Route::delete('tasks/{task}', [TaskController::class, 'destroy'])->name('tasks.destroy');
            });
            Route::middleware('module:projects')->group(function () {
                Route::get('projects', [ProjectController::class, 'index'])->name('projects.index');
                Route::get('projects/create', [ProjectController::class, 'create'])->middleware('can:projects.manage')->name('projects.create');
                Route::post('projects', [ProjectController::class, 'store'])->middleware('can:projects.manage')->name('projects.store');
                Route::get('projects/{project}', [ProjectController::class, 'show'])->name('projects.show');
                Route::get('projects/{project}/edit', [ProjectController::class, 'edit'])->name('projects.edit');
                Route::put('projects/{project}', [ProjectController::class, 'update'])->name('projects.update');
                Route::post('projects/{project}/members', [ProjectController::class, 'addMember'])->name('projects.members.store');
                Route::delete('projects/{project}/members/{employeeId}', [ProjectController::class, 'removeMember'])->whereNumber('employeeId')->name('projects.members.destroy');
            });

            // Timesheets
            Route::middleware('module:timesheets')->group(function () {
                Route::get('timesheets', [TimesheetController::class, 'my'])->middleware('can:timesheets.submit')->name('timesheets.my');
                Route::post('timesheets', [TimesheetController::class, 'save'])->middleware('can:timesheets.submit')->name('timesheets.save');
                Route::get('timesheets/approvals', [TimesheetController::class, 'approvals'])->middleware('can:timesheets.approve')->name('timesheets.approvals');
                Route::post('timesheets/{id}/decision', [TimesheetController::class, 'decide'])->whereNumber('id')->middleware('can:timesheets.approve')->name('timesheets.decide');
                Route::get('timesheets/report', [TimesheetController::class, 'report'])->middleware('can:timesheets.view')->name('timesheets.report');
            });

            // Learning & training
            Route::middleware('module:learning')->group(function () {
                Route::get('learning', [LearningController::class, 'index'])->middleware('can:learning.view')->name('learning.index');
                Route::get('learning/manage', [LearningController::class, 'courses'])->middleware('can:learning.manage')->name('learning.courses');
                Route::get('learning/manage/create', [LearningController::class, 'create'])->middleware('can:learning.manage')->name('learning.courses.create');
                Route::post('learning/manage', [LearningController::class, 'store'])->middleware('can:learning.manage')->name('learning.courses.store');
                Route::get('learning/manage/{course}', [LearningController::class, 'manage'])->middleware('can:learning.manage')->name('learning.courses.manage');
                Route::get('learning/manage/{course}/edit', [LearningController::class, 'edit'])->middleware('can:learning.manage')->name('learning.courses.edit');
                Route::put('learning/manage/{course}', [LearningController::class, 'update'])->middleware('can:learning.manage')->name('learning.courses.update');
                Route::post('learning/manage/{course}/assign', [LearningController::class, 'assign'])->middleware('can:learning.manage')->name('learning.courses.assign');
                Route::post('learning/assignments/{id}/complete', [LearningController::class, 'record'])->whereNumber('id')->middleware('can:learning.manage')->name('learning.assignments.complete');
                Route::get('learning/{course}', [LearningController::class, 'show'])->middleware('can:learning.view')->name('learning.show');
                Route::post('learning/{course}/enroll', [LearningController::class, 'enroll'])->middleware('can:learning.view')->name('learning.enroll');
                Route::post('learning/{course}/progress', [LearningController::class, 'progress'])->middleware('can:learning.view')->name('learning.progress');
            });
            Route::middleware('module:training')->group(function () {
                Route::get('training', [TrainingController::class, 'index'])->middleware('can:training.view')->name('training.index');
                Route::post('training', [TrainingController::class, 'store'])->middleware('can:training.manage')->name('training.store');
                Route::get('training/{session}', [TrainingController::class, 'show'])->middleware('can:training.view')->name('training.show');
                Route::post('training/{session}/register', [TrainingController::class, 'register'])->middleware('can:training.view')->name('training.register');
                Route::post('training/{session}/cancel', [TrainingController::class, 'cancel'])->middleware('can:training.view')->name('training.cancel');
                Route::post('training/{session}/feedback', [TrainingController::class, 'feedback'])->middleware('can:training.view')->name('training.feedback');
                Route::post('training/{session}/enrol', [TrainingController::class, 'enrol'])->middleware('can:training.manage')->name('training.enrol');
                Route::post('training/{session}/attendance', [TrainingController::class, 'attendance'])->middleware('can:training.manage')->name('training.attendance');
                Route::post('training/{session}/status', [TrainingController::class, 'status'])->middleware('can:training.manage')->name('training.status');
            });

            // Assets
            Route::middleware('module:assets')->group(function () {
                Route::get('assets', [AssetController::class, 'index'])->middleware('can:assets.view')->name('assets.index');
                Route::post('assets', [AssetController::class, 'store'])->middleware('can:assets.manage')->name('assets.store');
                Route::post('assets/assignments/{assignmentId}/acknowledge', [AssetController::class, 'acknowledge'])->whereNumber('assignmentId')->middleware('can:assets.view')->name('assets.acknowledge');
                Route::get('assets/{asset}', [AssetController::class, 'show'])->middleware('can:assets.view')->name('assets.show');
                Route::put('assets/{asset}', [AssetController::class, 'update'])->middleware('can:assets.manage')->name('assets.update');
                Route::post('assets/{asset}/assign', [AssetController::class, 'assign'])->middleware('can:assets.manage')->name('assets.assign');
                Route::post('assets/{asset}/return', [AssetController::class, 'return'])->middleware('can:assets.manage')->name('assets.return');
            });

            // Documents
            Route::middleware('module:documents')->group(function () {
                Route::get('documents', [DocumentController::class, 'index'])->middleware('can:documents.view')->name('documents.index');
                Route::post('documents', [DocumentController::class, 'store'])->middleware('can:documents.manage')->name('documents.store');
                Route::get('documents/employee/{employee}', [DocumentController::class, 'employee'])->name('documents.employee');
                Route::get('documents/{document}', [DocumentController::class, 'show'])->name('documents.show');
                Route::get('documents/{document}/download/{version?}', [DocumentController::class, 'download'])->whereNumber('version')->name('documents.download');
                Route::post('documents/{document}/version', [DocumentController::class, 'version'])->middleware('can:documents.manage')->name('documents.version');
                Route::post('documents/{document}/acknowledge', [DocumentController::class, 'acknowledge'])->name('documents.acknowledge');
                Route::delete('documents/{document}', [DocumentController::class, 'destroy'])->middleware('can:documents.manage')->name('documents.destroy');
            });

            // Helpdesk
            Route::middleware('module:helpdesk')->group(function () {
                Route::get('helpdesk', [HelpdeskController::class, 'index'])->name('helpdesk.index');
                Route::post('helpdesk', [HelpdeskController::class, 'store'])->middleware('can:helpdesk.submit')->name('helpdesk.store');
                Route::get('helpdesk/categories', [HelpdeskController::class, 'categories'])->middleware('can:helpdesk.manage')->name('helpdesk.categories');
                Route::post('helpdesk/categories', [HelpdeskController::class, 'storeCategory'])->middleware('can:helpdesk.manage')->name('helpdesk.categories.store');
                Route::put('helpdesk/categories/{id}', [HelpdeskController::class, 'updateCategory'])->whereNumber('id')->middleware('can:helpdesk.manage')->name('helpdesk.categories.update');
                Route::get('helpdesk/attachments/{messageId}', [HelpdeskController::class, 'attachment'])->whereNumber('messageId')->name('helpdesk.attachment');
                Route::get('helpdesk/{ticket}', [HelpdeskController::class, 'show'])->name('helpdesk.show');
                Route::post('helpdesk/{ticket}/reply', [HelpdeskController::class, 'reply'])->name('helpdesk.reply');
                Route::put('helpdesk/{ticket}', [HelpdeskController::class, 'update'])->middleware('can:helpdesk.manage')->name('helpdesk.update');
                Route::post('helpdesk/{ticket}/rate', [HelpdeskController::class, 'rate'])->name('helpdesk.rate');
            });

            // Announcements
            Route::middleware('module:announcements')->group(function () {
                Route::get('announcements', [AnnouncementController::class, 'index'])->middleware('can:announcements.view')->name('announcements.index');
                Route::post('announcements', [AnnouncementController::class, 'store'])->middleware('can:announcements.manage')->name('announcements.store');
                Route::get('announcements/{id}', [AnnouncementController::class, 'show'])->whereNumber('id')->middleware('can:announcements.view')->name('announcements.show');
                Route::post('announcements/{id}/acknowledge', [AnnouncementController::class, 'acknowledge'])->whereNumber('id')->middleware('can:announcements.view')->name('announcements.acknowledge');
                Route::delete('announcements/{id}', [AnnouncementController::class, 'destroy'])->whereNumber('id')->middleware('can:announcements.manage')->name('announcements.destroy');
            });

            // Engagement
            Route::middleware('module:engagement')->group(function () {
                Route::get('engagement', [EngagementController::class, 'index'])->name('engagement.index');
                Route::post('engagement/recognitions', [EngagementController::class, 'recognise'])->middleware('can:engagement.participate')->name('engagement.recognise');
                Route::delete('engagement/recognitions/{id}', [EngagementController::class, 'destroyRecognition'])->whereNumber('id')->middleware('can:engagement.manage')->name('engagement.recognitions.destroy');
                Route::get('engagement/suggestions', [EngagementController::class, 'suggestions'])->name('engagement.suggestions');
                Route::post('engagement/suggestions', [EngagementController::class, 'suggest'])->middleware('can:engagement.participate')->name('engagement.suggest');
                Route::put('engagement/suggestions/{id}', [EngagementController::class, 'respond'])->whereNumber('id')->middleware('can:engagement.manage')->name('engagement.suggestions.respond');
            });

            // Surveys
            Route::middleware('module:surveys')->group(function () {
                Route::get('surveys', [SurveyController::class, 'index'])->name('surveys.index');
                Route::post('surveys', [SurveyController::class, 'store'])->middleware('can:surveys.manage')->name('surveys.store');
                Route::get('surveys/{survey}', [SurveyController::class, 'show'])->name('surveys.show');
                Route::post('surveys/{survey}/respond', [SurveyController::class, 'respond'])->middleware('can:surveys.respond')->name('surveys.respond');
                Route::get('surveys/{survey}/edit', [SurveyController::class, 'edit'])->middleware('can:surveys.manage')->name('surveys.edit');
                Route::post('surveys/{survey}/questions', [SurveyController::class, 'addQuestion'])->middleware('can:surveys.manage')->name('surveys.questions.store');
                Route::delete('surveys/{survey}/questions/{questionId}', [SurveyController::class, 'removeQuestion'])->whereNumber('questionId')->middleware('can:surveys.manage')->name('surveys.questions.destroy');
                Route::post('surveys/{survey}/status', [SurveyController::class, 'status'])->middleware('can:surveys.manage')->name('surveys.status');
                Route::get('surveys/{survey}/results', [SurveyController::class, 'results'])->middleware('can:surveys.manage')->name('surveys.results');
            });

            // Grievances (confidential)
            Route::middleware('module:grievances')->group(function () {
                Route::get('grievances', [GrievanceController::class, 'index'])->name('grievances.index');
                Route::post('grievances', [GrievanceController::class, 'store'])->middleware('can:grievances.submit')->name('grievances.store');
                Route::get('grievances/{grievance}', [GrievanceController::class, 'show'])->name('grievances.show');
                Route::post('grievances/{grievance}/notes', [GrievanceController::class, 'note'])->name('grievances.note');
                Route::put('grievances/{grievance}', [GrievanceController::class, 'update'])->middleware('can:grievances.manage')->name('grievances.update');
            });

            // Disciplinary
            Route::middleware('module:disciplinary')->group(function () {
                Route::get('disciplinary', [DisciplinaryController::class, 'index'])->middleware('can:disciplinary.view')->name('disciplinary.index');
                Route::post('disciplinary', [DisciplinaryController::class, 'store'])->middleware('can:disciplinary.manage')->name('disciplinary.store');
                Route::get('disciplinary/{case}', [DisciplinaryController::class, 'show'])->name('disciplinary.show');
                Route::put('disciplinary/{case}', [DisciplinaryController::class, 'update'])->middleware('can:disciplinary.manage')->name('disciplinary.update');
                Route::post('disciplinary/{case}/acknowledge', [DisciplinaryController::class, 'acknowledge'])->name('disciplinary.acknowledge');
            });

            // Travel
            Route::middleware('module:travel')->group(function () {
                Route::get('travel', [TravelController::class, 'index'])->name('travel.index');
                Route::post('travel', [TravelController::class, 'store'])->middleware('can:travel.request')->name('travel.store');
                Route::post('travel/{travel}/decision', [TravelController::class, 'decide'])->middleware('can:travel.approve')->name('travel.decide');
                Route::post('travel/{travel}/cancel', [TravelController::class, 'cancel'])->middleware('can:travel.request')->name('travel.cancel');
                Route::post('travel/{travel}/advance', [TravelController::class, 'payAdvance'])->middleware('can:travel.manage')->name('travel.advance');
                Route::post('travel/{travel}/settle', [TravelController::class, 'settle'])->middleware('can:travel.manage')->name('travel.settle');
            });

            // Visitors
            Route::middleware('module:visitors')->group(function () {
                Route::get('visitors', [VisitorController::class, 'index'])->name('visitors.index');
                Route::post('visitors', [VisitorController::class, 'store'])->name('visitors.store');
                Route::post('visitors/{id}/check-in', [VisitorController::class, 'checkIn'])->whereNumber('id')->middleware('can:visitors.manage')->name('visitors.check-in');
                Route::post('visitors/{id}/check-out', [VisitorController::class, 'checkOut'])->whereNumber('id')->middleware('can:visitors.manage')->name('visitors.check-out');
                Route::post('visitors/{id}/cancel', [VisitorController::class, 'cancel'])->whereNumber('id')->name('visitors.cancel');
            });

            // Compliance calendar
            Route::middleware('module:compliance')->group(function () {
                Route::get('compliance', [ComplianceController::class, 'index'])->middleware('can:compliance.view')->name('compliance.index');
                Route::post('compliance', [ComplianceController::class, 'store'])->middleware('can:compliance.manage')->name('compliance.store');
                Route::get('compliance/{id}', [ComplianceController::class, 'show'])->whereNumber('id')->middleware('can:compliance.view')->name('compliance.show');
                Route::put('compliance/{id}', [ComplianceController::class, 'update'])->whereNumber('id')->middleware('can:compliance.manage')->name('compliance.update');
                Route::post('compliance/{id}/complete', [ComplianceController::class, 'complete'])->whereNumber('id')->middleware('can:compliance.manage')->name('compliance.complete');
                Route::get('compliance/evidence/{logId}', [ComplianceController::class, 'evidence'])->whereNumber('logId')->middleware('can:compliance.view')->name('compliance.evidence');
            });

            // Succession & workforce planning
            Route::middleware('module:succession')->group(function () {
                Route::get('succession', [PlanningController::class, 'succession'])->middleware('can:succession.view')->name('succession.index');
                Route::post('succession', [PlanningController::class, 'storePlan'])->middleware('can:succession.manage')->name('succession.store');
                Route::put('succession/{id}', [PlanningController::class, 'updatePlan'])->whereNumber('id')->middleware('can:succession.manage')->name('succession.update');
                Route::delete('succession/{id}', [PlanningController::class, 'destroyPlan'])->whereNumber('id')->middleware('can:succession.manage')->name('succession.destroy');
                Route::post('succession/{id}/successors', [PlanningController::class, 'addSuccessor'])->whereNumber('id')->middleware('can:succession.manage')->name('succession.successors.store');
                Route::delete('succession/{id}/successors/{successorId}', [PlanningController::class, 'removeSuccessor'])->whereNumber(['id', 'successorId'])->middleware('can:succession.manage')->name('succession.successors.destroy');
            });
            Route::middleware('module:workforce_planning')->group(function () {
                Route::get('workforce', [PlanningController::class, 'workforce'])->middleware('can:workforce_planning.view')->name('workforce.index');
                Route::post('workforce', [PlanningController::class, 'storeHeadcount'])->middleware('can:workforce_planning.manage')->name('workforce.store');
                Route::delete('workforce/{id}', [PlanningController::class, 'destroyHeadcount'])->whereNumber('id')->middleware('can:workforce_planning.manage')->name('workforce.destroy');
            });

            // Notification centre, language, API tokens
            Route::get('notifications', [NotificationController::class, 'index'])->name('notifications.index');
            Route::get('notifications/{id}', [NotificationController::class, 'open'])->where('id', '[0-9a-f-]{36}')->name('notifications.open');
            Route::post('notifications/read-all', [NotificationController::class, 'readAll'])->name('notifications.read-all');
            Route::put('notifications/preferences', [NotificationController::class, 'preferences'])->name('notifications.preferences');
            Route::get('account/language', [LanguageController::class, 'edit'])->name('account.language');
            Route::put('account/language', [LanguageController::class, 'update'])->name('account.language.update');
            Route::middleware('can:api.access')->group(function () {
                Route::get('account/api-tokens', [ApiTokenController::class, 'index'])->name('account.api-tokens');
                Route::post('account/api-tokens', [ApiTokenController::class, 'store'])->middleware('throttle:auth')->name('account.api-tokens.store');
                Route::delete('account/api-tokens/{id}', [ApiTokenController::class, 'destroy'])->whereNumber('id')->name('account.api-tokens.destroy');
            });

            // Self-service portals
            Route::middleware(['module:ess', 'can:ess.portal'])->group(function () {
                Route::get('ess', [PortalController::class, 'ess'])->name('ess');
                Route::get('ess/contact', [PortalController::class, 'editContact'])->middleware('can:ess.update_profile')->name('ess.contact');
                Route::put('ess/contact', [PortalController::class, 'updateContact'])->middleware('can:ess.update_profile')->name('ess.contact.update');
            });
            Route::get('mss', [PortalController::class, 'mss'])->middleware(['module:mss', 'can:mss.portal'])->name('mss');

            // Dashboard layout
            Route::get('dashboard/customize', [DashboardPreferenceController::class, 'edit'])->name('dashboard.customize');
            Route::post('dashboard/customize', [DashboardPreferenceController::class, 'update'])->name('dashboard.customize.update');

            // Custom fields (core)
            Route::middleware('can:company.custom_fields')->group(function () {
                Route::get('custom-fields', [CustomFieldController::class, 'index'])->name('custom-fields.index');
                Route::post('custom-fields', [CustomFieldController::class, 'store'])->name('custom-fields.store');
                Route::put('custom-fields/{id}', [CustomFieldController::class, 'update'])->whereNumber('id')->name('custom-fields.update');
                Route::post('custom-fields/{id}/move', [CustomFieldController::class, 'move'])->whereNumber('id')->name('custom-fields.move');
            });

            // Workflows & forms
            Route::middleware('module:workflows')->group(function () {
                Route::get('approvals/inbox', [WorkflowController::class, 'inbox'])->name('workflows.inbox');
                Route::get('approvals/{id}', [WorkflowController::class, 'show'])->whereNumber('id')->name('workflows.show');
                Route::post('approvals/{id}/act', [WorkflowController::class, 'act'])->whereNumber('id')->name('workflows.act');
                Route::post('approvals/{id}/cancel', [WorkflowController::class, 'cancel'])->whereNumber('id')->name('workflows.cancel');
                Route::post('approvals/delegations', [WorkflowController::class, 'storeDelegation'])->name('workflows.delegations.store');
                Route::delete('approvals/delegations/{id}', [WorkflowController::class, 'destroyDelegation'])->whereNumber('id')->name('workflows.delegations.destroy');
                Route::middleware('can:workflows.manage')->group(function () {
                    Route::get('workflows', [WorkflowController::class, 'index'])->name('workflows.index');
                    Route::post('workflows', [WorkflowController::class, 'store'])->name('workflows.store');
                    Route::put('workflows/bindings', [WorkflowController::class, 'saveBindings'])->name('workflows.bindings');
                    Route::get('workflows/{id}', [WorkflowController::class, 'edit'])->whereNumber('id')->name('workflows.edit');
                    Route::put('workflows/{id}', [WorkflowController::class, 'update'])->whereNumber('id')->name('workflows.update');
                    Route::post('workflows/{id}/steps', [WorkflowController::class, 'addStep'])->whereNumber('id')->name('workflows.steps.store');
                    Route::delete('workflows/{id}/steps/{stepId}', [WorkflowController::class, 'removeStep'])->whereNumber(['id', 'stepId'])->name('workflows.steps.destroy');
                    Route::get('forms/create', [FormController::class, 'create'])->name('forms.create');
                    Route::post('forms', [FormController::class, 'store'])->name('forms.store');
                    Route::get('forms/{form}/edit', [FormController::class, 'edit'])->name('forms.edit');
                    Route::put('forms/{form}', [FormController::class, 'update'])->name('forms.update');
                    Route::get('forms/{form}/submissions', [FormController::class, 'submissions'])->name('forms.submissions');
                });
                Route::get('forms', [FormController::class, 'index'])->name('forms.index');
                Route::get('forms/submissions/{submission}', [FormController::class, 'submission'])->name('forms.submission');
                Route::get('forms/{form}', [FormController::class, 'show'])->name('forms.show');
                Route::post('forms/{form}/submit', [FormController::class, 'submit'])->middleware('can:forms.submit')->name('forms.submit');
            });

            // HR letters
            Route::middleware('module:hr_letters')->group(function () {
                Route::get('letters', [LetterController::class, 'index'])->name('letters.index');
                Route::post('letters/request', [LetterController::class, 'request'])->middleware('can:hr_letters.request')->name('letters.request');
                Route::middleware('can:hr_letters.manage')->group(function () {
                    Route::get('letters/compose', [LetterController::class, 'compose'])->name('letters.compose');
                    Route::post('letters/issue', [LetterController::class, 'issue'])->name('letters.issue');
                    Route::get('letters/templates', [LetterController::class, 'templates'])->name('letters.templates');
                    Route::post('letters/templates', [LetterController::class, 'storeTemplate'])->name('letters.templates.store');
                    Route::put('letters/templates/{id}', [LetterController::class, 'updateTemplate'])->whereNumber('id')->name('letters.templates.update');
                    Route::post('letters/{letter}/reject', [LetterController::class, 'reject'])->name('letters.reject');
                });
                Route::get('letters/{letter}', [LetterController::class, 'show'])->name('letters.show');
                Route::get('letters/{letter}/pdf', [LetterController::class, 'pdf'])->name('letters.pdf');
            });

            // Reports & analytics
            Route::middleware(['module:reports', 'can:reports.view'])->group(function () {
                Route::get('reports', [ReportController::class, 'index'])->name('reports.index');
                Route::get('reports/analytics', [ReportController::class, 'dashboard'])->name('reports.dashboard');
                Route::get('reports/builder', [ReportController::class, 'builder'])->name('reports.builder');
                Route::post('reports/builder', [ReportController::class, 'save'])->name('reports.builder.save');
                Route::delete('reports/saved/{id}', [ReportController::class, 'destroySaved'])->whereNumber('id')->name('reports.saved.destroy');
                Route::get('reports/{key}', [ReportController::class, 'show'])->where('key', '[a-z_]+')->name('reports.show');
            });

            // Billing: own subscription, usage, invoices, online payment
            Route::get('billing', [BillingController::class, 'index'])->middleware('can:company.billing.view')->name('billing.index');
            Route::get('billing/invoices/{invoice}', [BillingController::class, 'show'])->middleware('can:company.billing.view')->name('billing.invoices.show');
            Route::get('billing/invoices/{invoice}/pdf', [BillingController::class, 'pdf'])->middleware('can:company.billing.view')->name('billing.invoices.pdf');
            Route::post('billing/invoices/{invoice}/checkout', [BillingController::class, 'checkout'])->middleware(['can:company.billing.pay', 'throttle:auth'])->name('billing.checkout');
            Route::get('billing/invoices/{invoice}/return/{gateway}', [BillingController::class, 'return'])->where('gateway', 'razorpay|stripe|paypal')->middleware('can:company.billing.view')->name('billing.return');

            // Administration: audit log
            Route::get('audit', AuditLogController::class)->middleware('can:audit.view')->name('audit.index');
        });
    });
