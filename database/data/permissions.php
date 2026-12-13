<?php

/*
| Permission catalogue. Seeded into `permissions` by PermissionCatalogueSeeder.
|
| guard => group => key => [label, module_key|null, supports_scope]
|
| Each phase appends the permissions for the modules it implements, then
| `php artisan hrms:sync-roles` grants them to system roles per templates
| in roles.php. Platform and tenant catalogues are intentionally disjoint:
| tenant roles can never hold a guard=platform permission.
*/

return [
    'platform' => [
        'dashboard' => [
            'platform.dashboard.view' => ['View platform dashboard', null, false],
        ],
        'tenants' => [
            'tenants.view' => ['View client workspaces', null, false],
            'tenants.create' => ['Create client workspaces', null, false],
            'tenants.update' => ['Edit client workspaces', null, false],
            'tenants.suspend' => ['Suspend / reactivate workspaces', null, false],
            'tenants.archive' => ['Archive workspaces', null, false],
            'tenants.delete' => ['Delete workspace data (authorised deletion)', null, false],
            'tenants.export' => ['Export workspace data', null, false],
            'tenants.domains' => ['Manage workspace domains', null, false],
            'tenants.branding' => ['Manage workspace branding', null, false],
            'tenants.modules' => ['Manage workspace modules', null, false],
            'tenants.ownership' => ['Transfer workspace ownership', null, false],
            'tenants.invitations' => ['Resend administrator invitations', null, false],
        ],
        'catalogue' => [
            'industries.view' => ['View industry templates', null, false],
            'industries.manage' => ['Manage industry templates', null, false],
            'modules.view' => ['View module catalogue', null, false],
        ],
        'commercial' => [
            'plans.view' => ['View subscription plans', null, false],
            'plans.manage' => ['Manage subscription plans', null, false],
            'subscriptions.manage' => ['Manage subscriptions', null, false],
            'billing.view' => ['View invoices and payments', null, false],
            'billing.manage' => ['Record payments and issue invoices', null, false],
        ],
        'administration' => [
            'platform_admins.view' => ['View platform staff', null, false],
            'platform_admins.manage' => ['Manage platform staff and roles', null, false],
            'audit.view' => ['View platform audit logs', null, false],
            'system.health' => ['View system health', null, false],
            'system.backups' => ['Manage backups', null, false],
            'support_access.request' => ['Request time-boxed support access', null, false],
        ],
    ],

    'tenant' => [
        'company' => [
            'company.settings.view' => ['View company settings', null, false],
            'company.settings.manage' => ['Manage company settings', null, false],
            'company.branding.manage' => ['Manage permitted branding fields', null, false],
            'company.modules.view' => ['View enabled modules', null, false],
            'company.ownership.transfer' => ['Transfer company ownership', null, false],
            'company.billing.view' => ['View subscription, usage and invoices', null, false],
            'company.billing.pay' => ['Pay invoices online', null, false],
            'company.custom_fields' => ['Manage custom fields', null, false],
            'api.access' => ['Use the REST API with personal tokens', null, false],
        ],
        'access' => [
            'users.view' => ['View user accounts', null, false],
            'users.invite' => ['Invite users', null, false],
            'users.manage' => ['Suspend / reactivate users and assign roles', null, false],
            'roles.view' => ['View roles and permissions', null, false],
            'roles.manage' => ['Create and edit custom roles', null, false],
            'audit.view' => ['View company audit log', null, false],
            'sessions.manage' => ['Revoke other users\' sessions', null, false],
        ],
        'organization' => [
            'organization.view' => ['View organisation structure', 'organization', false],
            'organization.manage' => ['Manage branches, departments, designations, grades and cost centres', 'organization', false],
        ],
        'employees' => [
            'employees.view' => ['View employee profiles', 'employees', true],
            'employees.create' => ['Add employees', 'employees', false],
            'employees.update' => ['Edit employees and run lifecycle actions', 'employees', true],
            'employees.delete' => ['Delete employee records', 'employees', false],
            'employees.sensitive' => ['View and edit bank and identity details', 'employees', true],
            'employees.export' => ['Export employees (CSV)', 'employees', true],
            'employees.import' => ['Import employees (CSV)', 'employees', false],
        ],
        'attendance' => [
            'attendance.punch' => ['Check in / out and request corrections (own)', 'attendance', true],
            'attendance.view' => ['View attendance', 'attendance', true],
            'attendance.approve' => ['Approve attendance corrections', 'attendance', true],
            'attendance.manage' => ['Enter and correct attendance', 'attendance', true],
            'attendance.policy' => ['Manage punch policy, sites and biometric imports', 'attendance', false],
            'attendance.kiosk' => ['Show the attendance QR kiosk', 'attendance', false],
        ],
        'shifts' => [
            'shifts.view' => ['View shifts and rosters', 'shifts', true],
            'shifts.manage' => ['Manage shifts and assign rosters', 'shifts', false],
        ],
        'holidays' => [
            'holidays.view' => ['View holiday calendars', 'holidays', false],
            'holidays.manage' => ['Manage holiday calendars', 'holidays', false],
        ],
        'leave' => [
            'leave.apply' => ['Apply for leave (own)', 'leave', true],
            'leave.view' => ['View leave requests', 'leave', true],
            'leave.approve' => ['Approve leave requests', 'leave', true],
            'leave.manage' => ['Manage leave types, balances and cancellations', 'leave', true],
        ],
        'payroll' => [
            'payroll.payslips' => ['View own payslips', 'payroll', true],
            'payroll.view' => ['View salaries and payroll', 'payroll', true],
            'payroll.manage' => ['Manage components, salaries and payroll runs', 'payroll', false],
            'payroll.approve' => ['Approve and release payroll', 'payroll', false],
        ],
        'expenses' => [
            'expenses.submit' => ['Submit expense claims (own)', 'expenses', true],
            'expenses.view' => ['View expense claims', 'expenses', true],
            'expenses.approve' => ['Approve expense claims', 'expenses', true],
            'expenses.manage' => ['Manage expense categories', 'expenses', false],
        ],
        'reimbursements' => [
            'reimbursements.manage' => ['Pay reimbursements', 'reimbursements', false],
        ],
        'loans' => [
            'loans.request' => ['Request loans and advances (own)', 'loans', true],
            'loans.manage' => ['Approve loans and record repayments', 'loans', false],
        ],
        'benefits' => [
            'benefits.view' => ['View benefit plans', 'benefits', false],
            'benefits.enroll' => ['Enrol in benefit plans (own)', 'benefits', true],
            'benefits.manage' => ['Manage benefit plans and enrolments', 'benefits', false],
        ],
        'recruitment' => [
            'recruitment.view' => ['View jobs, candidates and pipelines', 'recruitment', false],
            'recruitment.manage' => ['Manage jobs, candidates, interviews and offers', 'recruitment', false],
            'recruitment.requisition' => ['Raise hiring requisitions', 'recruitment', false],
            'recruitment.approve' => ['Approve hiring requisitions', 'recruitment', false],
        ],
        'onboarding' => [
            'onboarding.tasks' => ['Complete own and team checklist tasks', 'onboarding', true],
            'onboarding.view' => ['View onboarding checklists', 'onboarding', false],
            'onboarding.manage' => ['Manage onboarding templates and checklists', 'onboarding', false],
        ],
        'offboarding' => [
            'offboarding.resign' => ['Submit own resignation', 'offboarding', true],
            'offboarding.view' => ['View resignations and exits', 'offboarding', true],
            'offboarding.manage' => ['Decide resignations, exit interviews and settlements', 'offboarding', true],
        ],
        'performance' => [
            'performance.self' => ['Complete own self-review and see own reviews', 'performance', true],
            'performance.view' => ['View performance reviews', 'performance', true],
            'performance.review' => ['Write manager reviews', 'performance', true],
            'performance.manage' => ['Manage review cycles', 'performance', false],
        ],
        'goals' => [
            'goals.self' => ['Manage own goals and check-ins', 'goals', true],
            'goals.view' => ['View goals', 'goals', true],
            'goals.manage' => ['Set and update goals for others', 'goals', true],
        ],
        'projects' => [
            'projects.view' => ['View all projects', 'projects', false],
            'projects.manage' => ['Create projects and manage members', 'projects', false],
        ],
        'tasks' => [
            'tasks.view' => ['View tasks', 'tasks', true],
            'tasks.manage' => ['Create, assign and edit tasks', 'tasks', true],
        ],
        'timesheets' => [
            'timesheets.submit' => ['Fill and submit own timesheets', 'timesheets', true],
            'timesheets.view' => ['View timesheets and time reports', 'timesheets', true],
            'timesheets.approve' => ['Approve timesheets', 'timesheets', true],
        ],
        'learning' => [
            'learning.view' => ['Browse courses and complete own learning', 'learning', false],
            'learning.manage' => ['Manage courses and learning assignments', 'learning', false],
        ],
        'training' => [
            'training.view' => ['See training sessions and register', 'training', false],
            'training.manage' => ['Manage training sessions and attendance', 'training', false],
        ],
        'assets' => [
            'assets.view' => ['View assets and assignments', 'assets', true],
            'assets.manage' => ['Manage the asset register and assignments', 'assets', false],
        ],
        'documents' => [
            'documents.view' => ['View company documents and employee documents', 'documents', true],
            'documents.manage' => ['Upload and manage documents', 'documents', true],
        ],
        'helpdesk' => [
            'helpdesk.submit' => ['Raise and follow own tickets', 'helpdesk', true],
            'helpdesk.manage' => ['Work the helpdesk queue and categories', 'helpdesk', false],
        ],
        'announcements' => [
            'announcements.view' => ['Read announcements', 'announcements', false],
            'announcements.manage' => ['Publish announcements', 'announcements', false],
        ],
        'engagement' => [
            'engagement.participate' => ['Give recognition and send suggestions', 'engagement', false],
            'engagement.manage' => ['Review suggestions and moderate recognition', 'engagement', false],
        ],
        'surveys' => [
            'surveys.respond' => ['Answer surveys', 'surveys', false],
            'surveys.manage' => ['Create surveys and see results', 'surveys', false],
        ],
        'grievances' => [
            'grievances.submit' => ['Raise and follow own grievances', 'grievances', true],
            'grievances.manage' => ['Handle confidential grievance cases', 'grievances', false],
        ],
        'disciplinary' => [
            'disciplinary.view' => ['View disciplinary records', 'disciplinary', true],
            'disciplinary.manage' => ['Open and manage disciplinary cases', 'disciplinary', true],
        ],
        'travel' => [
            'travel.request' => ['Request own travel', 'travel', true],
            'travel.approve' => ['Approve travel requests', 'travel', true],
            'travel.manage' => ['Pay advances and settle travel', 'travel', false],
        ],
        'visitors' => [
            'visitors.invite' => ['Pre-register own visitors', 'visitors', false],
            'visitors.manage' => ['Front desk: check visitors in and out', 'visitors', false],
        ],
        'compliance' => [
            'compliance.view' => ['View the compliance calendar', 'compliance', false],
            'compliance.manage' => ['Manage compliance items and record completion', 'compliance', false],
        ],
        'succession' => [
            'succession.view' => ['View succession plans', 'succession', false],
            'succession.manage' => ['Manage succession plans', 'succession', false],
        ],
        'workforce_planning' => [
            'workforce_planning.view' => ['View headcount plans', 'workforce_planning', false],
            'workforce_planning.manage' => ['Manage headcount plans', 'workforce_planning', false],
        ],
        'portals' => [
            'ess.portal' => ['Use the employee self-service portal', 'ess', false],
            'ess.update_profile' => ['Update own contact details and emergency contacts', 'ess', false],
            'mss.portal' => ['Use the manager self-service portal', 'mss', true],
        ],
        'workflows' => [
            'forms.submit' => ['Fill in published forms', 'workflows', false],
            'workflows.manage' => ['Design workflows and forms; see all submissions', 'workflows', false],
        ],
        'reports' => [
            'reports.view' => ['View reports and analytics', 'reports', true],
            'reports.export' => ['Export reports to CSV', 'reports', false],
            'reports.manage' => ['Save and share custom reports', 'reports', false],
        ],
        'hr_letters' => [
            'hr_letters.request' => ['Request own HR letters', 'hr_letters', false],
            'hr_letters.manage' => ['Manage letter templates and issue letters', 'hr_letters', false],
        ],
    ],
];
