<?php

/*
| Module catalogue. Seeded into `modules` by ModuleCatalogueSeeder.
|
| key => [name, category, dependencies, is_core, available, icon, description]
|
| `available` marks modules whose functionality is implemented in the
| current build. Tenants may be entitled to an unavailable module (e.g. sold
| in advance) but it never appears in navigation until it is available.
| Update this flag as each phase ships a module.
*/

return [
    'employees' => ['Employee Management', 'core', [], true, true, 'users', 'Employee profiles, directory, lifecycle history and custom fields.'],
    'organization' => ['Organization Management', 'core', [], true, true, 'building-2', 'Branches, departments, designations, grades, cost centres and org chart.'],
    'attendance' => ['Attendance Management', 'workforce', ['employees', 'organization'], false, true, 'clock', 'Check-in/out, regularisation, overtime and attendance rules.'],
    'leave' => ['Leave Management', 'workforce', ['employees', 'holidays'], false, true, 'calendar-days', 'Leave policies, accruals, balances and approvals.'],
    'shifts' => ['Shift Management', 'workforce', ['attendance'], false, true, 'calendar-clock', 'Shift definitions, rosters, rotations and night shifts.'],
    'payroll' => ['Payroll Management', 'finance', ['employees'], false, true, 'wallet', 'Salary structures, payroll runs, payslips and statutory rule packs.'],
    'recruitment' => ['Recruitment and ATS', 'talent', ['organization'], false, true, 'briefcase', 'Requisitions, career page, pipeline, interviews and offers.'],
    'onboarding' => ['Employee Onboarding', 'talent', ['employees'], false, true, 'user-plus', 'Pre-joining portal, checklists and policy acknowledgements.'],
    'offboarding' => ['Employee Offboarding', 'talent', ['employees'], false, true, 'user-minus', 'Resignations, clearances, exit interviews and settlements.'],
    'performance' => ['Performance Management', 'talent', ['employees'], false, true, 'trending-up', 'Review cycles, KPIs/KRAs, 360 feedback and appraisals.'],
    'goals' => ['Goals and OKRs', 'talent', ['performance'], false, true, 'target', 'Company, team and individual goals and OKRs.'],
    'tasks' => ['Task Management', 'productivity', ['employees'], false, true, 'list-checks', 'Tasks, subtasks, assignments and Kanban boards.'],
    'projects' => ['Project Management', 'productivity', ['tasks'], false, true, 'folder-kanban', 'Projects, milestones and progress tracking.'],
    'timesheets' => ['Timesheet Management', 'productivity', ['projects'], false, true, 'timer', 'Billable / non-billable hours and timesheet approvals.'],
    'expenses' => ['Expense Management', 'finance', ['employees'], false, true, 'receipt', 'Expense claims, receipts, categories and approvals.'],
    'reimbursements' => ['Reimbursement Management', 'finance', ['expenses'], false, true, 'banknote', 'Reimbursement processing and payout tracking.'],
    'assets' => ['Asset Management', 'operations', ['employees'], false, true, 'laptop', 'Asset inventory, assignments, returns and maintenance.'],
    'documents' => ['Document Management', 'operations', ['employees'], false, true, 'file-text', 'Secure documents, versions, expiry and acknowledgements.'],
    'learning' => ['Learning and Development', 'talent', ['employees'], false, true, 'graduation-cap', 'Courses, learning material and certifications.'],
    'training' => ['Training Management', 'talent', ['learning'], false, true, 'presentation', 'Training sessions, assignments and assessments.'],
    'helpdesk' => ['Helpdesk and Ticketing', 'operations', ['employees'], false, true, 'life-buoy', 'HR tickets with SLA tracking and escalation.'],
    'announcements' => ['Announcements', 'engagement', [], false, true, 'megaphone', 'Company-wide and targeted announcements.'],
    'engagement' => ['Employee Engagement', 'engagement', ['announcements'], false, true, 'heart-handshake', 'Recognition, celebrations, polls and suggestions.'],
    'surveys' => ['Surveys and Feedback', 'engagement', ['employees'], false, true, 'message-square-text', 'Surveys, pulse checks and feedback.'],
    'ess' => ['Employee Self-Service', 'portals', ['employees'], false, true, 'user-round', 'Employee portal for self-service requests.'],
    'mss' => ['Manager Self-Service', 'portals', ['employees', 'organization'], false, true, 'users-round', 'Manager portal for team oversight and approvals.'],
    'travel' => ['Travel Management', 'finance', ['expenses'], false, true, 'plane', 'Travel requests, advances, itineraries and settlement.'],
    'loans' => ['Employee Loans and Advances', 'finance', ['payroll'], false, true, 'hand-coins', 'Loans and salary advances with payroll recovery.'],
    'benefits' => ['Benefits Management', 'finance', ['employees'], false, true, 'shield-plus', 'Benefit plans, eligibility and enrolment.'],
    'disciplinary' => ['Disciplinary Management', 'compliance', ['employees'], false, true, 'gavel', 'Warnings, hearings and disciplinary records.'],
    'compliance' => ['Compliance Management', 'compliance', ['documents'], false, true, 'scale', 'Policy compliance tracking and statutory registers.'],
    'reports' => ['Reports and Analytics', 'insights', [], false, true, 'bar-chart-3', 'Dashboards, standard reports and the report builder.'],
    'workflows' => ['Workflow Automation', 'platform', [], false, true, 'workflow', 'Configurable approval chains and automation rules.'],
    'custom_forms' => ['Custom Forms', 'platform', [], false, false, 'clipboard-list', 'No-code forms with validation and submissions.'],
    'holidays' => ['Holiday Management', 'workforce', ['organization'], false, true, 'party-popper', 'Holiday calendars per country, branch and location.'],
    'visitors' => ['Visitor Management', 'operations', ['organization'], false, true, 'id-card', 'Visitor registration, passes and logs.'],
    'workforce_planning' => ['Workforce Planning', 'insights', ['organization', 'recruitment'], false, true, 'chart-network', 'Headcount plans, budgets and vacancy tracking.'],
    'grievances' => ['Employee Grievances', 'compliance', ['employees'], false, true, 'shield-alert', 'Confidential grievance cases with restricted access.'],
    'succession' => ['Succession Planning', 'talent', ['performance'], false, true, 'git-branch', 'Critical roles, successors and readiness.'],
    'hr_letters' => ['HR Letter Management', 'operations', ['documents'], false, true, 'mail', 'Templated HR letters with placeholders and PDF output.'],
];
