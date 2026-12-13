<?php

/*
| Industry templates. Seeded into `industries` (is_system = true) by
| IndustryTemplateSeeder. Super Admins can edit, duplicate and create their
| own templates in the database; nothing here is referenced by application
| logic directly — provisioning reads the stored `config` JSON.
|
| Every template is a full config. Shared building blocks below keep the
| file maintainable; the seeded result is plain data.
*/

$leave = [
    'standard' => [
        ['key' => 'casual', 'name' => 'Casual Leave', 'days_per_year' => 12, 'paid' => true],
        ['key' => 'sick', 'name' => 'Sick Leave', 'days_per_year' => 10, 'paid' => true],
        ['key' => 'earned', 'name' => 'Earned Leave', 'days_per_year' => 15, 'paid' => true, 'carry_forward' => true],
        ['key' => 'unpaid', 'name' => 'Unpaid Leave', 'days_per_year' => null, 'paid' => false],
        ['key' => 'bereavement', 'name' => 'Bereavement Leave', 'days_per_year' => 3, 'paid' => true],
    ],
    'shift_work' => [
        ['key' => 'casual', 'name' => 'Casual Leave', 'days_per_year' => 8, 'paid' => true],
        ['key' => 'sick', 'name' => 'Sick Leave', 'days_per_year' => 8, 'paid' => true],
        ['key' => 'earned', 'name' => 'Earned Leave', 'days_per_year' => 15, 'paid' => true, 'carry_forward' => true],
        ['key' => 'comp_off', 'name' => 'Compensatory Off', 'days_per_year' => null, 'paid' => true],
        ['key' => 'unpaid', 'name' => 'Unpaid Leave', 'days_per_year' => null, 'paid' => false],
    ],
    'education' => [
        ['key' => 'casual', 'name' => 'Casual Leave', 'days_per_year' => 10, 'paid' => true],
        ['key' => 'sick', 'name' => 'Sick Leave', 'days_per_year' => 10, 'paid' => true],
        ['key' => 'study', 'name' => 'Study Leave', 'days_per_year' => 10, 'paid' => true],
        ['key' => 'vacation', 'name' => 'Vacation Leave', 'days_per_year' => 30, 'paid' => true],
        ['key' => 'unpaid', 'name' => 'Unpaid Leave', 'days_per_year' => null, 'paid' => false],
    ],
];

$shifts = [
    'general' => [['name' => 'General', 'start' => '09:00', 'end' => '18:00', 'crosses_midnight' => false]],
    'flexible' => [['name' => 'Flexible', 'start' => '08:00', 'end' => '20:00', 'crosses_midnight' => false, 'flexible' => true, 'core_hours' => ['11:00', '16:00']]],
    'three_shift' => [
        ['name' => 'Morning', 'start' => '06:00', 'end' => '14:00', 'crosses_midnight' => false],
        ['name' => 'Evening', 'start' => '14:00', 'end' => '22:00', 'crosses_midnight' => false],
        ['name' => 'Night', 'start' => '22:00', 'end' => '06:00', 'crosses_midnight' => true],
    ],
    'two_shift' => [
        ['name' => 'Day', 'start' => '08:00', 'end' => '20:00', 'crosses_midnight' => false],
        ['name' => 'Night', 'start' => '20:00', 'end' => '08:00', 'crosses_midnight' => true],
    ],
    'split' => [['name' => 'Split', 'start' => '10:00', 'end' => '22:00', 'crosses_midnight' => false, 'breaks' => [['15:00', '18:00']]]],
    'school' => [['name' => 'School Day', 'start' => '07:30', 'end' => '15:30', 'crosses_midnight' => false]],
];

