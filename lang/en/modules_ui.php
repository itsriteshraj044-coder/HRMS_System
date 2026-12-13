<?php

return [
    'title' => 'Modules',
    'subtitle' => 'Modules this workspace is entitled to. Disabling hides a module and blocks access; its data is kept.',
    'core' => 'Core — always on',
    'coming_soon' => 'Coming soon',
    'requires' => 'Requires: :modules',
    'cascade' => 'Also disable modules that depend on the ones I turn off',
    'save' => 'Save modules',
    'saved' => 'Modules saved (:enabled enabled, :disabled disabled).',
    'categories' => [
        'core' => 'Core', 'workforce' => 'Workforce', 'finance' => 'Finance', 'talent' => 'Talent',
        'productivity' => 'Productivity', 'operations' => 'Operations', 'engagement' => 'Engagement',
        'portals' => 'Portals', 'compliance' => 'Compliance', 'insights' => 'Insights', 'platform' => 'Platform',
    ],
];
