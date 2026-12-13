<?php

return [
    'not_enabled' => 'This module is not enabled for your organisation.',
    'errors' => [
        'unknown' => 'Unknown module [:module].',
        'core' => 'The core module [:module] cannot be disabled.',
        'missing' => 'Module [:module] requires [:dependency] to be enabled first.',
        'required_by' => 'Module [:module] cannot be disabled because [:dependant] depends on it.',
        'circular' => 'Circular module dependency detected: :chain',
    ],
];