$attendance = [
    'office' => ['grace_minutes' => 15, 'full_day_hours' => 8, 'half_day_hours' => 4, 'overtime_enabled' => false, 'geofence_recommended' => false, 'methods' => ['web', 'mobile']],
    'shift' => ['grace_minutes' => 10, 'full_day_hours' => 8, 'half_day_hours' => 4, 'overtime_enabled' => true, 'geofence_recommended' => true, 'methods' => ['web', 'mobile', 'qr', 'biometric_import']],
    'field' => ['grace_minutes' => 30, 'full_day_hours' => 8, 'half_day_hours' => 4, 'overtime_enabled' => false, 'geofence_recommended' => true, 'methods' => ['mobile']],
    'flex' => ['grace_minutes' => 0, 'full_day_hours' => 8, 'half_day_hours' => 4, 'overtime_enabled' => false, 'geofence_recommended' => false, 'methods' => ['web', 'mobile'], 'flexible_hours' => true],
];

$workflows = [
    'standard' => [
        'leave' => ['reporting_manager', 'hr_manager'],
        'expense' => ['reporting_manager', 'finance_manager'],
        'attendance_regularization' => ['reporting_manager'],
    ],
    'flat' => [
        'leave' => ['reporting_manager'],
        'expense' => ['reporting_manager'],
        'attendance_regularization' => ['reporting_manager'],
    ],
    'hierarchical' => [
        'leave' => ['reporting_manager', 'department_head', 'hr_manager'],
        'expense' => ['reporting_manager', 'department_head', 'finance_manager'],
        'attendance_regularization' => ['supervisor', 'reporting_manager'],
    ],
];

$baseModules = ['employees', 'organization', 'attendance', 'leave', 'holidays', 'ess', 'mss', 'documents', 'announcements', 'reports'];
$baseCategories = ['Full-time', 'Part-time', 'Contract', 'Intern'];
$baseDocs = ['Government ID', 'Address proof', 'Educational certificates', 'Previous employment letters'];
$baseWidgets = ['headcount', 'attendance_today', 'leave_today', 'pending_approvals', 'upcoming_birthdays'];
$baseReports = ['headcount', 'attendance_summary', 'leave_utilization', 'turnover'];

$make = function (string $name, string $description, array $o) use ($baseModules, $baseCategories, $baseDocs, $baseWidgets, $baseReports, $leave, $shifts, $attendance, $workflows): array {
    return [
        'name' => $name,
        'description' => $description,
        'icon' => $o['icon'] ?? 'building',
        'config' => [
            'recommended_modules' => array_values(array_unique(array_merge($baseModules, $o['modules'] ?? []))),
            'departments' => $o['departments'],
            'designations' => $o['designations'],
            'employee_categories' => $o['categories'] ?? $baseCategories,
            'leave_categories' => $leave[$o['leave'] ?? 'standard'],
            'attendance_rules' => $attendance[$o['attendance'] ?? 'office'],
            'shift_structures' => $shifts[$o['shifts'] ?? 'general'],
            'approval_workflows' => $workflows[$o['workflows'] ?? 'standard'],
            'custom_employee_fields' => $o['fields'] ?? [],
            'document_requirements' => array_values(array_unique(array_merge($baseDocs, $o['docs'] ?? []))),
            'dashboard_widgets' => array_values(array_unique(array_merge($baseWidgets, $o['widgets'] ?? []))),
            'reports' => array_values(array_unique(array_merge($baseReports, $o['reports'] ?? []))),
            'terminology' => $o['terminology'] ?? [],
        ],
    ];
};

$f = fn (string $key, string $label, string $type = 'text', array $extra = []) => array_merge(['key' => $key, 'label' => $label, 'type' => $type, 'required' => false], $extra);

$tech = [
    'icon' => 'cpu', 'attendance' => 'flex', 'shifts' => 'flexible', 'workflows' => 'flat',
    'modules' => ['projects', 'tasks', 'timesheets', 'performance', 'goals', 'assets', 'recruitment', 'onboarding', 'offboarding', 'expenses', 'learning', 'helpdesk'],
    'departments' => ['Engineering', 'Product', 'Design', 'Quality Assurance', 'DevOps', 'Human Resources', 'Finance', 'Sales', 'Customer Success'],
    'designations' => ['Software Engineer', 'Senior Software Engineer', 'Tech Lead', 'Engineering Manager', 'Product Manager', 'UX Designer', 'QA Engineer', 'DevOps Engineer'],
    'fields' => [$f('github_username', 'GitHub username'), $f('primary_stack', 'Primary tech stack')],
    'widgets' => ['project_utilization', 'open_positions'], 'reports' => ['timesheet_utilization', 'billable_hours'],
];

