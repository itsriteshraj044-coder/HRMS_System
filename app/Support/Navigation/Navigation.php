<?php

namespace App\Support\Navigation;

use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;

/**
 * Builds sidebar navigation. Items are filtered with the same Gate
 * abilities the routes enforce, so hiding a link is never the only control.
 * Module sections are appended here as each module ships (Phase 5+), gated
 * by ModuleManager::isUsable() and the module's permissions.
 */
class Navigation
{
    /** @return list<array{label:?string,items:list<array{label:string,url:string,icon:string,active:bool}>}> */
    public static function tenant(): array
    {
        $isOwner = (bool) request()->attributes->get('hrms.membership')?->is_owner;
        $modules = app(\App\Services\Modules\ModuleManager::class);
        $usable = fn (string $key) => $modules->isUsable($key);
        $hasProfile = $usable('employees') && app(\App\Services\Access\RecordScope::class)->employeeFor(auth('web')->user()) !== null;

        return self::sections([
            [null, [
                self::item('nav.dashboard', 'tenant.dashboard', 'layout-dashboard', 'tenant.dashboard'),
            ]],
            ['nav.portals', [
                $usable('ess') && $hasProfile && Gate::allows('ess.portal') ? self::item('nav.ess', 'tenant.ess', 'user-round', 'tenant.ess*') : null,
                $usable('mss') && Gate::allows('mss.portal') ? self::item('nav.mss', 'tenant.mss', 'users-round', 'tenant.mss') : null,
            ]],
            ['nav.people', [
                $usable('employees') && Gate::allows('employees.view') ? self::item('nav.employees', 'tenant.employees.index', 'users-round', ['tenant.employees.index', 'tenant.employees.show', 'tenant.employees.create', 'tenant.employees.edit', 'tenant.employees.import']) : null,
                $usable('employees') && Gate::allows('employees.view') ? self::item('nav.org_chart', 'tenant.employees.chart', 'network', 'tenant.employees.chart') : null,
                $usable('organization') && Gate::allows('organization.view') ? self::item('nav.organization', 'tenant.organization.index', 'building-2', 'tenant.organization.*') : null,
            ]],
            ['nav.time', [
                $usable('attendance') && $hasProfile && Gate::allows('attendance.punch') ? self::item('nav.my_attendance', 'tenant.attendance.my', 'fingerprint', 'tenant.attendance.my') : null,
                $usable('leave') && $hasProfile && Gate::allows('leave.apply') ? self::item('nav.my_leave', 'tenant.leave.my', 'plane', 'tenant.leave.my') : null,
                $usable('attendance') && Gate::allows('attendance.view') ? self::item('nav.team_attendance', 'tenant.attendance.team', 'clock', 'tenant.attendance.team') : null,
                $usable('attendance') && Gate::allows('attendance.approve') ? self::item('nav.attendance_approvals', 'tenant.attendance.approvals', 'clipboard-check', 'tenant.attendance.approvals') : null,
                $usable('leave') && Gate::allows('leave.approve') ? self::item('nav.leave_approvals', 'tenant.leave.approvals', 'badge-check', 'tenant.leave.approvals') : null,
                $usable('leave') && Gate::allows('leave.view') ? self::item('nav.leave_requests', 'tenant.leave.index', 'calendar-days', 'tenant.leave.index') : null,
                $usable('leave') && Gate::allows('leave.manage') ? self::item('nav.leave_setup', 'tenant.leave.types', 'settings-2', ['tenant.leave.types', 'tenant.leave.balances']) : null,
                $usable('shifts') && Gate::allows('shifts.view') ? self::item('nav.shifts', 'tenant.shifts.index', 'calendar-clock', 'tenant.shifts.*') : null,
                $usable('holidays') && Gate::allows('holidays.view') ? self::item('nav.holidays', 'tenant.holidays.index', 'party-popper', 'tenant.holidays.*') : null,
                $usable('attendance') && Gate::allows('attendance.policy') ? self::item('nav.attendance_policy', 'tenant.attendance.policy', 'map-pin', 'tenant.attendance.policy') : null,
            ]],
            ['nav.talent', [
                $usable('recruitment') && Gate::allows('recruitment.view') ? self::item('nav.recruitment', 'tenant.recruitment.index', 'briefcase', ['tenant.recruitment.index', 'tenant.recruitment.openings.*', 'tenant.recruitment.applications.*']) : null,
                $usable('recruitment') && Gate::allows('recruitment.view') ? self::item('nav.candidates', 'tenant.recruitment.candidates', 'users', 'tenant.recruitment.candidates') : null,
                $usable('recruitment') && Gate::allows('recruitment.requisition') ? self::item('nav.requisitions', 'tenant.recruitment.requisitions', 'clipboard-list', 'tenant.recruitment.requisitions') : null,
                $usable('onboarding') && Gate::allows('onboarding.view') ? self::item('nav.onboarding', 'tenant.lifecycle.onboarding', 'user-plus', ['tenant.lifecycle.onboarding*', 'tenant.lifecycle.checklist']) : null,
                $usable('offboarding') && Gate::allows('offboarding.view') ? self::item('nav.offboarding', 'tenant.lifecycle.offboarding', 'user-minus', ['tenant.lifecycle.offboarding*', 'tenant.lifecycle.exit']) : null,
                $usable('offboarding') && Gate::allows('offboarding.view') ? self::item('nav.resignations', 'tenant.lifecycle.resignations', 'log-out', 'tenant.lifecycle.resignations') : null,
            ]],
            ['nav.work', [
                $usable('tasks') && Gate::allows('tasks.view') ? self::item('nav.tasks', 'tenant.tasks.index', 'list-checks', 'tenant.tasks.*') : null,
                $usable('projects') && (Gate::allows('projects.view') || Gate::allows('projects.manage') || $hasProfile) ? self::item('nav.projects', 'tenant.projects.index', 'folder-kanban', 'tenant.projects.*') : null,
                $usable('timesheets') && $hasProfile && Gate::allows('timesheets.submit') ? self::item('nav.my_timesheet', 'tenant.timesheets.my', 'timer', 'tenant.timesheets.my') : null,
                $usable('timesheets') && Gate::allows('timesheets.approve') ? self::item('nav.timesheet_approvals', 'tenant.timesheets.approvals', 'clipboard-check', 'tenant.timesheets.approvals') : null,
                $usable('timesheets') && Gate::allows('timesheets.view') ? self::item('nav.time_report', 'tenant.timesheets.report', 'chart-column', 'tenant.timesheets.report') : null,
            ]],
            ['nav.growth', [
                $usable('performance') && (Gate::allows('performance.self') || Gate::allows('performance.review') || Gate::allows('performance.view')) ? self::item('nav.reviews', 'tenant.performance.index', 'trending-up', ['tenant.performance.index', 'tenant.performance.reviews.*']) : null,
                $usable('performance') && Gate::allows('performance.manage') ? self::item('nav.review_cycles', 'tenant.performance.cycles', 'refresh-cw', 'tenant.performance.cycles*') : null,
                $usable('performance') && (Gate::allows('performance.self') || Gate::allows('performance.review') || Gate::allows('performance.manage')) ? self::item('nav.pips', 'tenant.performance.pips', 'clipboard-check', 'tenant.performance.pips*') : null,
                $usable('goals') && (Gate::allows('goals.self') || Gate::allows('goals.view')) ? self::item('nav.goals', 'tenant.goals.index', 'target', 'tenant.goals.*') : null,
                $usable('learning') && Gate::allows('learning.view') ? self::item('nav.learning', 'tenant.learning.index', 'graduation-cap', ['tenant.learning.index', 'tenant.learning.show']) : null,
                $usable('learning') && Gate::allows('learning.manage') ? self::item('nav.courses', 'tenant.learning.courses', 'book-open', ['tenant.learning.courses*']) : null,
                $usable('training') && (Gate::allows('training.view') || Gate::allows('training.manage')) ? self::item('nav.training', 'tenant.training.index', 'presentation', 'tenant.training.*') : null,
            ]],
            ['nav.workplace', [
                $usable('announcements') && Gate::allows('announcements.view') ? self::item('nav.announcements', 'tenant.announcements.index', 'megaphone', 'tenant.announcements.*') : null,
                $usable('documents') && Gate::allows('documents.view') ? self::item('nav.documents', 'tenant.documents.index', 'file-text', 'tenant.documents.*') : null,
                $usable('assets') && Gate::allows('assets.view') ? self::item('nav.assets', 'tenant.assets.index', 'laptop', 'tenant.assets.*') : null,
                $usable('helpdesk') && (Gate::allows('helpdesk.submit') || Gate::allows('helpdesk.manage')) ? self::item('nav.helpdesk', 'tenant.helpdesk.index', 'life-buoy', 'tenant.helpdesk.*') : null,
                $usable('visitors') && (Gate::allows('visitors.invite') || Gate::allows('visitors.manage')) ? self::item('nav.visitors', 'tenant.visitors.index', 'id-card', 'tenant.visitors.*') : null,
            ]],
            ['nav.engagement', [
                $usable('engagement') && (Gate::allows('engagement.participate') || Gate::allows('engagement.manage')) ? self::item('nav.recognition', 'tenant.engagement.index', 'heart-handshake', 'tenant.engagement.index') : null,
                $usable('engagement') && (Gate::allows('engagement.participate') || Gate::allows('engagement.manage')) ? self::item('nav.suggestions', 'tenant.engagement.suggestions', 'lightbulb', 'tenant.engagement.suggestions*') : null,
                $usable('surveys') && (Gate::allows('surveys.respond') || Gate::allows('surveys.manage')) ? self::item('nav.surveys', 'tenant.surveys.index', 'message-square-text', 'tenant.surveys.*') : null,
            ]],
            ['nav.relations', [
                $usable('grievances') && (Gate::allows('grievances.submit') || Gate::allows('grievances.manage')) ? self::item('nav.grievances', 'tenant.grievances.index', 'shield-alert', 'tenant.grievances.*') : null,
                $usable('disciplinary') && Gate::allows('disciplinary.view') ? self::item('nav.disciplinary', 'tenant.disciplinary.index', 'gavel', 'tenant.disciplinary.*') : null,
                $usable('compliance') && Gate::allows('compliance.view') ? self::item('nav.compliance', 'tenant.compliance.index', 'scale', 'tenant.compliance.*') : null,
                $usable('succession') && Gate::allows('succession.view') ? self::item('nav.succession', 'tenant.succession.index', 'git-branch', 'tenant.succession.*') : null,
                $usable('workforce_planning') && Gate::allows('workforce_planning.view') ? self::item('nav.workforce', 'tenant.workforce.index', 'chart-network', 'tenant.workforce.*') : null,
            ]],
            ['nav.insights', [
                $usable('workflows') ? self::item('nav.approvals_inbox', 'tenant.workflows.inbox', 'inbox', ['tenant.workflows.inbox', 'tenant.workflows.show']) : null,
                $usable('workflows') && (Gate::allows('forms.submit') || Gate::allows('workflows.manage')) ? self::item('nav.forms', 'tenant.forms.index', 'clipboard-list', 'tenant.forms.*') : null,
                $usable('workflows') && Gate::allows('workflows.manage') ? self::item('nav.workflows', 'tenant.workflows.index', 'workflow', ['tenant.workflows.index', 'tenant.workflows.edit']) : null,
                $usable('hr_letters') && (Gate::allows('hr_letters.request') || Gate::allows('hr_letters.manage')) ? self::item('nav.letters', 'tenant.letters.index', 'mail', 'tenant.letters.*') : null,
                $usable('reports') && Gate::allows('reports.view') ? self::item('nav.analytics', 'tenant.reports.dashboard', 'chart-column', 'tenant.reports.dashboard') : null,
                $usable('reports') && Gate::allows('reports.view') ? self::item('nav.reports', 'tenant.reports.index', 'bar-chart-3', ['tenant.reports.index', 'tenant.reports.show', 'tenant.reports.builder*']) : null,
                Gate::allows('company.custom_fields') ? self::item('nav.custom_fields', 'tenant.custom-fields.index', 'settings-2', 'tenant.custom-fields.*') : null,
            ]],
            ['nav.finance', [
                $usable('travel') && (Gate::allows('travel.request') || Gate::allows('travel.approve') || Gate::allows('travel.manage')) ? self::item('nav.travel', 'tenant.travel.index', 'plane', 'tenant.travel.*') : null,
                $usable('payroll') && $hasProfile && Gate::allows('payroll.payslips') ? self::item('nav.my_payslips', 'tenant.payslips.my', 'wallet', ['tenant.payslips.*']) : null,
                $usable('expenses') && $hasProfile && Gate::allows('expenses.submit') ? self::item('nav.my_expenses', 'tenant.expenses.my', 'receipt', 'tenant.expenses.my') : null,
                $usable('loans') && $hasProfile && Gate::allows('loans.request') ? self::item('nav.my_loans', 'tenant.loans.my', 'hand-coins', 'tenant.loans.my') : null,
                $usable('benefits') && Gate::allows('benefits.view') ? self::item('nav.benefits', 'tenant.benefits.index', 'shield-plus', 'tenant.benefits.*') : null,
                $usable('expenses') && Gate::allows('expenses.approve') ? self::item('nav.expense_approvals', 'tenant.expenses.approvals', 'clipboard-check', 'tenant.expenses.approvals') : null,
                $usable('expenses') && Gate::allows('expenses.view') ? self::item('nav.expenses', 'tenant.expenses.index', 'receipt', ['tenant.expenses.index', 'tenant.expenses.categories']) : null,
                $usable('reimbursements') && Gate::allows('reimbursements.manage') ? self::item('nav.reimbursements', 'tenant.reimbursements.index', 'banknote', 'tenant.reimbursements.*') : null,
                $usable('loans') && Gate::allows('loans.manage') ? self::item('nav.loans', 'tenant.loans.index', 'landmark', 'tenant.loans.index') : null,
                $usable('payroll') && Gate::allows('payroll.view') ? self::item('nav.payroll', 'tenant.payroll.runs', 'circle-dollar-sign', ['tenant.payroll.runs*']) : null,
                $usable('payroll') && Gate::allows('payroll.view') ? self::item('nav.salaries', 'tenant.payroll.salaries', 'banknote', ['tenant.payroll.salar*']) : null,
                $usable('payroll') && Gate::allows('payroll.manage') ? self::item('nav.salary_components', 'tenant.payroll.components', 'settings-2', 'tenant.payroll.components*') : null,
                $usable('payroll') && Gate::allows('payroll.manage') ? self::item('nav.rule_packs', 'tenant.payroll.rule-packs', 'scale', 'tenant.payroll.rule-packs*') : null,
            ]],
            ['nav.administration', [
                Gate::allows('users.view') ? self::item('nav.members', 'tenant.members.index', 'users', 'tenant.members.*') : null,
                Gate::allows('roles.view') ? self::item('nav.roles', 'tenant.roles.index', 'shield', 'tenant.roles.*') : null,
                Gate::allows('company.branding.manage') ? self::item('nav.branding', 'tenant.settings.branding', 'palette', 'tenant.settings.branding*') : null,
                Gate::allows('company.settings.manage') ? self::item('nav.security_policy', 'tenant.settings.security', 'settings', 'tenant.settings.security*') : null,
                Gate::allows('company.settings.manage') ? self::item('nav.integrations', 'tenant.settings.integrations', 'plug', 'tenant.settings.integrations*') : null,
                Gate::allows('audit.view') ? self::item('nav.audit', 'tenant.audit.index', 'scroll-text', 'tenant.audit.*') : null,
                Gate::allows('company.billing.view') ? self::item('nav.billing', 'tenant.billing.index', 'receipt', 'tenant.billing.*') : null,
                $isOwner && Gate::allows('company.ownership.transfer') ? self::item('nav.ownership', 'tenant.settings.ownership', 'crown', 'tenant.settings.ownership*') : null,
            ]],
            ['nav.my_account', [
                $hasProfile ? self::item('nav.my_profile', 'tenant.profile', 'user-round', 'tenant.profile') : null,
                $hasProfile && ($usable('onboarding') || $usable('offboarding')) ? self::item('nav.my_lifecycle', 'tenant.lifecycle.my', 'list-checks', 'tenant.lifecycle.my') : null,
                self::item('nav.account_security', 'tenant.account.security', 'key-round', 'tenant.account.*'),
            ]],
        ]);
    }

