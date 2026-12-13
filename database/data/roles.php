<?php

/*
| Default role templates.
|
| grants: list of [pattern, scope]. Pattern supports a trailing "*" wildcard
| matched against permission keys of the same guard. "*" alone = everything.
| Scope applies only to permissions with supports_scope = true:
| own | team | department | branch | all.
|
| Tenant templates are materialised per tenant at provisioning and on
| `hrms:sync-roles`. Platform templates are global.
*/

return [
    'platform' => [
        'super_admin' => [
            'name' => 'Master Super Admin',
            'description' => 'Full control of the platform.',
            'grants' => [['*', 'all']],
        ],
        'support_admin' => [
            'name' => 'Platform Support Administrator',
            'description' => 'Client support: view workspaces, resend invitations, view audit logs.',
            'grants' => [
                ['platform.dashboard.view', 'all'],
                ['tenants.view', 'all'],
                ['tenants.invitations', 'all'],
                ['tenants.domains', 'all'],
                ['industries.view', 'all'],
                ['modules.view', 'all'],
                ['audit.view', 'all'],
                ['system.health', 'all'],
                ['support_access.request', 'all'],
            ],
        ],
        'billing_admin' => [
            'name' => 'Platform Billing Administrator',
            'description' => 'Plans, subscriptions, invoices and payments.',
            'grants' => [
                ['platform.dashboard.view', 'all'],
                ['tenants.view', 'all'],
                ['plans.*', 'all'],
                ['subscriptions.*', 'all'],
                ['billing.*', 'all'],
            ],
        ],
    ],

    'tenant' => [
        'owner' => [
            'name' => 'Company Owner',
            'description' => 'Full control of this company workspace.',
            'grants' => [['*', 'all']],
        ],
        'company_admin' => [
            'name' => 'Company Admin',
            'description' => 'Administers the workspace except ownership transfer.',
            'grants' => [['*', 'all'], ['!company.ownership.transfer', null]],
        ],
        'hr_admin' => [
            'name' => 'HR Administrator',
            'description' => 'Full HR administration.',
            'grants' => [
                ['company.settings.view', 'all'], ['company.modules.view', 'all'],
                ['users.*', 'all'], ['roles.view', 'all'], ['audit.view', 'all'],
                ['employees.*', 'all'], ['organization.*', 'all'], ['attendance.*', 'all'],
                ['leave.*', 'all'], ['shifts.*', 'all'], ['holidays.*', 'all'],
                ['recruitment.*', 'all'], ['onboarding.*', 'all'], ['offboarding.*', 'all'],
                ['performance.*', 'all'], ['goals.*', 'all'], ['learning.*', 'all'], ['training.*', 'all'],
                ['projects.view', 'all'], ['timesheets.view', 'all'], ['documents.*', 'all'], ['hr_letters.*', 'all'],
                ['workflows.manage', 'all'], ['forms.submit', 'all'], ['company.custom_fields', 'all'],
                ['assets.*', 'all'], ['engagement.*', 'all'], ['surveys.*', 'all'], ['grievances.*', 'all'], ['disciplinary.*', 'all'],
                ['travel.*', 'all'], ['visitors.*', 'all'], ['compliance.*', 'all'], ['succession.*', 'all'], ['workforce_planning.*', 'all'],
                ['announcements.*', 'all'], ['helpdesk.*', 'all'], ['reports.*', 'all'],
            ],
        ],
        'hr_manager' => [
            'name' => 'HR Manager',
            'description' => 'Day-to-day HR operations.',
            'grants' => [
                ['company.modules.view', 'all'], ['users.view', 'all'],
                ['employees.*', 'all'], ['organization.view', 'all'], ['attendance.*', 'all'],
                ['leave.*', 'all'], ['shifts.*', 'all'], ['holidays.view', 'all'],
                ['onboarding.*', 'all'], ['offboarding.*', 'all'], ['documents.*', 'all'],
                ['performance.view', 'all'], ['goals.view', 'all'], ['learning.*', 'all'], ['training.*', 'all'],
                ['engagement.manage', 'all'], ['surveys.*', 'all'], ['grievances.*', 'all'], ['disciplinary.*', 'all'],
                ['visitors.manage', 'all'], ['compliance.view', 'all'], ['assets.view', 'all'],
                ['hr_letters.*', 'all'], ['announcements.*', 'all'], ['helpdesk.*', 'all'], ['reports.view', 'all'],
            ],
        ],
        'recruiter' => [
            'name' => 'Recruiter',
            'description' => 'Manages recruitment pipelines.',
            'grants' => [['recruitment.*', 'all'], ['organization.view', 'all'], ['employees.view', 'own']],
        ],
        'payroll_manager' => [
            'name' => 'Payroll Manager',
            'description' => 'Runs payroll.',
            'grants' => [
                ['payroll.*', 'all'], ['loans.*', 'all'], ['reimbursements.*', 'all'], ['benefits.*', 'all'],
                ['employees.view', 'all'], ['attendance.view', 'all'], ['leave.view', 'all'], ['reports.view', 'all'],
            ],
        ],
        'finance_manager' => [
            'name' => 'Finance Manager',
            'description' => 'Approves finance-related requests.',
            'grants' => [
                ['payroll.view', 'all'], ['payroll.approve', 'all'], ['expenses.*', 'all'],
                ['reimbursements.*', 'all'], ['travel.*', 'all'], ['assets.view', 'all'], ['reports.view', 'all'],
            ],
        ],
        'branch_manager' => [
            'name' => 'Branch Manager',
            'description' => 'Manages people within a branch.',
            'grants' => [
                ['employees.view', 'branch'], ['attendance.*', 'branch'], ['leave.*', 'branch'],
                ['shifts.*', 'branch'], ['expenses.approve', 'branch'], ['reports.view', 'branch'],
            ],
        ],
        'department_head' => [
            'name' => 'Department Head',
            'description' => 'Manages people within a department.',
            'grants' => [
                ['employees.view', 'department'], ['attendance.view', 'department'], ['attendance.approve', 'department'],
                ['leave.view', 'department'], ['leave.approve', 'department'], ['performance.view', 'department'], ['performance.review', 'department'],
                ['goals.view', 'department'], ['goals.manage', 'department'], ['projects.view', 'all'],
                ['travel.approve', 'department'], ['disciplinary.view', 'department'], ['succession.view', 'all'], ['workforce_planning.view', 'all'], ['mss.portal', 'department'],
                ['tasks.*', 'department'], ['timesheets.approve', 'department'], ['timesheets.view', 'department'], ['reports.view', 'department'],
                ['onboarding.tasks', 'department'], ['recruitment.requisition', 'all'], ['offboarding.view', 'department'],
            ],
        ],
        'reporting_manager' => [
            'name' => 'Reporting Manager',
            'description' => 'Manages direct and indirect reports.',
            'grants' => [
                ['employees.view', 'team'], ['attendance.view', 'team'], ['attendance.approve', 'team'],
                ['leave.view', 'team'], ['leave.approve', 'team'], ['performance.review', 'team'], ['performance.view', 'team'],
                ['goals.view', 'team'], ['goals.manage', 'team'], ['timesheets.view', 'team'], ['travel.approve', 'team'], ['disciplinary.view', 'team'], ['reports.view', 'team'], ['mss.portal', 'team'],
                ['tasks.*', 'team'], ['timesheets.approve', 'team'], ['expenses.approve', 'team'], ['onboarding.tasks', 'team'],
                ['recruitment.requisition', 'all'],
            ],
        ],
        'team_leader' => [
            'name' => 'Team Leader',
            'description' => 'Leads a team.',
            'grants' => [['employees.view', 'team'], ['attendance.view', 'team'], ['leave.view', 'team'], ['tasks.*', 'team'], ['goals.view', 'team']],
        ],
        'supervisor' => [
            'name' => 'Supervisor',
            'description' => 'Supervises shifts and attendance.',
            'grants' => [['employees.view', 'team'], ['attendance.view', 'team'], ['attendance.approve', 'team'], ['shifts.view', 'team']],
        ],
        'employee' => [
            'name' => 'Employee',
            'description' => 'Standard self-service access.',
            'grants' => [
                ['ess.*', 'own'], ['employees.view', 'own'], ['attendance.view', 'own'], ['attendance.punch', 'own'],
                ['leave.view', 'own'], ['leave.apply', 'own'], ['payroll.payslips', 'own'], ['expenses.submit', 'own'],
                ['timesheets.submit', 'own'], ['tasks.view', 'own'], ['documents.view', 'own'], ['helpdesk.submit', 'own'],
                ['announcements.view', 'all'], ['holidays.view', 'all'], ['loans.request', 'own'],
                ['benefits.view', 'all'], ['benefits.enroll', 'own'], ['onboarding.tasks', 'own'], ['offboarding.resign', 'own'],
                ['performance.self', 'own'], ['goals.self', 'own'], ['learning.view', 'all'], ['training.view', 'all'],
                ['assets.view', 'own'], ['engagement.participate', 'all'], ['surveys.respond', 'all'], ['grievances.submit', 'own'],
                ['disciplinary.view', 'own'], ['travel.request', 'own'], ['visitors.invite', 'all'],
                ['forms.submit', 'all'], ['hr_letters.request', 'all'], ['api.access', 'all'],
            ],
        ],
        'intern' => [
            'name' => 'Intern',
            'description' => 'Limited self-service access.',
            'grants' => [
                ['ess.*', 'own'], ['employees.view', 'own'], ['attendance.view', 'own'], ['attendance.punch', 'own'],
                ['leave.view', 'own'], ['leave.apply', 'own'], ['tasks.view', 'own'], ['announcements.view', 'all'], ['holidays.view', 'all'],
                ['onboarding.tasks', 'own'], ['goals.self', 'own'], ['learning.view', 'all'], ['training.view', 'all'],
                ['assets.view', 'own'], ['engagement.participate', 'all'], ['surveys.respond', 'all'], ['grievances.submit', 'own'], ['documents.view', 'own'],
            ],
        ],
        'contractor' => [
            'name' => 'Contractor',
            'description' => 'Contract worker access.',
            'grants' => [
                ['employees.view', 'own'], ['attendance.view', 'own'], ['attendance.punch', 'own'],
                ['timesheets.submit', 'own'], ['tasks.view', 'own'], ['announcements.view', 'all'],
            ],
        ],
        'auditor' => [
            'name' => 'Auditor',
            'description' => 'Read-only access for audits.',
            'grants' => [['*.view', 'all'], ['audit.view', 'all']],
        ],
    ],
];