$health = [
    'icon' => 'heart-pulse', 'attendance' => 'shift', 'shifts' => 'three_shift', 'leave' => 'shift_work', 'workflows' => 'hierarchical',
    'modules' => ['shifts', 'payroll', 'training', 'learning', 'compliance', 'recruitment', 'onboarding', 'assets'],
    'departments' => ['Emergency', 'General Medicine', 'Surgery', 'Nursing', 'Pharmacy', 'Radiology', 'Laboratory', 'Administration', 'Human Resources'],
    'designations' => ['Consultant', 'Resident Doctor', 'Staff Nurse', 'Head Nurse', 'Pharmacist', 'Lab Technician', 'Radiographer', 'Ward Assistant'],
    'categories' => ['Permanent', 'Visiting', 'Contract', 'Resident', 'Trainee'],
    'fields' => [$f('registration_number', 'Medical / nursing registration number', 'text', ['required' => true]), $f('registration_expiry', 'Registration expiry', 'date'), $f('blood_group', 'Blood group', 'dropdown', ['options' => ['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-']])],
    'docs' => ['Professional registration certificate', 'Vaccination records'],
    'widgets' => ['shift_coverage', 'expiring_licenses'], 'reports' => ['shift_coverage', 'overtime', 'license_expiry'],
];

$education = [
    'icon' => 'graduation-cap', 'leave' => 'education', 'shifts' => 'school', 'workflows' => 'hierarchical',
    'modules' => ['payroll', 'learning', 'training', 'performance', 'recruitment', 'onboarding', 'visitors'],
    'departments' => ['Academics', 'Administration', 'Examinations', 'Admissions', 'Library', 'Sports', 'Transport', 'Accounts'],
    'designations' => ['Teacher', 'Senior Teacher', 'Head of Department', 'Principal', 'Vice Principal', 'Lab Assistant', 'Librarian', 'Administrative Officer'],
    'categories' => ['Teaching', 'Non-teaching', 'Visiting', 'Contract'],
    'fields' => [$f('subjects', 'Subjects taught', 'multi_select'), $f('qualification', 'Highest qualification')],
    'terminology' => ['department' => 'Faculty'],
    'widgets' => ['staff_on_leave'], 'reports' => ['workload_by_department'],
];

$finance = [
    'icon' => 'landmark', 'workflows' => 'hierarchical',
    'modules' => ['payroll', 'compliance', 'performance', 'goals', 'training', 'disciplinary', 'recruitment', 'onboarding', 'offboarding', 'expenses'],
    'departments' => ['Operations', 'Credit', 'Risk', 'Compliance', 'Collections', 'Sales', 'Finance', 'Human Resources', 'IT'],
    'designations' => ['Relationship Manager', 'Credit Analyst', 'Branch Manager', 'Compliance Officer', 'Collections Executive', 'Operations Executive', 'Risk Analyst'],
    'fields' => [$f('certification_id', 'Regulatory certification ID'), $f('sales_code', 'Sales / agent code')],
    'docs' => ['Background verification consent', 'Regulatory certifications'],
    'widgets' => ['target_achievement'], 'reports' => ['branch_comparison'],
];