    public static function platform(): array
    {
        return self::sections([
            [null, [
                Gate::allows('platform.dashboard.view') ? self::item('nav.dashboard', 'platform.home', 'layout-dashboard', 'platform.home') : null,
            ]],
            ['nav.clients', [
                Gate::allows('tenants.view') ? self::item('nav.workspaces', 'platform.tenants.index', 'building-2', ['platform.tenants.*']) : null,
                Gate::allows('tenants.create') ? self::item('nav.onboard', 'platform.onboarding.start', 'plus', 'platform.onboarding.*') : null,
            ]],
            ['nav.commercial', [
                Gate::allows('plans.view') ? self::item('nav.plans', 'platform.plans.index', 'package', 'platform.plans.*') : null,
                Gate::allows('billing.view') ? self::item('nav.invoices', 'platform.invoices.index', 'receipt', 'platform.invoices.*') : null,
                Gate::allows('billing.view') ? self::item('nav.billing_settings', 'platform.billing.settings', 'settings-2', 'platform.billing.*') : null,
            ]],
            ['nav.configuration', [
                Gate::allows('industries.view') ? self::item('nav.industries', 'platform.industries.index', 'layers', 'platform.industries.*') : null,
            ]],
            ['nav.administration', [
                Gate::allows('platform_admins.view') ? self::item('nav.staff', 'platform.staff.index', 'users', 'platform.staff.*') : null,
                Gate::allows('audit.view') ? self::item('nav.audit', 'platform.audit.index', 'scroll-text', 'platform.audit.*') : null,
                Gate::allows('system.health') ? self::item('nav.system', 'platform.system.index', 'activity', 'platform.system.*') : null,
            ]],
            ['nav.my_account', [
                self::item('nav.account_security', 'platform.account.security', 'key-round', 'platform.account.*'),
            ]],
        ]);
    }

    /** @param list<array{0:?string,1:list<?array>}> $sections */
    private static function sections(array $sections): array
    {
        $out = [];
        foreach ($sections as [$label, $items]) {
            $items = array_values(array_filter($items));
            if ($items !== []) {
                $out[] = ['label' => $label, 'items' => $items];
            }
        }

        return $out;
    }

    /** @param string|list<string> $activePattern */
    private static function item(string $label, string $route, string $icon, string|array $activePattern): array
    {
        return [
            'label' => __($label),
            'url' => route($route),
            'icon' => $icon,
            'active' => Route::currentRouteNamed(...(array) $activePattern),
        ];
    }
}
