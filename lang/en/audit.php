<?php

return [
    'title' => 'Audit log',
    'platform_subtitle' => 'Every significant action across the platform. Entries cannot be edited or deleted.',
    'tenant_subtitle' => 'Significant actions in your workspace. Entries cannot be edited or deleted.',
    'filters' => [
        'tenant' => 'Workspace address',
        'event' => 'Event (prefix, e.g. role.)',
        'actor' => 'Actor type',
        'from' => 'From',
        'to' => 'To',
        'apply' => 'Apply',
        'any' => 'Any',
    ],
    'columns' => ['when' => 'When', 'workspace' => 'Workspace', 'actor' => 'Actor', 'event' => 'Event', 'details' => 'Details', 'ip' => 'IP'],
    'actors' => ['user' => 'Member', 'platform_admin' => 'Platform staff', 'system' => 'System'],
    'platform_support' => 'Platform support',
    'empty' => 'No audit entries match.',
    'show_details' => 'Details',
];