$hospitality = [
    'icon' => 'utensils', 'attendance' => 'shift', 'shifts' => 'split', 'leave' => 'shift_work',
    'modules' => ['shifts', 'payroll', 'training', 'assets', 'recruitment', 'onboarding', 'offboarding'],
    'departments' => ['Front Office', 'Housekeeping', 'Food & Beverage', 'Kitchen', 'Maintenance', 'Sales', 'Security', 'Human Resources', 'Accounts'],
    'designations' => ['General Manager', 'Front Desk Executive', 'Housekeeping Attendant', 'Chef', 'Commis', 'Steward', 'Server', 'Maintenance Technician'],
    'fields' => [$f('uniform_size', 'Uniform size', 'dropdown', ['options' => ['XS', 'S', 'M', 'L', 'XL', 'XXL']]), $f('food_handler_cert_expiry', 'Food handler certificate expiry', 'date')],
    'docs' => ['Health / food handler certificate'],
    'widgets' => ['shift_coverage'], 'reports' => ['overtime', 'shift_coverage'],
];

$retail = [
    'icon' => 'shopping-bag', 'attendance' => 'shift', 'shifts' => 'two_shift', 'leave' => 'shift_work',
    'modules' => ['shifts', 'payroll', 'training', 'assets', 'recruitment', 'onboarding', 'offboarding', 'performance'],
    'departments' => ['Store Operations', 'Merchandising', 'Warehouse', 'Customer Service', 'Marketing', 'Human Resources', 'Accounts'],
    'designations' => ['Store Manager', 'Assistant Store Manager', 'Sales Associate', 'Cashier', 'Visual Merchandiser', 'Warehouse Associate'],
    'terminology' => ['branch' => 'Store'],
    'widgets' => ['shift_coverage'], 'reports' => ['branch_comparison', 'overtime'],
];

$industrial = [
    'icon' => 'factory', 'attendance' => 'shift', 'shifts' => 'three_shift', 'leave' => 'shift_work', 'workflows' => 'hierarchical',
    'modules' => ['shifts', 'payroll', 'assets', 'training', 'compliance', 'disciplinary', 'recruitment', 'onboarding', 'offboarding', 'visitors'],
    'departments' => ['Production', 'Quality', 'Maintenance', 'Stores', 'Safety', 'Logistics', 'Procurement', 'Human Resources', 'Accounts'],
    'designations' => ['Plant Head', 'Production Supervisor', 'Machine Operator', 'Quality Inspector', 'Maintenance Technician', 'Safety Officer', 'Helper'],
    'categories' => ['Permanent', 'Contract', 'Casual', 'Apprentice', 'Trainee'],
    'fields' => [$f('safety_training_date', 'Last safety training', 'date'), $f('skill_level', 'Skill level', 'dropdown', ['options' => ['Unskilled', 'Semi-skilled', 'Skilled', 'Highly skilled']])],
    'docs' => ['Medical fitness certificate', 'Safety induction record'],
    'widgets' => ['shift_coverage'], 'reports' => ['overtime', 'shift_coverage'],
];

$field = [
    'icon' => 'truck', 'attendance' => 'field', 'shifts' => 'two_shift',
    'modules' => ['shifts', 'payroll', 'assets', 'expenses', 'travel', 'training', 'recruitment', 'onboarding'],
    'departments' => ['Operations', 'Fleet', 'Dispatch', 'Warehouse', 'Safety', 'Customer Service', 'Human Resources', 'Accounts'],
    'designations' => ['Operations Manager', 'Driver', 'Dispatcher', 'Fleet Supervisor', 'Warehouse Associate', 'Delivery Executive'],
    'fields' => [$f('driving_license_number', 'Driving licence number'), $f('driving_license_expiry', 'Driving licence expiry', 'date')],
    'docs' => ['Driving licence'],
    'widgets' => ['field_attendance'], 'reports' => ['overtime'],
];

$services = [
    'icon' => 'briefcase', 'attendance' => 'flex', 'shifts' => 'flexible',
    'modules' => ['projects', 'tasks', 'timesheets', 'expenses', 'travel', 'performance', 'goals', 'recruitment', 'onboarding', 'offboarding', 'learning'],
    'departments' => ['Consulting', 'Delivery', 'Business Development', 'Finance', 'Human Resources', 'Operations'],
    'designations' => ['Analyst', 'Consultant', 'Senior Consultant', 'Manager', 'Senior Manager', 'Director', 'Partner'],
    'widgets' => ['project_utilization'], 'reports' => ['billable_hours', 'timesheet_utilization'],
];

$bpo = [
    'icon' => 'headphones', 'attendance' => 'shift', 'shifts' => 'three_shift', 'leave' => 'shift_work',
    'modules' => ['shifts', 'payroll', 'performance', 'training', 'assets', 'recruitment', 'onboarding', 'offboarding', 'helpdesk'],
    'departments' => ['Operations', 'Quality', 'Training', 'Workforce Management', 'IT Support', 'Human Resources', 'Accounts'],
    'designations' => ['Customer Support Executive', 'Senior Executive', 'Team Leader', 'Quality Analyst', 'Trainer', 'Operations Manager'],
    'fields' => [$f('process_name', 'Process / campaign'), $f('language_skills', 'Language skills', 'multi_select')],
    'widgets' => ['shift_coverage', 'attrition'], 'reports' => ['attrition', 'shift_coverage'],
];

$security = [
    'icon' => 'shield', 'attendance' => 'field', 'shifts' => 'two_shift', 'leave' => 'shift_work', 'workflows' => 'hierarchical',
    'modules' => ['shifts', 'payroll', 'assets', 'training', 'disciplinary', 'recruitment', 'onboarding'],
    'departments' => ['Operations', 'Site Supervision', 'Training', 'Human Resources', 'Accounts'],
    'designations' => ['Security Guard', 'Head Guard', 'Site Supervisor', 'Area Officer', 'Operations Manager'],
    'fields' => [$f('license_number', 'Security licence number'), $f('deployment_site', 'Deployment site')],
    'docs' => ['Police verification', 'Security licence'],
    'terminology' => ['branch' => 'Site'],
    'widgets' => ['site_coverage'], 'reports' => ['overtime'],
];

$staffing = [
    'icon' => 'users-round',
    'modules' => ['recruitment', 'onboarding', 'offboarding', 'payroll', 'timesheets', 'documents'],
    'departments' => ['Recruitment', 'Account Management', 'Payroll Operations', 'Compliance', 'Human Resources', 'Finance'],
    'designations' => ['Recruiter', 'Senior Recruiter', 'Account Manager', 'Payroll Executive', 'Compliance Executive'],
    'categories' => ['Internal staff', 'Deployed associate', 'Contract', 'Temporary'],
    'fields' => [$f('client_assignment', 'Client assignment'), $f('assignment_end_date', 'Assignment end date', 'date')],
    'widgets' => ['open_positions'], 'reports' => ['recruitment_funnel'],
];

$ngo = [
    'icon' => 'hand-heart', 'attendance' => 'field', 'workflows' => 'flat',
    'modules' => ['projects', 'timesheets', 'expenses', 'travel', 'training', 'recruitment', 'onboarding'],
    'departments' => ['Programs', 'Field Operations', 'Fundraising', 'Monitoring & Evaluation', 'Finance', 'Human Resources'],
    'designations' => ['Program Officer', 'Field Coordinator', 'Program Manager', 'M&E Officer', 'Volunteer Coordinator'],
    'categories' => ['Full-time', 'Part-time', 'Volunteer', 'Consultant', 'Intern'],
    'fields' => [$f('grant_code', 'Grant / project code')],
    'reports' => ['timesheet_utilization'],
];

$public = [
    'icon' => 'landmark', 'workflows' => 'hierarchical',
    'modules' => ['payroll', 'compliance', 'disciplinary', 'training', 'documents', 'grievances', 'succession'],
    'departments' => ['Administration', 'Finance', 'Planning', 'Public Works', 'Health', 'Education', 'Human Resources', 'Legal'],
    'designations' => ['Officer', 'Senior Officer', 'Section Head', 'Deputy Director', 'Director', 'Clerk', 'Assistant'],
    'categories' => ['Permanent', 'Deputation', 'Contract', 'Daily wage'],
    'fields' => [$f('service_cadre', 'Service / cadre'), $f('pay_level', 'Pay level')],
    'reports' => ['branch_comparison'],
];

$generic = [
    'icon' => 'building',
    'modules' => ['payroll', 'performance', 'recruitment', 'onboarding', 'offboarding'],
    'departments' => ['Operations', 'Sales', 'Marketing', 'Finance', 'Human Resources', 'Administration'],
    'designations' => ['Executive', 'Senior Executive', 'Team Lead', 'Manager', 'Senior Manager', 'Director'],
];

$with = fn (array $base, array $overrides) => array_merge($base, $overrides);

return [
    'information_technology' => $make('Information Technology', 'IT services and infrastructure companies.', $tech),
    'software_development' => $make('Software Development', 'Product and software engineering companies.', $tech),
    'healthcare' => $make('Healthcare', 'Healthcare service providers.', $health),
    'hospitals' => $make('Hospitals', 'Multi-speciality and general hospitals.', $health),
    'clinics' => $make('Clinics', 'Clinics and diagnostic centres.', $with($health, ['shifts' => 'two_shift', 'departments' => ['Consultation', 'Nursing', 'Pharmacy', 'Laboratory', 'Front Desk', 'Administration']])),
    'pharmaceuticals' => $make('Pharmaceuticals', 'Pharmaceutical manufacturing and distribution.', $with($industrial, ['icon' => 'pill', 'departments' => ['Production', 'Quality Control', 'Quality Assurance', 'R&D', 'Regulatory Affairs', 'Sales', 'Warehouse', 'Human Resources'], 'designations' => ['Production Chemist', 'QC Analyst', 'QA Officer', 'Research Scientist', 'Medical Representative', 'Area Sales Manager']])),
    'manufacturing' => $make('Manufacturing', 'Factories and production plants.', $industrial),
    'automobile' => $make('Automobile', 'Automotive manufacturing, dealerships and service.', $with($industrial, ['icon' => 'car', 'departments' => ['Sales', 'Service', 'Spare Parts', 'Production', 'Quality', 'Finance', 'Human Resources'], 'designations' => ['Sales Consultant', 'Service Advisor', 'Technician', 'Workshop Manager', 'Parts Executive']])),
    'construction' => $make('Construction', 'Construction and infrastructure contractors.', $with($field, ['icon' => 'hard-hat', 'departments' => ['Projects', 'Site Execution', 'Planning', 'Procurement', 'Safety', 'Quality', 'Accounts', 'Human Resources'], 'designations' => ['Project Manager', 'Site Engineer', 'Supervisor', 'Foreman', 'Safety Officer', 'Quantity Surveyor', 'Labourer'], 'modules' => ['shifts', 'payroll', 'assets', 'projects', 'compliance', 'training'], 'terminology' => ['branch' => 'Site']])),
    'real_estate' => $make('Real Estate', 'Developers, brokers and property managers.', $with($finance, ['icon' => 'home', 'departments' => ['Sales', 'Leasing', 'Property Management', 'Legal', 'Marketing', 'Finance', 'Human Resources'], 'designations' => ['Sales Executive', 'Property Manager', 'Leasing Manager', 'Legal Officer', 'Site Manager']])),
    'education' => $make('Education', 'Education providers.', $education),
    'schools' => $make('Schools', 'K-12 schools.', $education),
    'colleges' => $make('Colleges', 'Colleges and institutes.', $with($education, ['terminology' => ['department' => 'Department', 'branch' => 'Campus']])),
    'universities' => $make('Universities', 'Universities with multiple campuses.', $with($education, ['terminology' => ['department' => 'Faculty', 'branch' => 'Campus'], 'designations' => ['Professor', 'Associate Professor', 'Assistant Professor', 'Dean', 'Registrar', 'Research Associate', 'Lab Assistant', 'Administrative Officer']])),
    'banking' => $make('Banking', 'Banks and cooperative banks.', $finance),
    'finance' => $make('Finance', 'Financial services firms.', $finance),
    'nbfc' => $make('NBFC', 'Non-banking financial companies.', $finance),
    'insurance' => $make('Insurance', 'Insurers and insurance brokers.', $with($finance, ['icon' => 'shield-check', 'designations' => ['Insurance Advisor', 'Underwriter', 'Claims Officer', 'Branch Manager', 'Agency Manager']])),
    'loan_dsa' => $make('Loan and DSA', 'Loan aggregators and direct selling agents.', $with($finance, ['attendance' => 'field', 'designations' => ['Loan Officer', 'Sales Executive', 'Team Leader', 'Credit Executive', 'Branch Manager']])),
    'hotels' => $make('Hotels', 'Hotels and resorts.', $hospitality),
    'restaurants' => $make('Restaurants', 'Restaurants, cafés and cloud kitchens.', $with($hospitality, ['departments' => ['Kitchen', 'Service', 'Bar', 'Delivery', 'Store', 'Accounts'], 'designations' => ['Restaurant Manager', 'Head Chef', 'Line Cook', 'Server', 'Bartender', 'Delivery Rider']])),
    'hospitality' => $make('Hospitality', 'Hospitality and leisure businesses.', $hospitality),
    'retail' => $make('Retail', 'Retail chains and stores.', $retail),
    'ecommerce' => $make('E-commerce', 'Online retail and marketplaces.', $with($retail, ['icon' => 'shopping-cart', 'departments' => ['Category Management', 'Fulfilment', 'Customer Support', 'Marketing', 'Technology', 'Finance', 'Human Resources'], 'designations' => ['Category Manager', 'Fulfilment Associate', 'Support Executive', 'Performance Marketer', 'Software Engineer'], 'terminology' => []])),
    'logistics' => $make('Logistics', 'Logistics, warehousing and supply chain.', $field),
    'transportation' => $make('Transportation', 'Passenger and freight transport.', $field),
    'digital_marketing' => $make('Digital Marketing', 'Agencies and marketing studios.', $with($services, ['icon' => 'megaphone', 'departments' => ['Performance Marketing', 'SEO', 'Content', 'Design', 'Social Media', 'Client Servicing', 'Finance', 'Human Resources'], 'designations' => ['SEO Executive', 'Content Writer', 'Graphic Designer', 'Social Media Manager', 'Account Manager', 'Creative Director']])),
    'bpo' => $make('BPO', 'Business process outsourcing.', $bpo),
    'call_centers' => $make('Call Centers', 'Inbound / outbound contact centres.', $bpo),
    'security_agencies' => $make('Security Agencies', 'Manned guarding and security services.', $security),
    'staffing_agencies' => $make('Staffing Agencies', 'Temporary and contract staffing.', $staffing),
    'recruitment_companies' => $make('Recruitment Companies', 'Executive search and recruitment firms.', $staffing),
    'consulting' => $make('Consulting Firms', 'Management and technical consulting.', $services),
    'professional_services' => $make('Professional Services', 'Legal, accounting and advisory firms.', $services),
    'ngo' => $make('NGOs', 'Non-profits and social organisations.', $ngo),
    'agriculture' => $make('Agriculture', 'Farms, agribusiness and food processing.', $with($field, ['icon' => 'sprout', 'departments' => ['Farm Operations', 'Processing', 'Procurement', 'Quality', 'Logistics', 'Accounts', 'Human Resources'], 'designations' => ['Farm Manager', 'Field Supervisor', 'Agronomist', 'Farm Worker', 'Quality Inspector'], 'categories' => ['Permanent', 'Seasonal', 'Contract', 'Daily wage']])),
    'government' => $make('Government and Public Sector', 'Government departments and public sector undertakings.', $public),
    'other' => $make('Other', 'General-purpose template for any organisation.', $generic),
];
